<?php
require_once __DIR__ . '/includes/bootstrap.php';

function apiIndex(): void
{
    sendJson([
        'name'      => 'Library REST API',
        'version'   => 'v1',
        'endpoints' => [
            'POST /v1/login', 'POST /v1/logout', 'GET /v1/me',
            'GET /v1/books', 'POST /v1/books', 'GET /v1/books/{id}', 'PUT /v1/books/{id}',
            'GET /v1/books/{id}/availability', 'PUT /v1/books/{id}/availability',
            'GET /v1/transactions', 'POST /v1/transactions', 'GET /v1/transactions/{id}',
            'PUT /v1/transactions/{id}/return',
            'GET /v1/users', 'POST /v1/users', 'GET /v1/users/{id}', 'PUT /v1/users/{id}',
            'DELETE /v1/users/{id}',
            'GET /v1/settings', 'PUT /v1/settings',
        ],
    ]);
}

route([
    ['GET', '#^/v1$#', 'apiIndex'],
]);
