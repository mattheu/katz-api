<?php

declare(strict_types=1);

namespace Katz\Tests;

final class CorsTest extends ApiTestCase
{
    public function testPreflightFromAllowedOrigin(): void
    {
        $response = $this->request('OPTIONS', '/v1/connect4/game', null, null, [
            'Origin' => self::ORIGIN,
            'Access-Control-Request-Method' => 'POST',
        ]);
        self::assertSame(204, $response->getStatusCode());
        self::assertSame(self::ORIGIN, $response->getHeaderLine('Access-Control-Allow-Origin'));
        self::assertSame('Authorization, Content-Type', $response->getHeaderLine('Access-Control-Allow-Headers'));
        self::assertSame('GET, POST, OPTIONS', $response->getHeaderLine('Access-Control-Allow-Methods'));
        self::assertSame('86400', $response->getHeaderLine('Access-Control-Max-Age'));
        self::assertSame('Origin', $response->getHeaderLine('Vary'));
    }

    public function testPreflightFromDisallowedOrigin(): void
    {
        $response = $this->request('OPTIONS', '/v1/connect4/game', null, null, [
            'Origin' => 'https://evil.example',
            'Access-Control-Request-Method' => 'POST',
        ]);
        self::assertSame(204, $response->getStatusCode());
        foreach (array_keys($response->getHeaders()) as $name) {
            self::assertStringStartsNotWith('access-control-', strtolower($name));
        }
    }

    public function testErrorResponsesToAllowedOriginCarryCors(): void
    {
        $response = $this->request('GET', '/v1/me', null, null, ['Origin' => self::ORIGIN]);
        self::assertSame(401, $response->getStatusCode());
        self::assertSame(self::ORIGIN, $response->getHeaderLine('Access-Control-Allow-Origin'));
    }

    public function testOtherOriginsGetNoCorsHeaders(): void
    {
        $response = $this->request('GET', '/v1/me', null, null, ['Origin' => 'https://evil.example']);
        self::assertSame('', $response->getHeaderLine('Access-Control-Allow-Origin'));
    }
}
