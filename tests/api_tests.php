<?php

$BASE = rtrim($argv[1] ?? 'http://localhost/library/api/v1', '/');

function call(string $method, string $path, ?array $body = null, ?string $token = null): array
{
    global $BASE;
    $ch = curl_init($BASE . $path);
    $headers = ['Accept: application/json'];
    if ($body !== null) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    if ($token !== null) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
    ]);
    $raw = curl_exec($ch);
    if ($raw === false) {
        fwrite(STDERR, "Cannot reach the API at $BASE: " . curl_error($ch) . "\n");
        exit(2);
    }
    $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return [$status, json_decode($raw, true)];
}

$results = [];
function record(string $id, string $scenario, string $expected, string $actual, bool $pass): void
{
    global $results;
    $results[] = compact('id', 'scenario', 'expected', 'actual', 'pass');
    printf("%-7s %-4s %s\n        -> %s\n", $id, $pass ? 'PASS' : 'FAIL', $scenario, $actual);
}

echo "Library REST API integration tests\nBase URL: $BASE\n\n";

[$s, $r] = call('POST', '/login', ['email' => 'student@library.local', 'password' => 'student123']);
$studentToken = $r['token'] ?? null;
record('TC-001', 'Log in using valid credentials',
    'User successfully accesses the portal.',
    "HTTP $s; token issued; role = " . ($r['user']['role'] ?? 'n/a') . "; user = " . ($r['user']['full_name'] ?? 'n/a'),
    $s === 200 && $studentToken !== null && ($r['user']['role'] ?? '') === 'student');

if (!$studentToken) {
    fwrite(STDERR, "Cannot continue without a student token.\n");
    exit(1);
}

[$s, $r] = call('POST', '/login', ['email' => 'student@library.local', 'password' => 'wrongpassword']);
record('TC-002', 'Log in using invalid credentials',
    'System displays an authentication error.',
    "HTTP $s; \"" . ($r['error']['message'] ?? '') . '"; no token issued',
    $s === 401 && !isset($r['token']));

[$s, $r] = call('GET', '/books', null, $studentToken);
record('TC-003', 'Retrieve the library catalog',
    'API returns book records with HTTP 200.',
    "HTTP $s; " . ($r['count'] ?? 0) . ' book records returned',
    $s === 200 && ($r['count'] ?? 0) > 0 && count($r['books']) === $r['count']);

[$s, $r] = call('GET', '/books?search=' . urlencode('Programming'), null, $studentToken);
$titles = array_column($r['books'] ?? [], 'title');
record('TC-004', 'Search for an existing book',
    'Matching book information is displayed.',
    "HTTP $s; search \"Programming\" returned " . count($titles) . ' match(es): ' . implode('; ', $titles),
    $s === 200 && in_array('Introduction to Programming', $titles, true));

[$s, $r] = call('GET', '/books?search=' . urlencode('Silberschatz'), null, $studentToken);
record('TC-004b', 'Search for an existing book by author',
    'Books by the author are displayed.',
    "HTTP $s; search \"Silberschatz\" returned " . ($r['count'] ?? 0) . ' match(es)',
    $s === 200 && ($r['count'] ?? 0) === 2);

[$s, $r] = call('GET', '/books?search=' . urlencode('Harry Potter'), null, $studentToken);
record('TC-005', 'Search for a nonexistent book',
    'System displays no matching results.',
    "HTTP $s; search \"Harry Potter\" returned " . ($r['count'] ?? 'n/a') . ' results (portal shows "No matching results found")',
    $s === 200 && ($r['count'] ?? -1) === 0);

[$s, $r] = call('GET', '/books/101/availability', null, $studentToken);
record('TC-006', 'Check an available book',
    'System displays the correct number of available copies.',
    "HTTP $s; book 101: {$r['available_copies']} of {$r['total_copies']} available, status \"{$r['status']}\"",
    $s === 200 && $r['available_copies'] === 3 && $r['status'] === 'Available');

[$s, $r] = call('GET', '/books/103/availability', null, $studentToken);
record('TC-007', 'Check an unavailable book',
    'System displays an unavailable status.',
    "HTTP $s; book 103: {$r['available_copies']} of {$r['total_copies']} available, status \"{$r['status']}\"",
    $s === 200 && $r['available_copies'] === 0 && $r['status'] === 'Unavailable');

