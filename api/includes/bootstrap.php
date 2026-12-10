<?php
/**
 * Loaded first by every endpoint file (api/v1/*.php and api/index.php).
 * Loads the configuration and shared helpers, then sends the JSON and CORS headers.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/response.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/router.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {   // CORS pre-flight request
    http_response_code(204);
    exit;
}
