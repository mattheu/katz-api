<?php

declare(strict_types=1);

namespace Katz\Connect4;

use Katz\ApiError;
use Katz\Db;
use Katz\Json;
use Katz\Middleware\Auth;
use PDO;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use RuntimeException;

final class GameController
{
    public function __construct(private PDO $db)
    {
    }

    public function latest(Request $request, Response $response): Response
    {
        $user = $request->getAttribute(Auth::USER);
        // seq breaks ties between games created in the same second.
        $stmt = $this->db->prepare(
            'SELECT * FROM connect4_games WHERE starter_id = ? OR opponent_id = ? ORDER BY created_at DESC, seq DESC LIMIT 1'
        );
        $stmt->execute([$user['id'], $user['id']]);
        $row = $stmt->fetch();

        return Json::write($response, ['game' => $row ? self::present($row, $user['id']) : null]);
    }

    public function create(Request $request, Response $response): Response
    {
        $user = $request->getAttribute(Auth::USER);
        $side = Json::body($request)['side'] ?? null;
        if ($side !== 'cats' && $side !== 'dogs') {
            throw ApiError::badRequest('side must be "cats" or "dogs".');
        }

        $row = Db::transaction($this->db, function () use ($user, $side) {
            // Locking every user, always in the same order, serialises two
            // players starting games at once without deadlocking.
            $ids = $this->db->query('SELECT id FROM users ORDER BY id FOR UPDATE')->fetchAll(PDO::FETCH_COLUMN);
            $others = array_values(array_filter($ids, fn ($id) => $id !== $user['id']));
            if (count($others) !== 1) {
                throw new ApiError(422, 'no_opponent', 'There needs to be exactly one other player.');
            }
            $opponent = $others[0];
            $now = Db::now();

            $this->db->prepare(
                "UPDATE connect4_games SET status = 'abandoned', updated_at = :now
                 WHERE status = 'playing'
                   AND ((starter_id = :a1 AND opponent_id = :b1) OR (starter_id = :b2 AND opponent_id = :a2))"
            )->execute(['now' => $now, 'a1' => $user['id'], 'b1' => $opponent, 'a2' => $user['id'], 'b2' => $opponent]);

            $game = [
                'id' => bin2hex(random_bytes(8)),
                'starter_id' => $user['id'],
                'opponent_id' => $opponent,
                'first_side' => $side,
                'moves' => '',
                'status' => 'playing',
                'winner' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $this->db->prepare(
                'INSERT INTO connect4_games (id, starter_id, opponent_id, first_side, moves, status, winner, created_at, updated_at)
                 VALUES (:id, :starter_id, :opponent_id, :first_side, :moves, :status, :winner, :created_at, :updated_at)'
            )->execute($game);
            return $game;
        });

        return Json::write($response, ['game' => self::present($row, $user['id'])], 201);
    }

    /** @param array{id: string} $args */
    public function move(Request $request, Response $response, array $args): Response
    {
        $user = $request->getAttribute(Auth::USER);
        $body = Json::body($request);
        $column = $body['column'] ?? null;
        $moveCount = $body['moveCount'] ?? null;
        if (!is_int($column) || $column < 1 || $column > Rules::COLS) {
            throw ApiError::badRequest('column must be a whole number from 1 to 7.');
        }
        if (!is_int($moveCount) || $moveCount < 0 || $moveCount > Rules::MAX_MOVES) {
            throw ApiError::badRequest('moveCount must be a whole number from 0 to 42.');
        }

        $row = Db::transaction($this->db, function () use ($user, $args, $column, $moveCount) {
            $stmt = $this->db->prepare('SELECT * FROM connect4_games WHERE id = ? AND (starter_id = ? OR opponent_id = ?) FOR UPDATE');
            $stmt->execute([$args['id'], $user['id'], $user['id']]);
            $game = $stmt->fetch();
            if (!$game) {
                throw ApiError::notFound();
            }

            $carry = ['game' => self::present($game, $user['id'])];
            if ($game['status'] !== 'playing') {
                throw new ApiError(409, 'game_over', 'This game is over.', $carry);
            }
            if ($moveCount !== strlen($game['moves'])) {
                throw new ApiError(409, 'stale', 'The game has moved on since you last looked.', $carry);
            }
            if (Rules::sideToMove($moveCount, $game['first_side']) !== self::sideOf($game, $user['id'])) {
                throw new ApiError(409, 'not_your_turn', "It isn't your move.", $carry);
            }

            $moves = $game['moves'] . $column;
            $result = Rules::replay($moves, $game['first_side']);
            if ($result['error'] === 'full') {
                throw new ApiError(422, 'column_full', 'That column is full.');
            }
            if ($result['error'] !== null) {
                // Stored moves are always valid and a playing game has no winner, so this is corruption.
                throw new RuntimeException("Game {$game['id']} failed replay: {$result['error']}");
            }

            $game['moves'] = $moves;
            $game['winner'] = $result['winner'];
            $game['status'] = $result['winner'] !== null ? 'won' : ($result['draw'] ? 'draw' : 'playing');
            $game['updated_at'] = Db::now();
            $this->db->prepare('UPDATE connect4_games SET moves = ?, status = ?, winner = ?, updated_at = ? WHERE id = ?')
                ->execute([$game['moves'], $game['status'], $game['winner'], $game['updated_at'], $game['id']]);
            return $game;
        });

        return Json::write($response, ['game' => self::present($row, $user['id'])]);
    }

    /** @param array<string, mixed> $game */
    private static function sideOf(array $game, string $userId): string
    {
        return $game['starter_id'] === $userId ? $game['first_side'] : Rules::otherSide($game['first_side']);
    }

    /**
     * @param array<string, mixed> $game
     * @return array<string, mixed>
     */
    private static function present(array $game, string $userId): array
    {
        return [
            'id' => $game['id'],
            'moves' => $game['moves'],
            'firstSide' => $game['first_side'],
            'you' => self::sideOf($game, $userId),
            'status' => $game['status'],
            'winner' => $game['winner'],
            'updatedAt' => $game['updated_at'],
        ];
    }
}