[, $r] = call('POST', '/login', ['email' => 'librarian@library.local', 'password' => 'librarian123']);
$librarianToken = $r['token'] ?? null;
[$s, $r] = call('PUT', '/books/101/availability', ['available_copies' => 2], $librarianToken);
record('TC-008', 'Update availability as a librarian',
    'Updated record is saved to the database.',
    "HTTP $s; \"" . ($r['message'] ?? $r['error']['message'] ?? '') . "\"; book 101 available_copies = " . ($r['available_copies'] ?? 'n/a'),
    $s === 200 && ($r['available_copies'] ?? null) === 2);

[$s, $r] = call('GET', '/books/101', null, $studentToken);
record('TC-009', 'Retrieve an updated book record from the student portal',
    'Student portal displays the updated availability.',
    "HTTP $s; student now sees book 101 with {$r['available_copies']} available copies (was 3)",
    $s === 200 && $r['available_copies'] === 2);

[$s, $r] = call('PUT', '/books/101/availability', ['available_copies' => 0], $studentToken);
[, $check] = call('GET', '/books/101', null, $studentToken);
record('TC-010', 'Attempt to update inventory using a student account',
    'API rejects the request with HTTP 403.',
    "HTTP $s; \"" . ($r['error']['message'] ?? '') . "\"; record unchanged (available_copies = {$check['available_copies']})",
    $s === 403 && $check['available_copies'] === 2);

[$s, $r] = call('GET', '/books/999', null, $studentToken);
record('TC-011', 'Retrieve an invalid book ID',
    'API returns HTTP 404 Not Found.',
    "HTTP $s; \"" . ($r['error']['message'] ?? '') . '"',
    $s === 404 && ($r['error']['code'] ?? 0) === 404);

[$s, $r] = call('PUT', '/books/101/availability', ['available_copies' => -1], $librarianToken);
[, $check] = call('GET', '/books/101', null, $studentToken);
record('TC-012', 'Enter a negative number of available copies',
    'System rejects the invalid inventory value.',
    "HTTP $s; \"" . ($r['error']['details'] ?? '') . "\"; record unchanged (available_copies = {$check['available_copies']})",
    $s === 400 && $check['available_copies'] === 2);

[$s, $r] = call('GET', '/books');
record('TC-014', 'Access the book catalog without logging in',
    'API rejects the request with HTTP 401.',
    "HTTP $s; \"" . ($r['error']['message'] ?? '') . '"',
    $s === 401);

[$s, $r] = call('PUT', '/books/101/availability', ['available_copies' => 99], $librarianToken);
record('TC-015', 'Enter more available copies than total copies',
    'System rejects the invalid inventory value with HTTP 400.',
    "HTTP $s; \"" . ($r['error']['details'] ?? '') . '"',
    $s === 400);

[$s, $r] = call('PUT', '/books/101/availability', ['available_copies' => 'abc'], $librarianToken);
record('TC-016', 'Enter a non-numeric number of available copies',
    'System rejects the invalid inventory value with HTTP 400.',
    "HTTP $s; \"" . ($r['error']['details'] ?? '') . '"',
    $s === 400);

[$s] = call('GET', '/books', null, str_repeat('0', 64));
record('TC-017', 'Use an invalid or expired access token',
    'API rejects the request with HTTP 401.',
    "HTTP $s",
    $s === 401);

[, $r] = call('POST', '/login', ['email' => 'admin@library.local', 'password' => 'admin123']);
$adminToken = $r['token'] ?? null;
[$s1, $r1] = call('GET', '/users', null, $adminToken);
[$s2]      = call('GET', '/users', null, $librarianToken);
record('TC-018', 'Role-based access to user management (administrator only)',
    'Administrator gets HTTP 200; librarian gets HTTP 403.',
    "Administrator: HTTP $s1 (" . ($r1['count'] ?? 0) . " users); librarian: HTTP $s2",
    $s1 === 200 && $s2 === 403);

