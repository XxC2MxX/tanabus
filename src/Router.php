<?php
declare(strict_types=1);

namespace TanaBus;

final class Router
{
    /** @var array<int,array{0:string,1:string,2:callable}> */
    private array $routes = [];

    public function add(string $method, string $pattern, callable $handler): void
    {
        // {id} -> nombre entier capturé
        $regex = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[0-9]+)', $pattern) . '$#';
        $this->routes[] = [$method, $regex, $handler];
    }

    public function dispatch(): void
    {
        $method = Request::method();
        $path = Request::path();
        $allowed = [];

        foreach ($this->routes as [$m, $regex, $handler]) {
            if (!preg_match($regex, $path, $matches)) {
                continue;
            }
            if ($m !== $method) {
                $allowed[] = $m;
                continue;
            }
            // Protection CSRF pour toute requête qui modifie des données
            if (!in_array($method, ['GET', 'HEAD'], true)) {
                Auth::verifyCsrf();
            }
            $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
            $result = $handler($params);
            ($result instanceof Response ? $result : new Response($result))->send();
            return;
        }

        if ($allowed) {
            header('Allow: ' . implode(', ', array_unique($allowed)));
            throw new HttpException(405, 'method_not_allowed', 'Méthode non autorisée.');
        }
        throw new HttpException(404, 'not_found', 'Ressource introuvable.');
    }
}
