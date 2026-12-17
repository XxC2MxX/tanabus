<?php
// Routeur pour le serveur de développement PHP :
//   php -S localhost:8000 -t public tests/router.php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (str_starts_with($path, '/api')) {
    $_SERVER['SCRIPT_NAME'] = '/api/index.php';
    require __DIR__ . '/../public/api/index.php';
    return true;
}
return false;
