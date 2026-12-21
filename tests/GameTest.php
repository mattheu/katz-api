<?php

declare(strict_types=1);

namespace Katz\Tests;

final class GameTest extends ApiTestCase
{
    private const MATT = '7e29ee7e-ec8c-4abf-a102-3fc214d7354c';
    private const PLAYER2 = '0b6f3c1e-2a4d-4e8f-9b1a-5c7d9e0f1a2b';

    private string $matt;
    private string $player2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->matt = $this->users->add(self::MATT, 'matt');
        $this->player2 = $this->users->add(self::PLAYER2, 'player2');
    }

    /** @return array<string, mixed> */
    private function start(string $key, string $side = 'dogs'): array
    {
        $response = $this->request('POST', '/v1/connect4/game', $key, ['side' => $side]);
        self::assertSame(201, $response->getStatusCode(), (string) $response->getBody());
        return self::json($response)['game'];
    }

    private function move(string $key, string $id, int $column, int $moveCount): \Psr\Http\Message\ResponseInterface
    {
        return $this->request('POST', "/v1/connect4/game/{$id}/moves", $key, ['column' => $column, 'moveCount' => $moveCount]);
    }

    public function testNoGameYet(): void
    {
        $response = $this->request('GET', '/v1/connect4/game', $this->matt);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['game' => null], self::json($response));
    }

    public function testCreateGivesEachPlayerTheirSide(): void
    {
        $game = $this->start($this->matt, 'dogs');
        self::assertSame('', $game['moves']);
        self::assertSame('dogs', $game['firstSide']);
        self::assertSame('dogs', $game['you']);
        self::assertSame('playing', $game['status']);
        self::assertNull($game['winner']);
        self::assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $game['updatedAt']);

        $theirs = self::json($this->request('GET', '/v1/connect4/game', $this->player2))['game'];
        self::assertSame($game['id'], $theirs['id']);
        self::assertSame('cats', $theirs['you']);
    }

    public function testCreateRejectsBadSide(): void
    {
        self::assertError($this->request('POST', '/v1/connect4/game', $this->matt, ['side' => 'birds']), 422, 'bad_request');
        self::assertError($this->request('POST', '/v1/connect4/game', $this->matt, '{not json'), 422, 'bad_request');
    }

    public function testMovesAlternate(): void
    {
        $game = $this->start($this->matt);

        $response = $this->move($this->matt, $game['id'], 4, 0);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('4', self::json($response)['game']['moves']);

        $response = $this->move($this->player2, $game['id'], 4, 1);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('44', self::json($response)['game']['moves']);
        self::assertSame('cats', self::json($response)['game']['you']);
    }

    public function testStaleMoveCountCarriesTheGame(): void
    {
        $game = $this->start($this->matt);
        $this->move($this->matt, $game['id'], 4, 0);

        $response = $this->move($this->player2, $game['id'], 3, 0);
        self::assertError($response, 409, 'stale');
        self::assertSame('4', self::json($response)['game']['moves']);
    }

    public function testNotYourTurn(): void
    {
        $game = $this->start($this->matt);
        $response = $this->move($this->player2, $game['id'], 4, 0);
        self::assertError($response, 409, 'not_your_turn');
        self::assertSame($game['id'], self::json($response)['game']['id']);
    }

    public function testColumnFull(): void
    {
        $game = $this->start($this->matt);
        $keys = [$this->matt, $this->player2];
        for ($i = 0; $i < 6; $i++) {
            self::assertSame(200, $this->move($keys[$i % 2], $game['id'], 1, $i)->getStatusCode());
        }
        self::assertError($this->move($this->matt, $game['id'], 1, 6), 422, 'column_full');
    }

    public function testOutOfRangeValuesAreBadRequests(): void
    {
        $game = $this->start($this->matt);
        self::assertError($this->move($this->matt, $game['id'], 8, 0), 422, 'bad_request');
        self::assertError($this->move($this->matt, $game['id'], 0, 0), 422, 'bad_request');
        self::assertError(
            $this->request('POST', "/v1/connect4/game/{$game['id']}/moves", $this->matt, ['column' => '4', 'moveCount' => 0]),
            422,
            'bad_request',
        );
    }

    public function testWinSetsStatusAndWinnerThenEndsTheGame(): void
    {
        $game = $this->start($this->matt, 'cats');
        $keys = [$this->matt, $this->player2];
        foreach (str_split('112233') as $i => $column) {
            self::assertSame(200, $this->move($keys[$i % 2], $game['id'], (int) $column, $i)->getStatusCode());
        }

        $won = self::json($this->move($this->matt, $game['id'], 4, 6))['game'];
        self::assertSame('won', $won['status']);
        self::assertSame('cats', $won['winner']);
        self::assertSame('1122334', $won['moves']);

        self::assertError($this->move($this->player2, $game['id'], 5, 7), 409, 'game_over');
    }

    public function testNewGameAbandonsTheOldOne(): void
    {
        $old = $this->start($this->matt);
        $this->move($this->matt, $old['id'], 4, 0);

        $new = $this->start($this->player2, 'cats');
        self::assertNotSame($old['id'], $new['id']);
        self::assertSame('abandoned', $this->db->query("SELECT status FROM connect4_games WHERE id = '{$old['id']}'")->fetchColumn());

        $latest = self::json($this->request('GET', '/v1/connect4/game', $this->matt))['game'];
        self::assertSame($new['id'], $latest['id']);
        self::assertSame('dogs', $latest['you']);

        $response = $this->move($this->player2, $old['id'], 3, 1);
        self::assertError($response, 409, 'game_over');
        self::assertSame('abandoned', self::json($response)['game']['status']);
    }

    public function testNoOpponentWithOneUser(): void
    {
        $this->db->exec("DELETE FROM users WHERE username = 'player2'");
        self::assertError($this->request('POST', '/v1/connect4/game', $this->matt, ['side' => 'cats']), 422, 'no_opponent');
    }

    public function testNoOpponentWithThreeUsers(): void
    {
        $this->users->add('5f0e8d2c-1b3a-4c6d-8e9f-0a1b2c3d4e5f', 'sam');
        self::assertError($this->request('POST', '/v1/connect4/game', $this->matt, ['side' => 'cats']), 422, 'no_opponent');
    }

    public function testGameYouAreNotInIs404(): void
    {
        $game = $this->start($this->matt);
        $outsider = $this->users->add('5f0e8d2c-1b3a-4c6d-8e9f-0a1b2c3d4e5f', 'sam');

        self::assertError($this->move($outsider, $game['id'], 4, 0), 404, 'not_found');
        self::assertError($this->move($this->matt, 'doesnotexist', 4, 0), 404, 'not_found');
    }

    public function testMalformedGameIdIs404(): void
    {
        $game = $this->start($this->matt);
        foreach ([strtoupper($game['id']), $game['id'] . '0', substr($game['id'], 1), "x'%20OR%201=1"] as $id) {
            self::assertError($this->move($this->matt, $id, 4, 0), 404, 'not_found');
        }
    }

    public function testOversizedBodyIsRejected(): void
    {
        $game = $this->start($this->matt);
        $pad = str_repeat('x', 2048);
        self::assertError($this->request('POST', '/v1/connect4/game', $this->matt, ['side' => 'cats', 'pad' => $pad]), 413, 'too_large');
        self::assertError($this->request('POST', "/v1/connect4/game/{$game['id']}/moves", $this->matt, ['column' => 4, 'moveCount' => 0, 'pad' => $pad]), 413, 'too_large');
        // Nothing was played.
        self::assertSame('', self::json($this->request('GET', '/v1/connect4/game', $this->matt))['game']['moves']);
    }
}
