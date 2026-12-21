<?php

declare(strict_types=1);

namespace Katz\Connect4;

// Port of the app's src/features/connect4/rules.js board logic, minus the code
// encoding. Row 0 is the top, so discs fill from row ROWS - 1 upwards.
final class Rules
{
    public const COLS = 7;
    public const ROWS = 6;
    public const MAX_MOVES = self::COLS * self::ROWS;

    private const DIRECTIONS = [[0, 1], [1, 0], [1, 1], [1, -1]];

    public static function otherSide(string $side): string
    {
        return $side === 'cats' ? 'dogs' : 'cats';
    }

    // Whoever started moves on even counts; $count is moves already played.
    public static function sideToMove(int $count, string $firstSide): string
    {
        return $count % 2 === 0 ? $firstSide : self::otherSide($firstSide);
    }

    /**
     * Replaying is the validation: a bad column, a move into a full column or
     * a move after the game is won all set `error`.
     *
     * @return array{board: list<?string>, winner: ?string, draw: bool, error: ?string}
     */
    public static function replay(string $moves, string $firstSide): array
    {
        $board = array_fill(0, self::MAX_MOVES, null);
        $winner = null;
        $length = strlen($moves);

        for ($i = 0; $i < $length; $i++) {
            if (!ctype_digit($moves[$i]) || (int) $moves[$i] < 1 || (int) $moves[$i] > self::COLS) {
                return self::failed($board, $winner, 'column');
            }
            if ($winner !== null) {
                return self::failed($board, $winner, 'over');
            }
            $col = (int) $moves[$i] - 1;
            $row = self::ROWS - 1;
            while ($row >= 0 && $board[$row * self::COLS + $col] !== null) {
                $row--;
            }
            if ($row < 0) {
                return self::failed($board, $winner, 'full');
            }
            $board[$row * self::COLS + $col] = self::sideToMove($i, $firstSide);
            if (self::hasFour($board, $row, $col)) {
                $winner = $board[$row * self::COLS + $col];
            }
        }

        return [
            'board' => $board,
            'winner' => $winner,
            'draw' => $winner === null && $length === self::MAX_MOVES,
            'error' => null,
        ];
    }

    /** @param list<?string> $board */
    private static function failed(array $board, ?string $winner, string $error): array
    {
        return ['board' => $board, 'winner' => $winner, 'draw' => false, 'error' => $error];
    }

    /** @param list<?string> $board */
    private static function hasFour(array $board, int $row, int $col): bool
    {
        $side = $board[$row * self::COLS + $col];
        foreach (self::DIRECTIONS as [$dr, $dc]) {
            $count = 1;
            foreach ([1, -1] as $sign) {
                $r = $row + $dr * $sign;
                $c = $col + $dc * $sign;
                while ($r >= 0 && $r < self::ROWS && $c >= 0 && $c < self::COLS && $board[$r * self::COLS + $c] === $side) {
                    $count++;
                    $r += $dr * $sign;
                    $c += $dc * $sign;
                }
            }
            if ($count >= 4) {
                return true;
            }
        }
        return false;
    }
}
