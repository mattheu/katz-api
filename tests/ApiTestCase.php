<?php

declare(strict_types=1);

namespace Katz\Tests;

use Katz\AppFactory;
use Katz\Db;
use Katz\Migrator;
use Katz\Users;
use PDO;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Slim\App;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;

abstract class ApiTestCase extends TestCase
{
    protected const ORIGIN = 'https://katz.on-forge.com';

    protected string $dbPath;
    protected PDO $db;
    protected App $app;
    protected Users $users;

    protected function setUp(): void
    {
        $this->dbPath = sys_get_temp_dir() . '/katz-test-' . bin2hex(random_bytes(6)) . '.sqlite';
        $this->db = Db::open($this->dbPath);
        (new Migrator($this->db, dirname(__DIR__) . '/migrations'))->run();
        $this->users = new Users($this->db);
        $this->app = AppFactory::create($this->db, [self::ORIGIN, 'http://localhost:8765']);
    }

    protected function tearDown(): void
    {
        unset($this->app, $this->users, $this->db);
        foreach (['', '-wal', '-shm'] as $suffix) {
            @unlink($this->dbPath . $suffix);
        }
    }

    /** @param array<string, string> $headers */
    protected function request(string $method, string $path, ?string $key = null, mixed $body = null, array $headers = []): ResponseInterface
    {
        $request = (new ServerRequestFactory())->createServerRequest($method, $path);
        if ($key !== null) {
            $request = $request->withHeader('Authorization', 'Bearer ' . $key);
        }
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }
        if ($body !== null) {
            $json = is_string($body) ? $body : json_encode($body);
            $request = $request->withHeader('Content-Type', 'application/json')
                ->withBody((new StreamFactory())->createStream($json));
        }
        return $this->app->handle($request);
    }

    /** @return array<string, mixed> */
    protected static function json(ResponseInterface $response): array
    {
        return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
    }

    protected static function assertError(ResponseInterface $response, int $status, string $code): void
    {
        self::assertSame($status, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame($code, self::json($response)['error']['code']);
    }
}
