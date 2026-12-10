<?php
/**
 * Authentication (who are you?) and authorization (what may you do?).
 *
 * After logging in, a client receives a random access token. It sends the token
 * on every protected request in the header:
 *     Authorization: Bearer <token>
 * Only a SHA-256 hash of the token is stored in the database.
 */

/** The three roles described in the paper (Section F). */
const ROLES = ['student', 'librarian', 'administrator'];

/** Reads the bearer token from the request headers, or returns null. */
function getBearerToken(): ?string
{
    $header = $_SERVER['HTTP_AUTHORIZATION']
        ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
        ?? '';

    if ($header === '' && function_exists('getallheaders')) {
        foreach (getallheaders() as $name => $value) {
            if (strtolower($name) === 'authorization') {
                $header = $value;
                break;
            }
        }
    }

    if (preg_match('/^Bearer\s+([a-f0-9]{64})$/i', trim($header), $m)) {
        return $m[1];
    }
    return null;
}

/**
 * Makes sure the request carries a valid, unexpired token.
 * Returns the logged-in user, or sends HTTP 401 Unauthorized.
 */
function requireAuth(): array
{
    $token = getBearerToken();
    if ($token === null) {
        sendError(401, 'Authentication required', 'Missing or malformed access token. Please log in.');
    }

    $stmt = getConnection()->prepare(
        'SELECT u.user_id, u.full_name, u.email, u.role
           FROM api_tokens t
           JOIN users u ON u.user_id = t.user_id
          WHERE t.token_hash = ? AND t.expires_at > NOW()'
    );
    $stmt->execute([hash('sha256', $token)]);
    $user = $stmt->fetch();

    if (!$user) {
        sendError(401, 'Authentication required', 'The access token is invalid or has expired. Please log in again.');
    }
    $user['user_id'] = (int)$user['user_id'];
    return $user;
}

/**
 * Makes sure the logged-in user has one of the allowed roles.
 * Sends HTTP 403 Forbidden otherwise.
 */
function requireRole(array $user, array $allowedRoles): void
{
    if (!in_array($user['role'], $allowedRoles, true)) {
        sendError(
            403,
            'Insufficient permissions',
            'Your role (' . $user['role'] . ') is not allowed to perform this operation.'
        );
    }
}