// ------------------------------------------------------------------ Adding and editing books (FR-06)
$newBook = ['title' => 'Test Book ' . date('His'), 'author' => 'Test Author', 'category' => 'Testing', 'total_copies' => 4];
[$s, $r] = call('POST', '/books', $newBook, $librarianToken);
$newBookId = $r['book']['book_id'] ?? null;
[$s2, $seen] = $newBookId ? call('GET', "/books/$newBookId", null, $studentToken) : [0, []];
record('TC-020', 'Add a new book as a librarian',
    'Book is saved (HTTP 201) and the student portal can retrieve it.',
    "HTTP $s; \"" . ($r['message'] ?? $r['error']['details'] ?? '') . "\"; book #$newBookId has "
        . ($r['book']['available_copies'] ?? 'n/a') . ' of ' . ($r['book']['total_copies'] ?? 'n/a') . " copies; student GET: HTTP $s2",
    $s === 201 && $newBookId && ($r['book']['available_copies'] ?? null) === 4 && $s2 === 200 && ($seen['title'] ?? '') === $newBook['title']);

[$s, $r] = $newBookId
    ? call('PUT', "/books/$newBookId", ['title' => $newBook['title'] . ' (2nd ed.)', 'total_copies' => 6, 'available_copies' => 5], $librarianToken)
    : [0, []];
record('TC-021', 'Edit a book\'s information as a librarian',
    'Updated title and copies are saved to the database.',
    "HTTP $s; \"" . ($r['message'] ?? '') . "\"; now \"" . ($r['book']['title'] ?? '') . '", '
        . ($r['book']['available_copies'] ?? 'n/a') . ' of ' . ($r['book']['total_copies'] ?? 'n/a') . ' copies',
    $s === 200 && str_ends_with($r['book']['title'] ?? '', '(2nd ed.)') && ($r['book']['total_copies'] ?? 0) === 6);

[$s1] = call('POST', '/books', $newBook, $studentToken);
[$s2] = call('PUT', '/books/101', ['title' => 'Hacked'], $studentToken);
record('TC-022', 'Attempt to add or edit a book using a student account',
    'API rejects both requests with HTTP 403.',
    "Add: HTTP $s1; edit: HTTP $s2",
    $s1 === 403 && $s2 === 403);

[$s1, $r1] = call('POST', '/books', ['author' => 'A', 'category' => 'C', 'total_copies' => 2], $librarianToken);
[$s2, $r2] = call('POST', '/books', $newBook + ['available_copies' => 9], $librarianToken);
[$s3, $r3] = call('PUT', '/books/101', ['total_copies' => 1], $librarianToken);   // 3 copies are available
record('TC-023', 'Enter invalid book information',
    'System rejects the book with HTTP 400 and explains why.',
    "Missing title: HTTP $s1 \"" . ($r1['error']['details'] ?? '') . "\"; available > total: HTTP $s2; total below available: HTTP $s3 \""
        . ($r3['error']['details'] ?? '') . '"',
    $s1 === 400 && $s2 === 400 && $s3 === 400);

// ------------------------------------------------------------------ User accounts (administrator, Section F)
$testEmail = 'test.user.' . date('His') . '@library.local';
[$s, $r] = call('POST', '/users', ['full_name' => 'Test User', 'email' => $testEmail, 'password' => 'testpass123', 'role' => 'student'], $adminToken);
$testUserId = $r['user']['user_id'] ?? null;
[$s2, $login] = call('POST', '/login', ['email' => $testEmail, 'password' => 'testpass123']);
record('TC-024', 'Create a user account as an administrator',
    'Account is created (HTTP 201) and the new user can log in.',
    "HTTP $s; \"" . ($r['message'] ?? $r['error']['details'] ?? '') . "\"; new user login: HTTP $s2 as " . ($login['user']['role'] ?? 'n/a'),
    $s === 201 && $testUserId && $s2 === 200);
$testToken = $login['token'] ?? null;

[$s, $r] = $testUserId ? call('PUT', "/users/$testUserId", ['role' => 'librarian'], $adminToken) : [0, []];
[$s2] = call('PUT', '/books/101/availability', ['available_copies' => 3], $testToken);
record('TC-025', 'Change a user\'s role (permissions) as an administrator',
    'The new role takes effect immediately.',
    "HTTP $s; role is now \"" . ($r['user']['role'] ?? 'n/a') . "\"; the user's inventory update now returns HTTP $s2",
    $s === 200 && ($r['user']['role'] ?? '') === 'librarian' && $s2 === 200);

