<?php

declare(strict_types=1);

namespace Katz;

use Katz\Connect4\GameController;
use Katz\Middleware\Auth;
use Katz\Middleware\Cors;
use PDO;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\App;
use Slim\Factory\AppFactory as SlimAppFactory;
use Slim\Routing\RouteCollectorProxy;

final class AppFactory
{
    /** @param list<string> $allowedOrigins */
    public static function create(PDO $db, array $allowedOrigins): App
    {
        $app = SlimAppFactory::create();
        $games = new GameController($db);

        $app->group('/v1', function (RouteCollectorProxy $v1) use ($games) {
            $v1->get('/me', function (Request $request, Response $response) {
                $user = $request->getAttribute(Auth::USER);
                return Json::write($response, ['id' => $user['id'], 'username' => $user['username']]);
            });
            $v1->get('/connect4/game', [$games, 'latest']);
            $v1->post('/connect4/game', [$games, 'create']);
            // Game ids are 16 lowercase hex characters; anything else 404s before the database.
            $v1->post('/connect4/game/{id:[0-9a-f]{16}}/moves', [$games, 'move']);
        });

        // Slim runs middleware last-added first: CORS wraps the error handler,
        // which wraps auth, so error responses still carry CORS headers.
        $app->add(new Auth(new Users($db)));
        $app->addErrorMiddleware(false, false, false)
            ->setDefaultErrorHandler(new ErrorHandler($app->getResponseFactory()));
        $app->add(new Cors($app->getResponseFactory(), $allowedOrigins));

        return $app;
    }
}
