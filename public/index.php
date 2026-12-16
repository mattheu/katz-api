<?php

declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('zend.exception_ignore_args', '1');

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

try {
    $config = Katz\Config::load($root);
    $db = Katz\Db::open($config['dbPath']);
} catch (Throwable $e) {
    // Fails before Slim's error handling exists, so answer in the same shape by hand.
    error_log((string) $e);
    http_response_code(500);
    header('Content-Type: application/json');
    echo '{"error":{"code":"server_error","message":"Something went wrong."}}';
    exit;
}

Katz\AppFactory::create($db, $config['allowedOrigins'])->run();