[$s, $r] = $testUserId ? call('PUT', "/users/$testUserId", ['password' => 'newpass456'], $adminToken) : [0, []];
[$sOld] = call('POST', '/login', ['email' => $testEmail, 'password' => 'testpass123']);
[$sNew] = call('POST', '/login', ['email' => $testEmail, 'password' => 'newpass456']);
[$sTok] = call('GET', '/me', null, $testToken);
record('TC-026', 'Reset a user\'s password as an administrator',
    'Only the new password works and the user\'s old sessions end.',
    "HTTP $s; old password: HTTP $sOld; new password: HTTP $sNew; old session: HTTP $sTok",
    $s === 200 && $sOld === 401 && $sNew === 200 && $sTok === 401);

[$s, $r] = call('POST', '/users', ['full_name' => 'Copy', 'email' => 'student@library.local', 'password' => 'whatever123', 'role' => 'student'], $adminToken);
record('TC-027', 'Create an account with an email that is already registered',
    'API rejects the request with HTTP 409 Conflict.',
    "HTTP $s; \"" . ($r['error']['message'] ?? '') . '"',
    $s === 409);

[$s1] = call('POST', '/users', ['full_name' => 'X', 'email' => 'x@library.local', 'password' => 'whatever123', 'role' => 'administrator'], $librarianToken);
[$s2] = call('DELETE', '/users/1', null, $studentToken);
record('TC-028', 'Attempt to manage user accounts without the administrator role',
    'API rejects the requests with HTTP 403.',
    "Librarian creating an administrator: HTTP $s1; student deleting an account: HTTP $s2",
    $s1 === 403 && $s2 === 403);

[, $meAdmin] = call('GET', '/me', null, $adminToken);
[$s1, $r1] = call('DELETE', '/users/' . ($meAdmin['user_id'] ?? 0), null, $adminToken);
[$s2, $r2] = call('PUT', '/users/' . ($meAdmin['user_id'] ?? 0), ['role' => 'student'], $adminToken);
record('TC-029', 'Administrator tries to delete or demote their own account',
    'API refuses with HTTP 400 so the system keeps an administrator.',
    "Delete self: HTTP $s1 \"" . ($r1['error']['details'] ?? '') . "\"; demote self: HTTP $s2",
    $s1 === 400 && $s2 === 400);

[$s, $r] = $testUserId ? call('DELETE', "/users/$testUserId", null, $adminToken) : [0, []];
[$s2] = call('POST', '/login', ['email' => $testEmail, 'password' => 'newpass456']);
[$s3] = $testUserId ? call('GET', "/users/$testUserId", null, $adminToken) : [0];
record('TC-030', 'Delete a user account as an administrator',
    'Account is removed and can no longer log in.',
    "HTTP $s; \"" . ($r['message'] ?? '') . "\"; login afterwards: HTTP $s2; GET account: HTTP $s3",
    $s === 200 && $s2 === 401 && $s3 === 404);

// ------------------------------------------------------------------ System settings (administrator, Section F)
[, $before] = call('GET', '/settings', null, $adminToken);
$notice = 'Test notice ' . date('His');
[$s, $r] = call('PUT', '/settings', ['token_lifetime_hours' => 4, 'portal_notice' => $notice, 'loan_period_days' => 14], $adminToken);
[, $studentView] = call('GET', '/settings', null, $studentToken);
[$sLib] = call('PUT', '/settings', ['portal_notice' => 'Not allowed'], $librarianToken);
[$sBad] = call('PUT', '/settings', ['token_lifetime_hours' => 0], $adminToken);
record('TC-031', 'Change the system settings as an administrator',
    'Settings are saved and the portal sees them; non-administrators get HTTP 403; invalid values get HTTP 400.',
    "HTTP $s; student sees notice: \"" . ($studentView['settings']['portal_notice'] ?? '') . "\"; loan period: " . ($r['settings']['loan_period_days'] ?? 'n/a')
        . " days; librarian: HTTP $sLib; 0 hours: HTTP $sBad",
    $s === 200 && ($studentView['settings']['portal_notice'] ?? '') === $notice && ($r['settings']['loan_period_days'] ?? 0) === 14
        && $sLib === 403 && $sBad === 400);

