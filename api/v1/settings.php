<?php
/**
 * System settings - paper Section F ("Administrator: ... system settings").
 *   GET /v1/settings  - read the settings (any logged-in user; the portal shows the notice)
 *   PUT /v1/settings  - change the settings (administrator only)
 *
 * Settings:
 *   token_lifetime_hours  whole number 1-168: how long a login stays valid (applies to new logins)
 *   portal_notice         text up to 255 characters shown at the top of the Student Portal ('' = none)
 *   loan_period_days      whole number 1-90: default due date of a new loan, in days from today
 */

require_once __DIR__ . '/../includes/bootstrap.php';

function readSettings(): void
{
    requireAuth();
    sendJson(['settings' => getSettings()]);
}

function updateSettings(): void
{
    $user = requireAuth();
    requireRole($user, ['administrator']);
    $body = getJsonBody();

    $changes = [];
    if (array_key_exists('token_lifetime_hours', $body)) {
        $hours = validWholeNumber($body['token_lifetime_hours'], 'token_lifetime_hours');
        if ($hours < 1 || $hours > 168) {
            sendError(400, 'Invalid request', '"token_lifetime_hours" must be between 1 and 168 (one week).');
        }
        $changes['token_lifetime_hours'] = (string)$hours;
    }
    if (array_key_exists('portal_notice', $body)) {
        $changes['portal_notice'] = validText($body['portal_notice'] ?? '', 'portal_notice', 255, true);
    }
    if (array_key_exists('loan_period_days', $body)) {
        $days = validWholeNumber($body['loan_period_days'], 'loan_period_days');
        if ($days < 1 || $days > 90) {
            sendError(400, 'Invalid request', '"loan_period_days" must be between 1 and 90.');
        }
        $changes['loan_period_days'] = (string)$days;
    }
    if ($changes === []) {
        sendError(400, 'Invalid request', 'Send at least one setting: "token_lifetime_hours", "portal_notice" or "loan_period_days".');
    }

    $stmt = getConnection()->prepare(
        'INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    );
    foreach ($changes as $key => $value) {
        $stmt->execute([$key, $value]);
    }

    sendJson([
        'message'    => 'Settings saved successfully',
        'settings'   => getSettings(),
        'updated_by' => $user['full_name'],
    ]);
}

route([
    ['GET', '#^/v1/settings$#', 'readSettings'],
    ['PUT', '#^/v1/settings$#', 'updateSettings'],
]);
