<?php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

if (preg_match('#^(?:/[^/]+)?/api(?:/(.*))?$#', $path, $m)) {
    $sub = $m[1] ?? '';

    if (preg_match('#^(config|includes)(/|$)#', $sub)) {
        http_response_code(403);
        return true;
    }

    $map = [
        '#^v1/(login|logout|me)/?$#' => 'v1/login.php',
        '#^v1/books(/.*)?$#'         => 'v1/books.php',
        '#^v1/users(/.*)?$#'         => 'v1/users.php',
        '#^v1/settings/?$#'          => 'v1/settings.php',
        '#^v1/transactions(/.*)?$#'  => 'v1/transactions.php',
        '#^v1/\w+\.php(/.*)?$#'      => null,                    
    ];
    $target = 'index.php';                                         
    foreach ($map as $pattern => $file) {
        if (preg_match($pattern, $sub, $mm)) {
            $target = $file ?? preg_replace('#^(v1/\w+\.php).*#', '$1', $sub);
            break;
        }
    }
    require __DIR__ . '/../api/' . $target;
    return true;
}
return false; 
