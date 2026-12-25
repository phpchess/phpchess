# ********************************************
# * WEBDRIVER BIDI CONNECTION TO A BROWSER   *
# ********************************************
#
# Used by firefox.py and browser.py. Opens a WebSocket to a browser's
# WebDriver BiDi endpoint (the W3C standard Firefox has built in), sends
# commands as JSON and waits for the answer with the same id. Events the
# browser sends on its own (a console message, a page load) are kept in a
# list until someone asks for them.
#
# The WebSocket part is written by hand with the standard library only:
# a WebSocket is a normal TCP connection that starts with one HTTP request
# ("please upgrade") and then carries small frames. Only what BiDi needs is
# here: text frames, fragmented messages, ping/pong and close.
#
# The one rule: a command either returns its result or raises BidiError;
# it never returns half an answer.

import base64
import json
import os
import socket
import struct
import time


class BidiError(Exception):
    """The browser refused a command, or the connection broke."""


# ********************************************
# * BIDI CONNECTION: OPEN AND CLOSE          *
# ********************************************

class BidiConnection:
    """One WebSocket connection to a browser that speaks WebDriver BiDi."""

    def __init__(self, host, port, path="/session", timeout_seconds=30):
        """Connects and finishes the WebSocket handshake. Raises BidiError when the browser does not answer."""
        self.host = host                        # always 127.0.0.1: the browser listens on this machine only
        self.port = port                        # the remote debugging port Firefox was started with
        self.timeout_seconds = timeout_seconds  # how long one command may take
        self.next_command_id = 1                # BiDi matches answers to commands by this number
        self.waiting_events = []                # events that arrived while we waited for an answer
        self.event_handlers = {}                # event name -> function called at once when that event arrives
        self.early_answers = {}                 # answers that arrived while a handler's own command was waiting
        self.buffer = b""                       # bytes read from the socket but not used yet

        try:
            self.sock = socket.create_connection((host, port), timeout=timeout_seconds)
        except OSError as error:
            raise BidiError(f"Cannot connect to {host}:{port}: {error}")
        self._handshake(path)

    def close(self):
        """Sends a close frame and closes the socket. Never raises."""
        try:
            self._send_frame(0x8, b"")
        except OSError:
            pass
        try:
            self.sock.close()
        except OSError:
            pass

    # ********************************************
    # * BIDI CONNECTION: COMMANDS AND EVENTS     *
    # ********************************************

    def send_command(self, method, params=None):
        """Sends one BiDi command and returns its result (a dict). Raises BidiError on an error answer."""
        command_id = self.next_command_id
        self.next_command_id += 1
        message = {"id": command_id, "method": method, "params": params or {}}
        self._send_frame(0x1, json.dumps(message).encode("utf-8"))

        deadline = time.monotonic() + self.timeout_seconds
        while command_id not in self.early_answers:
            try:
                message = self._read_message(deadline)
            except BidiError as error:
                raise BidiError(f"{method}: {error}")
            if message.get("type") == "event":
                self._handle_event(message)
            elif "id" in message:
                # Usually our answer; a handler's command may also have read the answer of the command it interrupted.
                self.early_answers[message["id"]] = message

        answer = self.early_answers.pop(command_id)
        if answer.get("type") == "error":
            raise BidiError(f"{method} failed: {answer.get('error')}: {answer.get('message')}")
        return answer.get("result", {})

    def on_event(self, method, handler):
        """Calls handler(params) at once whenever an event of this kind arrives, even while a command waits."""
        self.event_handlers[method] = handler

    def take_events(self, method=None):
        """Returns the events that arrived so far (only those of one kind when method is given) and forgets them."""
        taken = [event for event in self.waiting_events if method is None or event.get("method") == method]
        self.waiting_events = [event for event in self.waiting_events if event not in taken]
        return taken

    def wait_for_event(self, method, seconds):
        """Waits up to the given seconds for one event of the given kind and returns it, or None."""
        deadline = time.monotonic() + seconds
        while True:
            found = self.take_events(method)
            if found:
                self.waiting_events = found[1:] + self.waiting_events
                return found[0]
            if time.monotonic() >= deadline:
                return None
            try:
                message = self._read_message(deadline)
            except BidiError:
                return None
            if message.get("type") == "event":
                self._handle_event(message)
            elif "id" in message:
                self.early_answers[message["id"]] = message

    # ********************************************
    # * BIDI CONNECTION: WEBSOCKET HELPERS       *
    # ********************************************

    def _handle_event(self, event):
        """Gives an event to its handler, or keeps it for take_events() when it has none."""
        handler = self.event_handlers.get(event.get("method"))
        if handler is None:
            self.waiting_events.append(event)
        else:
            handler(event.get("params", {}))

    def _handshake(self, path):
        """Sends the HTTP upgrade request and checks the browser agreed (status 101)."""
        key = base64.b64encode(os.urandom(16)).decode("ascii")
        request = (
            f"GET {path} HTTP/1.1\r\n"
            f"Host: {self.host}:{self.port}\r\n"
            "Upgrade: websocket\r\n"
            "Connection: Upgrade\r\n"
            f"Sec-WebSocket-Key: {key}\r\n"
            "Sec-WebSocket-Version: 13\r\n"
            "\r\n"
        )
        self.sock.sendall(request.encode("ascii"))
        deadline = time.monotonic() + self.timeout_seconds
        while b"\r\n\r\n" not in self.buffer:
            if time.monotonic() >= deadline:
                raise BidiError("The browser did not answer the WebSocket handshake")
            self.buffer += self._receive_some()
        header, self.buffer = self.buffer.split(b"\r\n\r\n", 1)
        status_line = header.split(b"\r\n", 1)[0].decode("ascii", "replace")
        if " 101 " not in status_line + " ":
            raise BidiError(f"The browser refused the WebSocket: {status_line}")

    def _send_frame(self, opcode, payload):
        """Sends one frame. Frames from a client must be masked with 4 random bytes (the WebSocket rule)."""
        first_byte = 0x80 | opcode  # 0x80: this is the last (only) frame of the message
        length = len(payload)
        if length < 126:
            header = struct.pack("!BB", first_byte, 0x80 | length)
        elif length < 65536:
            header = struct.pack("!BBH", first_byte, 0x80 | 126, length)
        else:
            header = struct.pack("!BBQ", first_byte, 0x80 | 127, length)
        mask = os.urandom(4)
        masked = bytes(byte ^ mask[index % 4] for index, byte in enumerate(payload))
        self.sock.sendall(header + mask + masked)

    def _read_message(self, deadline):
        """Reads frames until one whole text message is in, and returns it as a dict."""
        parts = []
        while True:
            opcode, is_last, payload = self._read_frame(deadline)
            if opcode == 0x9:                 # ping: answer with pong
                self._send_frame(0xA, payload)
                continue
            if opcode == 0xA:                 # pong: nothing to do
                continue
            if opcode == 0x8:                 # close
                raise BidiError("The browser closed the connection")
            parts.append(payload)             # 0x1 text, or 0x0 the next part of it
            if is_last:
                return json.loads(b"".join(parts).decode("utf-8"))

    def _read_frame(self, deadline):
        """Reads one frame and returns (opcode, is_last, payload). Frames from the browser are never masked."""
        first, second = self._read_exactly(2, deadline)
        is_last = bool(first & 0x80)
        opcode = first & 0x0F
        length = second & 0x7F
        if length == 126:
            length = struct.unpack("!H", self._read_exactly(2, deadline))[0]
        elif length == 127:
            length = struct.unpack("!Q", self._read_exactly(8, deadline))[0]
        return opcode, is_last, self._read_exactly(length, deadline)

    def _read_exactly(self, count, deadline):
        """Returns exactly count bytes, reading from the socket as needed."""
        while len(self.buffer) < count:
            if time.monotonic() >= deadline:
                raise BidiError("Timed out waiting for the browser")
            self.buffer += self._receive_some()
        wanted, self.buffer = self.buffer[:count], self.buffer[count:]
        return wanted

    def _receive_some(self):
        """Reads what the socket has (waits at most one second). Raises BidiError when the connection is gone."""
        self.sock.settimeout(1.0)
        try:
            data = self.sock.recv(65536)
        except socket.timeout:
            return b""
        except OSError as error:
            raise BidiError(f"Connection to the browser broke: {error}")
        if data == b"":
            raise BidiError("The browser closed the connection")
        return data