// ------------------------------------------------------------------ Borrowing records (transactions)
require_once __DIR__ . '/../api/config/database.php';   // used below to simulate an overdue loan and to clean up
/** Runs SQL directly (not part of the API). Returns false if PHP has no MySQL driver. */
function db(string $sql, array $params = []): bool
{
    try {
        getConnection()->prepare($sql)->execute($params);
        return true;
    } catch (PDOException $e) {
        echo "Note: direct database access failed (" . $e->getMessage() . "). Run the tests with C:\\xampp\\php\\php.exe, which has the MySQL driver.\n";
        return false;
    }
}

[, $studentMe] = call('GET', '/me', null, $studentToken);
$studentId = $studentMe['user_id'] ?? 0;
[, $bookBefore] = call('GET', '/books/106/availability', null, $librarianToken);
$due = date('Y-m-d', strtotime('+7 days'));
[$s, $r] = call('POST', '/transactions', ['book_id' => 106, 'borrower_email' => 'student@library.local', 'due_date' => $due], $librarianToken);
$loanId = $r['transaction']['transaction_id'] ?? null;
[, $bookAfter] = call('GET', '/books/106/availability', null, $studentToken);
record('TC-032', 'Record a loan (a student borrows a book) as a librarian',
    'Loan is saved (HTTP 201) and the book has one fewer available copy.',
    "HTTP $s; \"" . ($r['message'] ?? $r['error']['details'] ?? '') . "\"; #" . ($loanId ?? 'n/a') . ' status ' . ($r['transaction']['status'] ?? 'n/a')
        . ", due " . ($r['transaction']['due_date'] ?? 'n/a') . "; available copies " . ($bookBefore['available_copies'] ?? '?') . ' -> ' . ($bookAfter['available_copies'] ?? '?'),
    $s === 201 && $loanId && ($r['transaction']['status'] ?? '') === 'Borrowed' && ($r['transaction']['due_date'] ?? '') === $due
        && ($bookAfter['available_copies'] ?? -1) === ($bookBefore['available_copies'] ?? 0) - 1);

[$s, $r] = call('GET', '/transactions?status=active', null, $studentToken);
$ids    = array_column($r['transactions'] ?? [], 'transaction_id');
$owners = array_unique(array_column($r['transactions'] ?? [], 'user_id'));
[$sOther] = $loanId ? call('GET', "/transactions/$loanId", null, $adminToken) : [0];
record('TC-033', 'Student views their own borrowing records',
    'The new loan is listed, and only the student\'s own records are returned.',
    "HTTP $s; " . count($ids) . ' book(s) on loan; borrower IDs in the list: ' . implode(', ', $owners) . "; staff GET of the record: HTTP $sOther",
    $s === 200 && in_array($loanId, $ids, true) && $owners === [$studentId] && $sOther === 200);

[$s1, $r1] = call('POST', '/transactions', ['book_id' => 103, 'borrower_email' => 'student@library.local'], $librarianToken);  // 0 copies
[$s2, $r2] = call('POST', '/transactions', ['book_id' => 106, 'borrower_email' => 'student@library.local'], $librarianToken);  // already has it
[$s3]      = call('POST', '/transactions', ['book_id' => 106, 'borrower_email' => 'librarian@library.local'], $librarianToken);
[$s4]      = call('POST', '/transactions', ['book_id' => 106, 'borrower_email' => 'nobody@library.local'], $librarianToken);
[$s5]      = call('POST', '/transactions', ['book_id' => 106, 'borrower_email' => 'student@library.local', 'due_date' => '2020-01-01'], $librarianToken);
record('TC-034', 'Record an invalid loan',
    'Rejected: no copies (409), already borrowed (409), not a student (400), unknown borrower (404), past due date (400).',
    "Unavailable book: HTTP $s1 \"" . ($r1['error']['details'] ?? '') . "\"; same book twice: HTTP $s2; librarian as borrower: HTTP $s3; unknown email: HTTP $s4; past due date: HTTP $s5",
    $s1 === 409 && $s2 === 409 && $s3 === 400 && $s4 === 404 && $s5 === 400);

[$s1] = call('POST', '/transactions', ['book_id' => 106, 'borrower_email' => 'student@library.local'], $studentToken);
[$s2] = $loanId ? call('PUT', "/transactions/$loanId/return", null, $studentToken) : [0];
record('TC-035', 'Attempt to record a loan or a return using a student account',
    'API rejects both requests with HTTP 403.',
    "Loan: HTTP $s1; return: HTTP $s2",
    $s1 === 403 && $s2 === 403);

