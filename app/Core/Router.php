<?php

declare(strict_types=1);

namespace App\Core;

final class Router
{
    /** @var list<array{method:string, segments:list<string>, handler:array{0:class-string,1:string}}> */
    private array $routes = [];

    public function get(string $pattern, array $handler): void
    {
        $this->add('GET', $pattern, $handler);
    }

    public function post(string $pattern, array $handler): void
    {
        $this->add('POST', $pattern, $handler);
    }

    private function add(string $method, string $pattern, array $handler): void
    {
        $this->routes[] = ['method' => $method, 'segments' => self::split($pattern), 'handler' => $handler];
    }

    public function dispatch(Request $request): Response
    {
        $path = self::split($request->path);
        $method = $request->method === 'HEAD' ? 'GET' : $request->method;
        $pathMatched = false;

        foreach ($this->routes as $route) {
            $params = self::match($route['segments'], $path);
            if ($params === null) {
                continue;
            }
            $pathMatched = true;
            if ($route['method'] !== $method) {
                continue;
            }
            [$class, $action] = $route['handler'];
            return (new $class())->$action($request, $params);
        }

        if ($pathMatched) {
            return Response::html(View::render('errors.405', ['title' => 'Nepovolená metoda', 'user' => \App\Services\Auth\Auth::user(), 'httpStatus' => 405]), 405);
        }
        return Response::html(View::render('errors.404', ['title' => 'Stránka nenalezena', 'user' => \App\Services\Auth\Auth::user(), 'httpStatus' => 404]), 404);
    }

    /** @return list<string> */
    private static function split(string $path): array
    {
        $path = trim($path, '/');
        return $path === '' ? [] : explode('/', $path);
    }

    /** @return array<string,string>|null */
    private static function match(array $route, array $path): ?array
    {
        if (count($route) !== count($path)) {
            return null;
        }
        $params = [];
        foreach ($route as $i => $seg) {
            if (str_starts_with($seg, '{') && str_ends_with($seg, '}')) {
                $params[trim($seg, '{}')] = $path[$i];
            } elseif ($seg !== $path[$i]) {
                return null;
            }
        }
        return $params;
    }
}
