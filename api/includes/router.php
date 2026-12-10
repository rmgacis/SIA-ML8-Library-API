<?php
/**
 * A tiny router used by each endpoint file in api/v1/.
 * Apache (api/.htaccess) decides WHICH file handles a URL; route() then matches
 * the HTTP method and the rest of the path to a handler function in that file.
 */

/** The route for this request, e.g. "/library/api/v1/books/101" -> "/v1/books/101". */
function currentRoute(): string
{
    $path  = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/';
    $pos   = strpos($path, '/api/');
    $route = $pos === false ? $path : substr($path, $pos + 4);
    // Requests made straight to a file (e.g. /api/v1/books.php/101) behave like the clean URL.
    $route = preg_replace('#^/index\.php#', '', $route);
    $route = preg_replace('#^/v1/(\w+)\.php#', '/v1/$1', $route);
    return '/' . trim($route, '/');
}

/**
 * Runs the handler whose method and path pattern match this request.
 *
 * @param array      $routes   List of [HTTP method, path regex, handler function name].
 *                             A number captured by the regex is passed to the handler as its ID.
 * @param array|null $notFound Optional [path regex, message, details]: a path that looks like a
 *                             resource but has a non-numeric ID (e.g. /v1/books/abc) gets this 404.
 */
function route(array $routes, ?array $notFound = null): void
{
    $method = $_SERVER['REQUEST_METHOD'];
    $route  = currentRoute();

    try {
        $pathMatched = false;
        foreach ($routes as [$routeMethod, $pattern, $handler]) {
            if (preg_match($pattern, $route, $m)) {
                $pathMatched = true;
                if ($routeMethod === $method) {
                    isset($m[1]) ? $handler((int)$m[1]) : $handler();
                    exit;
                }
            }
        }

        if ($pathMatched) {
            sendError(405, 'Method not allowed', "The $method method is not supported for this endpoint.");
        }
        if ($notFound !== null && preg_match($notFound[0], $route)) {
            sendError(404, $notFound[1], $notFound[2]);
        }
        sendError(404, 'Endpoint not found', "No endpoint matches $method $route.");

    } catch (PDOException $e) {
        error_log('[library-api] Database error: ' . $e->getMessage());
        sendError(500, 'Internal server error', 'Unable to connect to the library database. Please try again later.');
    } catch (Throwable $e) {
        error_log('[library-api] Unexpected error: ' . $e->getMessage());
        sendError(500, 'Internal server error', 'An unexpected error occurred.');
    }
}
