<?php
/* =============================================================================
   Router — sends each API request to the right controller method.
   -----------------------------------------------------------------------------
   Routing by convention, so no shared route file has to be edited:
     /api/orders/...          → OrdersController
     /api/vehicle-types/...   → VehicleTypesController
   The first part of the path picks the controller. Each controller lists its
   own routes in routes(), as [HTTP method, pattern, method name]:
       ['GET',   '',            'list']      GET   /api/orders
       ['GET',   '{id}',        'show']      GET   /api/orders/1004
       ['PATCH', '{id}/status', 'status']    PATCH /api/orders/1004/status
   A placeholder whose name ends in "id" ({id}, {orderId}) only matches
   numbers and is passed as an int; any other placeholder ({code}) matches
   letters, numbers, "-" and "_". The values arrive in $params.
   ============================================================================= */
class Router
{
    public static function dispatch(string $method, string $path): void
    {
        $segments = array_values(array_filter(explode('/', trim($path, '/')), 'strlen'));
        if (!$segments) {
            throw new ApiException('No API resource requested. Try /api/status', 404);
        }

        $resource = strtolower(array_shift($segments));
        if (!preg_match('/^[a-z][a-z0-9-]*$/', $resource)) {
            throw new ApiException('Unknown API resource', 404);
        }
        $class = str_replace(' ', '', ucwords(str_replace('-', ' ', $resource))) . 'Controller';
        if (!class_exists($class) || !is_subclass_of($class, 'Controller')) {
            throw new ApiException("Unknown API resource: $resource", 404);
        }

        $controller = new $class();
        $rest = implode('/', $segments);
        $allowed = [];

        foreach ($controller->routes() as [$routeMethod, $pattern, $action]) {
            $params = self::match($pattern, $rest);
            if ($params === null) {
                continue;
            }
            if ($routeMethod !== $method) {
                $allowed[] = $routeMethod;
                continue;
            }
            $controller->$action($params);
            return;
        }

        if ($allowed) {
            header('Allow: ' . implode(', ', array_unique($allowed)));
            throw new ApiException("Method $method is not allowed here", 405);
        }
        throw new ApiException('API endpoint not found', 404);
    }

    /** Returns the placeholder values if $path matches $pattern, otherwise null. */
    private static function match(string $pattern, string $path): ?array
    {
        $regex = preg_replace_callback('/\{(\w+)\}/', function (array $m): string {
            $isId = (bool) preg_match('/id$/i', $m[1]);
            return '(?P<' . $m[1] . '>' . ($isId ? '[0-9]+' : '[A-Za-z0-9_-]+') . ')';
        }, trim($pattern, '/'));

        if (!preg_match('#^' . $regex . '$#', trim($path, '/'), $matches)) {
            return null;
        }
        $params = [];
        foreach ($matches as $key => $value) {
            if (is_string($key)) {
                $params[$key] = preg_match('/id$/i', $key) ? (int) $value : $value;
            }
        }
        return $params;
    }
}
