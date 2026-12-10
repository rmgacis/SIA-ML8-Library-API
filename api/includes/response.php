<?php
/**
 * Helpers for JSON responses and for validating request data.
 */

/** Sends a successful JSON response and stops the script. */
function sendJson($data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Sends an error response in the format:
 * { "error": { "code": 404, "message": "...", "details": "..." } }
 */
function sendError(int $status, string $message, string $details = ''): void
{
    sendJson([
        'error' => [
            'code'    => $status,
            'message' => $message,
            'details' => $details,
        ],
    ], $status);
}

/** Reads and decodes the JSON request body. Sends 400 if the body is not valid JSON. */
function getJsonBody(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === '' || $raw === false) {
        return [];
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        sendError(400, 'Invalid request', 'The request body must be valid JSON.');
    }
    return $data;
}

/** Sends 400 if a required field is missing from the body. */
function requireField(array $body, string $field): void
{
    if (!array_key_exists($field, $body)) {
        sendError(400, 'Invalid request', "The field \"$field\" is required.");
    }
}

/**
 * Validates a text field: must be a string, not empty after trimming, and at most $max characters.
 * Returns the trimmed text or sends 400.
 */
function validText($value, string $field, int $max, bool $allowEmpty = false): string
{
    if (!is_string($value)) {
        sendError(400, 'Invalid request', "\"$field\" must be text.");
    }
    $value = trim($value);
    if ($value === '' && !$allowEmpty) {
        sendError(400, 'Invalid request', "\"$field\" cannot be empty.");
    }
    if (mb_strlen($value) > $max) {
        sendError(400, 'Invalid request', "\"$field\" must be at most $max characters.");
    }
    return $value;
}

/**
 * Validates a whole number (e.g. 2 or "2", negatives included so they can be reported clearly).
 * Returns the integer or sends 400 with the given error message.
 */
function validWholeNumber($value, string $field, string $errorMessage = 'Invalid request'): int
{
    if (!(is_int($value) || (is_string($value) && preg_match('/^-?\d{1,9}$/', $value)))) {
        sendError(400, $errorMessage, "\"$field\" must be a whole number.");
    }
    return (int)$value;
}
