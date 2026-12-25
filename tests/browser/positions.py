# ********************************************
# * REFERENCE POSITIONS AND LINES            *
# ********************************************
#
# Used by the play journeys. Every position and line here comes from a
# published source, named next to it; none is made up for the tests. Moves
# are written as UCI (from-square, to-square, and the new piece for a
# promotion), the way the board reports them.

# The first moves of the King's Pawn Game, 1.e4 e5: the most common opening.
KINGS_PAWN_GAME = ["e2e4", "e7e5"]

# Fool's Mate, 1.f3 e5 2.g4 Qh4#: the shortest possible checkmate (Black
# wins on move 2). Found in any chess primer, e.g. Wikipedia, "Fool's mate".
FOOLS_MATE = ["f2f3", "e7e5", "g2g4", "d8h4"]

# Perft "Position 5" from chessprogramming.org, "Perft Results" (also used
# by tests/Chess/PerftTest.php). White to move; the pawn on d7 can take on
# c8 and become a queen: d7c8q.
PERFT_POSITION_5 = "rnbq1k1r/pp1Pbppp/2p5/8/2B5/8/PPP1NnPP/RNBQK2R w KQ - 1 8"
PERFT_POSITION_5_PROMOTION = "d7c8q"
