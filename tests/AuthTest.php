<?php

declare(strict_types=1);

namespace Katz\Tests;

final class AuthTest extends ApiTestCase
{
    public function testMissingKey(): void
    {
        self::assertError($this->request('GET', '/v1/me'), 401, 'unauthorised');
    }

    public function testMalformedKey(): void
    {
        self::assertError($this->request('GET', '/v1/me', 'katz_short'), 401, 'unauthorised');
        self::assertError($this->request('GET', '/v1/me', 'nope_' . str_repeat('a', 43)), 401, 'unauthorised');
        self::assertError($this->request('GET', '/v1/me', null, null, ['Authorization' => 'Basic abc']), 401, 'unauthorised');
    }

    public function testUnknownKey(): void
    {
        self::assertError($this->request('GET', '/v1/me', 'katz_' . str_repeat('a', 43)), 401, 'unauthorised');
    }

    public function testValidKey(): void
    {
        $key = $this->users->add('7e29ee7e-ec8c-4abf-a102-3fc214d7354c', 'matt');
        self::assertMatchesRegularExpression('/^katz_[A-Za-z0-9_-]{43}$/', $key);

        $response = $this->request('GET', '/v1/me', $key);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['id' => '7e29ee7e-ec8c-4abf-a102-3fc214d7354c', 'username' => 'matt'], self::json($response));
    }

    public function testRotatedKeyReplacesTheOldOne(): void
    {
        $old = $this->users->add('7e29ee7e-ec8c-4abf-a102-3fc214d7354c', 'matt');
        $new = $this->users->rotate('matt');
        self::assertError($this->request('GET', '/v1/me', $old), 401, 'unauthorised');
        self::assertSame(200, $this->request('GET', '/v1/me', $new)->getStatusCode());
    }

    public function testOnlyTheHashIsStored(): void
    {
        $key = $this->users->add('7e29ee7e-ec8c-4abf-a102-3fc214d7354c', 'matt');
        self::assertSame(hash('sha256', $key), $this->db->query('SELECT key_hash FROM users')->fetchColumn());
    }

    public function testUnknownRouteIs404WithErrorShape(): void
    {
        $key = $this->users->add('7e29ee7e-ec8c-4abf-a102-3fc214d7354c', 'matt');
        self::assertError($this->request('GET', '/v1/nope', $key), 404, 'not_found');
        self::assertError($this->request('DELETE', '/v1/me', $key), 404, 'not_found');
    }

    public function testServerErrorHidesDetails(): void
    {
        $key = $this->users->add('7e29ee7e-ec8c-4abf-a102-3fc214d7354c', 'matt');
        $this->db->exec('DROP TABLE connect4_games');
        self::$migrated = false;
        $log = ini_set('error_log', '/dev/null');
        try {
            $response = $this->request('GET', '/v1/connect4/game', $key);
        } finally {
            ini_set('error_log', (string) $log);
        }
        self::assertError($response, 500, 'server_error');
        self::assertSame(['error' => ['code' => 'server_error', 'message' => 'Something went wrong.']], self::json($response));
    }
}
