<?php
/**
 * Authentication endpoints.
 *   POST /v1/login   - checks credentials and issues an access token
 *   POST /v1/logout  - revokes the current access token
 *   GET  /v1/me      - the currently logged-in user
 */

require_once __DIR__ . '/../includes/bootstrap.php';

function login(): void
{
    $body = getJsonBody();
    // Non-string values (arrays, numbers, null) are treated as missing.
    $email    = is_string($body['email'] ?? null) ? trim($body['email']) : '';
    $password = is_string($body['password'] ?? null) ? $body['password'] : '';

    if ($email === '' || $password === '') {
        sendError(400, 'Invalid request', 'Email and password are required.');
    }

    $db   = getConnection();
    $stmt = $db->prepare('SELECT user_id, full_name, email, password, role FROM users WHERE email = ?');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    // Same message for "no such email" and "wrong password" so attackers cannot tell which one failed.
    if (!$user || !password_verify($password, $user['password'])) {
        sendError(401, 'Invalid credentials', 'The email or password is incorrect.');
    }

    $token     = bin2hex(random_bytes(32));   // 64 hex characters
    $tokenHash = hash('sha256', $token);
    $hours     = getSettings()['token_lifetime_hours'];   // set by the administrator

    // Expiry is calculated by MySQL so it uses the same clock that requireAuth() checks against.
    $db->prepare('INSERT INTO api_tokens (user_id, token_hash, expires_at)
                  VALUES (?, ?, DATE_ADD(NOW(), INTERVAL ' . (int)$hours . ' HOUR))')
       ->execute([$user['user_id'], $tokenHash]);

    $stmt = $db->prepare('SELECT expires_at FROM api_tokens WHERE token_hash = ?');
    $stmt->execute([$tokenHash]);
    $expiresAt = $stmt->fetchColumn();

    // Clean up expired tokens.
    $db->exec('DELETE FROM api_tokens WHERE expires_at <= NOW()');

    sendJson([
        'message'    => 'Login successful',
        'token'      => $token,
        'expires_at' => $expiresAt,
        'user'       => [
            'user_id'   => (int)$user['user_id'],
            'full_name' => $user['full_name'],
            'email'     => $user['email'],
            'role'      => $user['role'],
        ],
    ]);
}

function logout(): void
{
    requireAuth();
    getConnection()->prepare('DELETE FROM api_tokens WHERE token_hash = ?')
                   ->execute([hash('sha256', getBearerToken())]);
    sendJson(['message' => 'Logged out successfully']);
}

function currentUser(): void
{
    sendJson(requireAuth());
}

route([
    ['POST', '#^/v1/login$#',  'login'],
    ['POST', '#^/v1/logout$#', 'logout'],
    ['GET',  '#^/v1/me$#',     'currentUser'],
]);
