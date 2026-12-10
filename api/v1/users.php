<?php
/**
 * User account management (administrator only) - paper Section F:
 * "Administrator: manage user accounts, permissions, and system settings".
 *   GET    /v1/users        - list registered accounts
 *   POST   /v1/users        - create an account
 *   GET    /v1/users/{id}   - one account
 *   PUT    /v1/users/{id}   - edit name, email, role (permissions) or reset the password
 *   DELETE /v1/users/{id}   - delete an account
 * Passwords are never returned. Administrators cannot delete their own account or remove their own
 * administrator role, so the system always keeps at least one administrator. An account that still has
 * borrowed books cannot be deleted until the returns are recorded (409 Conflict).
 */

require_once __DIR__ . '/../includes/bootstrap.php';

/** Returns the logged-in administrator, or sends 401/403. */
function requireAdmin(): array
{
    $user = requireAuth();
    requireRole($user, ['administrator']);
    return $user;
}

function formatUser(array $row): array
{
    return [
        'user_id'   => (int)$row['user_id'],
        'full_name' => $row['full_name'],
        'email'     => $row['email'],
        'role'      => $row['role'],
    ];
}

function findUserOr404(int $id): array
{
    $stmt = getConnection()->prepare('SELECT user_id, full_name, email, role FROM users WHERE user_id = ?');
    $stmt->execute([$id]);
    $user = $stmt->fetch();
    if (!$user) {
        sendError(404, 'User not found', 'The requested user does not exist.');
    }
    return $user;
}

function validEmail($value): string
{
    $email = validText($value, 'email', 100);
    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        sendError(400, 'Invalid request', '"email" must be a valid email address.');
    }
    return $email;
}

function validRole($value): string
{
    if (!is_string($value) || !in_array($value, ROLES, true)) {
        sendError(400, 'Invalid request', '"role" must be one of: ' . implode(', ', ROLES) . '.');
    }
    return $value;
}

function validPassword($value): string
{
    if (!is_string($value) || strlen($value) < 8) {
        sendError(400, 'Invalid request', 'The password must be at least 8 characters long.');
    }
    if (strlen($value) > 72) {   // bcrypt only uses the first 72 bytes
        sendError(400, 'Invalid request', 'The password must be at most 72 characters long.');
    }
    return $value;
}

/** Sends 409 Conflict if another account already uses this email. */
function ensureEmailIsFree(string $email, int $exceptUserId = 0): void
{
    $stmt = getConnection()->prepare('SELECT user_id FROM users WHERE email = ? AND user_id <> ?');
    $stmt->execute([$email, $exceptUserId]);
    if ($stmt->fetch()) {
        sendError(409, 'Email already in use', 'Another account is already registered with this email address.');
    }
}

function listUsers(): void
{
    requireAdmin();
    $rows = getConnection()
        ->query('SELECT user_id, full_name, email, role FROM users ORDER BY user_id')
        ->fetchAll();
    sendJson(['count' => count($rows), 'users' => array_map('formatUser', $rows)]);
}

function getUser(int $id): void
{
    requireAdmin();
    sendJson(formatUser(findUserOr404($id)));
}

function createUser(): void
{
    requireAdmin();
    $body = getJsonBody();
    foreach (['full_name', 'email', 'password', 'role'] as $field) {
        requireField($body, $field);
    }
    $fullName = validText($body['full_name'], 'full_name', 100);
    $email    = validEmail($body['email']);
    $password = validPassword($body['password']);
    $role     = validRole($body['role']);
    ensureEmailIsFree($email);

    $db = getConnection();
    $db->prepare('INSERT INTO users (full_name, email, password, role) VALUES (?, ?, ?, ?)')
       ->execute([$fullName, $email, password_hash($password, PASSWORD_DEFAULT), $role]);

    sendJson([
        'message' => 'User account created successfully',
        'user'    => formatUser(findUserOr404((int)$db->lastInsertId())),
    ], 201);
}

function updateUser(int $id): void
{
    $admin   = requireAdmin();
    $body    = getJsonBody();
    $current = findUserOr404($id);
    $isSelf  = $id === $admin['user_id'];

    $fullName = array_key_exists('full_name', $body) ? validText($body['full_name'], 'full_name', 100) : $current['full_name'];
    $email    = array_key_exists('email', $body) ? validEmail($body['email']) : $current['email'];
    $role     = array_key_exists('role', $body) ? validRole($body['role']) : $current['role'];
    $password = array_key_exists('password', $body) && $body['password'] !== '' && $body['password'] !== null
        ? validPassword($body['password'])
        : null;

    if ($isSelf && $role !== 'administrator') {
        sendError(400, 'Invalid request', 'You cannot remove your own administrator role.');
    }
    ensureEmailIsFree($email, $id);

    $db = getConnection();
    $db->prepare('UPDATE users SET full_name = ?, email = ?, role = ? WHERE user_id = ?')
       ->execute([$fullName, $email, $role, $id]);

    if ($password !== null) {
        $db->prepare('UPDATE users SET password = ? WHERE user_id = ?')
           ->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
        // A reset password signs the user out everywhere (except the administrator's own current session).
        $db->prepare('DELETE FROM api_tokens WHERE user_id = ? AND token_hash <> ?')
           ->execute([$id, hash('sha256', (string)getBearerToken())]);
    }

    sendJson([
        'message'          => 'User account updated successfully',
        'user'             => formatUser(findUserOr404($id)),
        'password_changed' => $password !== null,
    ]);
}

function deleteUser(int $id): void
{
    $admin = requireAdmin();
    if ($id === $admin['user_id']) {
        sendError(400, 'Invalid request', 'You cannot delete your own account.');
    }
    $user = findUserOr404($id);

    $stmt = getConnection()->prepare('SELECT COUNT(*) FROM transactions WHERE user_id = ? AND returned_at IS NULL');
    $stmt->execute([$id]);
    $onLoan = (int)$stmt->fetchColumn();
    if ($onLoan > 0) {
        sendError(409, 'User has borrowed books',
            "{$user['full_name']} has $onLoan book" . ($onLoan === 1 ? '' : 's') . ' that ' . ($onLoan === 1 ? 'has' : 'have')
            . ' not been returned. Record the return' . ($onLoan === 1 ? '' : 's') . ' before deleting the account.');
    }

    // The user's access tokens and past borrowing records are removed too (ON DELETE CASCADE).
    getConnection()->prepare('DELETE FROM users WHERE user_id = ?')->execute([$id]);
    sendJson([
        'message' => 'User account deleted successfully',
        'user'    => formatUser($user),
    ]);
}

route(
    [
        ['GET',    '#^/v1/users$#',        'listUsers'],
        ['POST',   '#^/v1/users$#',        'createUser'],
        ['GET',    '#^/v1/users/(\d+)$#',  'getUser'],
        ['PUT',    '#^/v1/users/(\d+)$#',  'updateUser'],
        ['DELETE', '#^/v1/users/(\d+)$#',  'deleteUser'],
    ],
    ['#^/v1/users/[^/]+$#', 'User not found', 'The requested user does not exist.']
);