[$s, $r] = call('DELETE', "/users/$studentId", null, $adminToken);
record('TC-036', 'Delete a student account that still has borrowed books',
    'API refuses with HTTP 409 until the books are returned.',
    "HTTP $s; \"" . ($r['error']['details'] ?? $r['message'] ?? '') . '"',
    $s === 409);

$overdueSet = $loanId && db('UPDATE transactions SET due_date = CURDATE() - INTERVAL 2 DAY WHERE transaction_id = ?', [$loanId]);
[$s, $r] = $loanId ? call('GET', "/transactions/$loanId", null, $studentToken) : [0, []];
[, $list] = call('GET', '/transactions?status=overdue', null, $librarianToken);
record('TC-037', 'A loan passes its due date',
    'The record shows as Overdue with the number of days late.',
    ($overdueSet ? 'Due date moved 2 days into the past; ' : 'Could not move the due date; ') . "HTTP $s; status " . ($r['status'] ?? 'n/a')
        . ', ' . ($r['days_overdue'] ?? 'n/a') . ' day(s) overdue; in the Overdue list: ' . (in_array($loanId, array_column($list['transactions'] ?? [], 'transaction_id'), true) ? 'yes' : 'no'),
    $overdueSet && $s === 200 && ($r['status'] ?? '') === 'Overdue' && ($r['days_overdue'] ?? 0) === 2);

[$s, $r] = $loanId ? call('PUT', "/transactions/$loanId/return", null, $librarianToken) : [0, []];
[, $bookReturned] = call('GET', '/books/106/availability', null, $studentToken);
[$s2, $r2] = $loanId ? call('PUT', "/transactions/$loanId/return", null, $librarianToken) : [0, []];
record('TC-038', 'Record the return of a borrowed book as a librarian',
    'Record becomes Returned, the copy goes back on the shelf, and a second return is refused (409).',
    "HTTP $s; \"" . ($r['message'] ?? '') . "\"; status " . ($r['transaction']['status'] ?? 'n/a') . '; available copies back to '
        . ($bookReturned['available_copies'] ?? '?') . "; returning again: HTTP $s2",
    $s === 200 && ($r['transaction']['status'] ?? '') === 'Returned'
        && ($bookReturned['available_copies'] ?? -1) === ($bookBefore['available_copies'] ?? 0) && $s2 === 409);

// ------------------------------------------------------------------ Restore sample data
call('PUT', '/books/101/availability', ['available_copies' => 3], $librarianToken);
call('PUT', '/settings', [
    'token_lifetime_hours' => $before['settings']['token_lifetime_hours'] ?? 8,
    'portal_notice'        => $before['settings']['portal_notice'] ?? '',
    'loan_period_days'     => $before['settings']['loan_period_days'] ?? 7,
], $adminToken);
if ($loanId) {
    db('DELETE FROM transactions WHERE transaction_id = ?', [$loanId]);
}

if ($newBookId) {
    try {
        getConnection()->prepare('DELETE FROM books WHERE book_id = ?')->execute([$newBookId]);
    } catch (PDOException $e) {
        echo "Note: could not remove test book #$newBookId (" . $e->getMessage() . "). Run the tests with C:\\xampp\\php\\php.exe, which has the MySQL driver.\n";
    }
}
foreach ([$studentToken, $librarianToken, $adminToken] as $t) {
    call('POST', '/logout', null, $t);
}

$passed = count(array_filter($results, fn($r) => $r['pass']));
$total  = count($results);
echo "\n$passed / $total test cases passed.\n";

$md  = "# API Integration Test Results\n\n";
$md .= "- Run at: " . date('Y-m-d H:i:s') . "\n- Base URL: `$BASE`\n- Result: **$passed / $total passed**\n\n";
$md .= "| Test Case ID | Test Scenario | Expected Result | Actual Result | Status |\n|---|---|---|---|---|\n";
foreach ($results as $r) {
    $md .= "| {$r['id']} | {$r['scenario']} | {$r['expected']} | " . str_replace('|', '\\|', $r['actual'])
         . ' | ' . ($r['pass'] ? 'Passed' : 'Failed') . " |\n";
}
@mkdir(__DIR__ . '/results', 0777, true);
file_put_contents(__DIR__ . '/results/api-test-results.md', $md);
echo "Report saved to tests/results/api-test-results.md\n";

exit($passed === $total ? 0 : 1);
