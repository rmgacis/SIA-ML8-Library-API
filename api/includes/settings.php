<?php
/**
 * System settings managed by the administrator (stored in the "settings" table).
 *   token_lifetime_hours - how long a login stays valid (1-168 hours)
 *   portal_notice        - an announcement shown at the top of the Student Portal ('' = none)
 *   loan_period_days     - default number of days a borrowed book may be kept (1-90 days)
 */

/** Default values, used for any setting that is not stored in the database yet. */
function settingDefaults(): array
{
    return [
        'token_lifetime_hours' => (string)TOKEN_LIFETIME_HOURS,
        'portal_notice'        => '',
        'loan_period_days'     => '7',
    ];
}

/** Returns every setting with its correct type: ['token_lifetime_hours' => 8, 'portal_notice' => '...', 'loan_period_days' => 7]. */
function getSettings(): array
{
    $values = settingDefaults();
    try {
        foreach (getConnection()->query('SELECT setting_key, setting_value FROM settings') as $row) {
            if (array_key_exists($row['setting_key'], $values)) {
                $values[$row['setting_key']] = $row['setting_value'];
            }
        }
    } catch (PDOException $e) {
        // 42S02 = the settings table does not exist (database imported from an older library.sql):
        // keep working with the defaults. Any other database error is a real failure.
        if ($e->getCode() !== '42S02') {
            throw $e;
        }
    }
    return [
        'token_lifetime_hours' => (int)$values['token_lifetime_hours'],
        'portal_notice'        => (string)$values['portal_notice'],
        'loan_period_days'     => (int)$values['loan_period_days'],
    ];
}
