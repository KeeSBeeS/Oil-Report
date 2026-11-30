<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Minimal router. Patterns support {id} placeholders (digits only).
 */
final class Router
{
    private array $routes = ['GET' => [], 'POST' => []];

    public function get(string $pattern, callable|array $handler): void
    {
        $this->routes['GET'][$pattern] = $handler;
    }

    public function post(string $pattern, callable|array $handler): void
    {
        $this->routes['POST'][$pattern] = $handler;
    }

    public function dispatch(string $method, string $path): void
    {
        $method = strtoupper($method);
        if (!isset($this->routes[$method])) {
            Response::abort(405, 'Method not allowed.');
        }

        foreach ($this->routes[$method] as $pattern => $handler) {
            $regex = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[0-9]+)', $pattern) . '$#';
            if (preg_match($regex, $path, $matches)) {
                $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
                $params = array_map('intval', $params);

                if (is_array($handler)) {
                    [$class, $action] = $handler;
                    (new $class())->{$action}($params);
                } else {
                    $handler($params);
                }
                return;
            }
        }

        Response::abort(404, 'That page does not exist.');
    }
}
