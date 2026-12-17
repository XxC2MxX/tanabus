<?php
declare(strict_types=1);

// Point d'entrée unique de l'API : /api/...
require __DIR__ . '/../../src/bootstrap.php';

use TanaBus\Config;
use TanaBus\Controller\ValidationException;
use TanaBus\HttpException;
use TanaBus\Response;
use TanaBus\Router;

try {
    $router = new Router();
    (require __DIR__ . '/../../src/routes.php')($router);
    $router->dispatch();
} catch (ValidationException $e) {
    http_response_code(422);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['error' => ['code' => 'validation', 'message' => $e->getMessage(), 'fields' => $e->fields]], JSON_UNESCAPED_UNICODE);
} catch (HttpException $e) {
    Response::error($e->status, $e->errorCode, $e->getMessage());
} catch (Throwable $e) {
    error_log('[TanaBus] ' . $e::class . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    $msg = Config::get('debug') ? $e->getMessage() : 'Erreur interne du serveur.';
    Response::error(500, 'server_error', $msg);
}
