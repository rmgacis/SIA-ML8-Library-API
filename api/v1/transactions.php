<?php
/**
 * Borrowing records (transactions) - paper Section I: the library "manages ... borrowing records",
 * and Fig. 4 shows a Transactions screen in the Library Management System.
 *   GET /v1/transactions                  - borrowing records. Staff see every record; a student sees only their own.
 *         ?status=active|borrowed|overdue|returned   (default: all)
 *         ?search=keyword                   book title or author, borrower name or email (staff)
 *   POST /v1/transactions                 - record a loan: a student borrows one copy (librarian / administrator)
 *   GET  /v1/transactions/{id}            - one record (staff, or the student who borrowed the book)
 *   PUT  /v1/transactions/{id}/return     - record the return of the book (librarian / administrator)
 *
 * A loan takes one copy off the shelf (available_copies - 1) and a return puts it back (+ 1),
 * so the availability the Student Portal shows always includes borrowed books.
 * Status of a record: "Borrowed" (on loan), "Overdue" (on loan and past its due date) or "Returned".
 */

require_once __DIR__ . '/../includes/bootstrap.php';

const STAFF_ROLES = ['librarian', 'administrator'];
const LOAN_STATUSES = ['all', 'active', 'borrowed', 'overdue', 'returned'];

/** The columns returned for a record; status and days overdue are worked out by MySQL with its own date. */
const TRANSACTION_SELECT = "
    SELECT t.transaction_id, t.book_id, b.title, b.author, b.category,
           t.user_id, u.full_name AS borrower_name, u.email AS borrower_email,
           t.borrowed_at, t.due_date, t.returned_at,
           i.full_name AS issued_by, r.full_name AS received_by,
           CASE WHEN t.returned_at IS NOT NULL THEN 'Returned'
                WHEN t.due_date < CURDATE()    THEN 'Overdue'
                ELSE 'Borrowed' END AS status,
           CASE WHEN t.returned_at IS NULL AND t.due_date < CURDATE()
                THEN DATEDIFF(CURDATE(), t.due_date) ELSE 0 END AS days_overdue
      FROM transactions t
      JOIN books b      ON b.book_id = t.book_id
      JOIN users u      ON u.user_id = t.user_id
      LEFT JOIN users i ON i.user_id = t.issued_by
      LEFT JOIN users r ON r.user_id = t.received_by";

function isStaff(array $user): bool
{
    return in_array($user['role'], STAFF_ROLES, true);
}

/** Converts a database row into the JSON shape returned by the API. */
function formatTransaction(array $row): array
{
    return [
        'transaction_id' => (int)$row['transaction_id'],
        'book_id'        => (int)$row['book_id'],
        'title'          => $row['title'],
        'author'         => $row['author'],
        'category'       => $row['category'],
        'user_id'        => (int)$row['user_id'],
        'borrower_name'  => $row['borrower_name'],
        'borrower_email' => $row['borrower_email'],
        'borrowed_at'    => $row['borrowed_at'],
        'due_date'       => $row['due_date'],
        'returned_at'    => $row['returned_at'],
        'status'         => $row['status'],
        'days_overdue'   => (int)$row['days_overdue'],
        'issued_by'      => $row['issued_by'],
        'received_by'    => $row['received_by'],
    ];
}

/** Loads a record by ID or sends 404 Not Found. */
function findTransactionOr404(int $id): array
{
    $stmt = getConnection()->prepare(TRANSACTION_SELECT . ' WHERE t.transaction_id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        sendError(404, 'Transaction not found', 'The requested borrowing record does not exist.');
    }
    return $row;
}

/** The current availability of a book, returned with each loan or return so clients can update their display. */
function bookAvailability(int $bookId): array
{
    $stmt = getConnection()->prepare('SELECT book_id, total_copies, available_copies FROM books WHERE book_id = ?');
    $stmt->execute([$bookId]);
    $book = $stmt->fetch();
    return [
        'book_id'          => (int)$book['book_id'],
        'total_copies'     => (int)$book['total_copies'],
        'available_copies' => (int)$book['available_copies'],
        'status'           => (int)$book['available_copies'] > 0 ? 'Available' : 'Unavailable',
    ];
}

/** Rolls back the open database transaction, then sends the error. */
function failTransaction(PDO $db, int $status, string $message, string $details): void
{
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    sendError($status, $message, $details);
}

