<?php

/*********************
 * ONE HTTP RESPONSE *
 *********************/

declare(strict_types=1);

namespace PhpChess\Http;

use Closure;

/**
 * One HTTP response: status code, headers and body.
 *
 * Every controller returns a Response, including redirects and
 * refusals. Nothing is printed and nothing runs after the decision is made;
 * the kernel sends the returned object once, at the very end.
 *
 * A Response is never changed in place: withHeader() returns a copy, so a
 * response passed around cannot be altered by surprise.
 *
 * A download too big to hold in memory (the database backup) is a
 * streamed response: instead of a body it carries a function that prints the
 * content piece by piece when the response is sent (see stream()).
 *
 * Used in many places, among them GamesController, MembersController and
 * StatusController.
 */
final class Response
{
    /**
     * @param array<string, string> $headers  header name => value (PHPStan strict code check)
     * @param list<Cookie>          $cookies  cookies to set or remove (PHPStan strict code check)
     * @param (Closure(): void)|null $streamer prints the body while sending, for streamed downloads (PHPStan strict code check)
     */
    public function __construct(
        public readonly int $status = 200,
        public readonly string $body = '',
        public readonly array $headers = [],
        public readonly array $cookies = [],
        public readonly ?Closure $streamer = null,
    ) {
    }

    /******************
     * RESPONSE: HTML *
     ******************/

    /** An HTML page. */
    public static function html(string $body, int $status = 200): self
    {
        return new self($status, $body, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    /******************
     * RESPONSE: JSON *
     ******************/

    /**
     * A JSON answer, used by the API.
     *
     * @param array<mixed> $data (PHPStan strict code check)
     */
    public static function json(array $data, int $status = 200): self
    {
        $body = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return new self($status, $body, ['Content-Type' => 'application/json; charset=utf-8']);
    }

    /**********************
     * RESPONSE: REDIRECT *
     **********************/

    /** A redirect to another address (303: the browser follows with GET). */
    public static function redirect(string $url, int $status = 303): self
    {
        return new self($status, '', ['Location' => $url]);
    }

    /******************
     * RESPONSE: TEXT *
     ******************/

    /** A plain-text answer, for example from the job runner. */
    public static function text(string $body, int $status = 200): self
    {
        return new self($status, $body, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    /********************
     * RESPONSE: STREAM *
     ********************/

    /**
     * A file download printed piece by piece while it is sent: nothing
     * is kept in memory and nothing is written to disk.
     *
     * @param Closure(): void $streamer  prints the file's content with echo
     */
    public static function stream(string $fileName, string $contentType, Closure $streamer): self
    {
        return new self(200, '', [
            'Content-Type' => $contentType,
            'Content-Disposition' => 'attachment; filename="' . $fileName . '"',
            'Cache-Control' => 'no-store',
        ], [], $streamer);
    }

    /*************************
     * RESPONSE: WITH HEADER *
     *************************/

    /** Returns a copy with one header added or replaced. */
    public function withHeader(string $name, string $value): self
    {
        $headers = $this->headers;
        $headers[$name] = $value;

        return new self($this->status, $this->body, $headers, $this->cookies, $this->streamer);
    }

    /*************************
     * RESPONSE: WITH COOKIE *
     *************************/

    /** Returns a copy that also sets (or removes) one cookie. */
    public function withCookie(Cookie $cookie): self
    {
        $cookies = $this->cookies;
        $cookies[] = $cookie;

        return new self($this->status, $this->body, $this->headers, $cookies, $this->streamer);
    }

    /********************
     * RESPONSE: COOKIE *
     ********************/

    /** The cookie of this name set by this response, or null. */
    public function cookie(string $name): ?Cookie
    {
        foreach ($this->cookies as $cookie) {
            if ($cookie->name === $name) {
                return $cookie;
            }
        }

        return null;
    }

    /********************
     * RESPONSE: HEADER *
     ********************/

    /** The value of one header, or "" when it is not set. */
    public function header(string $name): string
    {
        return $this->headers[$name] ?? '';
    }

    /******************
     * RESPONSE: SEND *
     ******************/

    /** Sends status, headers and body to the browser. Called once, by public/index.php. */
    public function send(): void
    {
        http_response_code($this->status);
        // Don't tell strangers which PHP version runs the site (found by the ZAP scan).
        header_remove('X-Powered-By');
        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }
        foreach ($this->cookies as $cookie) {
            setcookie($cookie->name, $cookie->value, [
                'expires' => $cookie->expiresAt,
                'path' => $cookie->path,
                'secure' => $cookie->secure,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        echo $this->body;
        if ($this->streamer !== null) {
            ($this->streamer)();
        }
    }
}
