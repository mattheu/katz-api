<?php

declare(strict_types=1);

namespace Katz\Tests;

use Dotenv\Dotenv;
use Katz\AppFactory;
use Katz\Config;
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

    protected PDO $db;
    protected App $app;
    protected Users $users;

    // Tests that break the schema on purpose reset this so the next one rebuilds it.
    protected static bool $migrated = false;

    protected function setUp(): void
    {
        Dotenv::createImmutable(dirname(__DIR__))->safeLoad();
        $this->db = Db::open(Config::db('TEST_'));
        if (!self::$migrated) {
            // Start each run from an empty schema, so the migrations are tested too.
            $this->db->exec('DROP TABLE IF EXISTS connect4_games, users, schema_migrations');
            (new Migrator($this->db, dirname(__DIR__) . '/migrations'))->run();
            self::$migrated = true;
        }
        $this->db->exec('DELETE FROM connect4_games');
        $this->db->exec('DELETE FROM users');
        $this->users = new Users($this->db);
        $this->app = AppFactory::create($this->db, [self::ORIGIN, 'http://localhost:8765']);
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