function listTransactions(): void
{
    $user = requireAuth();
    $status = strtolower(trim((string)($_GET['status'] ?? 'all')));
    if (!in_array($status, LOAN_STATUSES, true)) {
        sendError(400, 'Invalid request', '"status" must be one of: ' . implode(', ', LOAN_STATUSES) . '.');
    }
    $search = trim((string)($_GET['search'] ?? ''));

    // Students only ever see their own borrowing records.
    $scope  = isStaff($user) ? '1 = 1' : 't.user_id = ' . (int)$user['user_id'];
    $where  = [$scope];
    $params = [];
    $where[] = [
        'all'      => '1 = 1',
        'active'   => 't.returned_at IS NULL',
        'borrowed' => 't.returned_at IS NULL AND t.due_date >= CURDATE()',
        'overdue'  => 't.returned_at IS NULL AND t.due_date < CURDATE()',
        'returned' => 't.returned_at IS NOT NULL',
    ][$status];
    if ($search !== '') {
        $where[] = '(b.title LIKE ? OR b.author LIKE ? OR u.full_name LIKE ? OR u.email LIKE ?)';
        $like = '%' . addcslashes($search, '\\%_') . '%';   // "%" and "_" are searched for literally
        array_push($params, $like, $like, $like, $like);
    }

    // Books still on loan first (earliest due date first), then returned books (latest return first).
    $stmt = getConnection()->prepare(TRANSACTION_SELECT . ' WHERE ' . implode(' AND ', $where) . '
        ORDER BY t.returned_at IS NOT NULL, t.due_date, t.returned_at DESC, t.transaction_id DESC');
    $stmt->execute($params);
    $records = array_map('formatTransaction', $stmt->fetchAll());

    // Totals for the whole scope (not affected by the status filter or search), for the summary cards.
    $summary = getConnection()->query(
        "SELECT COALESCE(SUM(returned_at IS NULL AND due_date >= CURDATE()), 0) AS borrowed,
                COALESCE(SUM(returned_at IS NULL AND due_date <  CURDATE()), 0) AS overdue,
                COALESCE(SUM(returned_at IS NOT NULL), 0)                         AS returned
           FROM transactions t WHERE $scope"
    )->fetch();

    sendJson([
        'count'        => count($records),
        'status'       => $status,
        'search'       => $search === '' ? null : $search,
        'summary'      => array_map('intval', $summary),
        'transactions' => $records,
    ]);
}

function getTransaction(int $id): void
{
    $user = requireAuth();
    $row  = findTransactionOr404($id);
    if (!isStaff($user) && (int)$row['user_id'] !== $user['user_id']) {
        // A student asking for someone else's record is told it does not exist.
        sendError(404, 'Transaction not found', 'The requested borrowing record does not exist.');
    }
    sendJson(formatTransaction($row));
}

/**
 * Records a loan. Body: { "book_id": 101, "borrower_email": "student@library.local", "due_date": "2026-12-17" }
 * ("user_id" may be sent instead of "borrower_email"; "due_date" is optional and defaults to
 * today + the loan period in the system settings).
 */
function createTransaction(): void
{
    $staff = requireAuth();
    requireRole($staff, STAFF_ROLES);
    $body = getJsonBody();
    $db   = getConnection();

    requireField($body, 'book_id');
    $bookId = validWholeNumber($body['book_id'], 'book_id');

    // The borrower: a student account, found by email or by user ID.
    if (array_key_exists('borrower_email', $body)) {
        $email = validText($body['borrower_email'], 'borrower_email', 100);
        $stmt  = $db->prepare('SELECT user_id, full_name, role FROM users WHERE email = ?');
        $stmt->execute([$email]);
    } elseif (array_key_exists('user_id', $body)) {
        $stmt = $db->prepare('SELECT user_id, full_name, role FROM users WHERE user_id = ?');
        $stmt->execute([validWholeNumber($body['user_id'], 'user_id')]);
    } else {
        sendError(400, 'Invalid request', 'The field "borrower_email" (or "user_id") is required.');
    }
    $borrower = $stmt->fetch();
    if (!$borrower) {
        sendError(404, 'Borrower not found', 'No account is registered with this email address.');
    }
    if ($borrower['role'] !== 'student') {
        sendError(400, 'Invalid request', 'Only student accounts can borrow books.');
    }

    // The due date: today + the loan period, unless one is given (today at the earliest, one year at the latest).
    $today = $db->query('SELECT CURDATE()')->fetchColumn();
    if (array_key_exists('due_date', $body) && $body['due_date'] !== null && $body['due_date'] !== '') {
        $due = is_string($body['due_date']) ? DateTime::createFromFormat('!Y-m-d', $body['due_date']) : false;
        if (!$due || $due->format('Y-m-d') !== $body['due_date']) {
            sendError(400, 'Invalid request', '"due_date" must be a date in the format YYYY-MM-DD.');
        }
        $dueDate = $due->format('Y-m-d');
        if ($dueDate < $today) {
            sendError(400, 'Invalid request', 'The due date cannot be in the past.');
        }
        if ($dueDate > (new DateTime($today))->modify('+1 year')->format('Y-m-d')) {
            sendError(400, 'Invalid request', 'The due date cannot be more than one year away.');
        }
    } else {
        $dueDate = (new DateTime($today))->modify('+' . getSettings()['loan_period_days'] . ' days')->format('Y-m-d');
    }

    // Check and take the copy in one database transaction, so two loans can never take the same last copy.
    $db->beginTransaction();
    $stmt = $db->prepare('SELECT title, available_copies FROM books WHERE book_id = ? FOR UPDATE');
    $stmt->execute([$bookId]);
    $book = $stmt->fetch();
    if (!$book) {
        failTransaction($db, 404, 'Book not found', 'The requested book does not exist.');
    }
    if ((int)$book['available_copies'] < 1) {
        failTransaction($db, 409, 'No copies available', "All copies of \"{$book['title']}\" are currently checked out.");
    }
    $stmt = $db->prepare('SELECT 1 FROM transactions WHERE book_id = ? AND user_id = ? AND returned_at IS NULL');
    $stmt->execute([$bookId, $borrower['user_id']]);
    if ($stmt->fetch()) {
        failTransaction($db, 409, 'Already borrowed',
            "{$borrower['full_name']} already has a copy of \"{$book['title']}\" that has not been returned.");
    }

    $db->prepare('INSERT INTO transactions (book_id, user_id, issued_by, due_date) VALUES (?, ?, ?, ?)')
       ->execute([$bookId, $borrower['user_id'], $staff['user_id'], $dueDate]);
    $id = (int)$db->lastInsertId();
    $db->prepare('UPDATE books SET available_copies = available_copies - 1, updated_at = CURRENT_TIMESTAMP WHERE book_id = ?')
       ->execute([$bookId]);
    $db->commit();

    sendJson([
        'message'     => 'Loan recorded successfully',
        'transaction' => formatTransaction(findTransactionOr404($id)),
        'book'        => bookAvailability($bookId),
    ], 201);
}

function returnTransaction(int $id): void
{
    $staff = requireAuth();
    requireRole($staff, STAFF_ROLES);
    $db = getConnection();

    $db->beginTransaction();
    $stmt = $db->prepare('SELECT book_id, returned_at FROM transactions WHERE transaction_id = ? FOR UPDATE');
    $stmt->execute([$id]);
    $loan = $stmt->fetch();
    if (!$loan) {
        failTransaction($db, 404, 'Transaction not found', 'The requested borrowing record does not exist.');
    }
    if ($loan['returned_at'] !== null) {
        failTransaction($db, 409, 'Already returned', "This book was already returned on {$loan['returned_at']}.");
    }

    $db->prepare('UPDATE transactions SET returned_at = NOW(), received_by = ? WHERE transaction_id = ?')
       ->execute([$staff['user_id'], $id]);
    // Put the copy back on the shelf (never above the total, in case the stock was edited meanwhile).
    $db->prepare('UPDATE books SET available_copies = LEAST(available_copies + 1, total_copies),
                                   updated_at = CURRENT_TIMESTAMP WHERE book_id = ?')
       ->execute([$loan['book_id']]);
    $db->commit();

    sendJson([
        'message'     => 'Return recorded successfully',
        'transaction' => formatTransaction(findTransactionOr404($id)),
        'book'        => bookAvailability((int)$loan['book_id']),
    ]);
}

route(
    [
        ['GET',  '#^/v1/transactions$#',              'listTransactions'],
        ['POST', '#^/v1/transactions$#',              'createTransaction'],
        ['GET',  '#^/v1/transactions/(\d+)$#',        'getTransaction'],
        ['PUT',  '#^/v1/transactions/(\d+)/return$#', 'returnTransaction'],
    ],
    ['#^/v1/transactions/[^/]+(/return)?$#', 'Transaction not found', 'The requested borrowing record does not exist.']
);
