<?php
/**
 * Book resources.
 *   GET  /v1/books                     - list all books (any logged-in user)
 *   GET  /v1/books?search=keyword      - search by title or author
 *   POST /v1/books                     - add a book                  (librarian / administrator)
 *   GET  /v1/books/{id}                - one book's information
 *   PUT  /v1/books/{id}                - edit a book's information   (librarian / administrator)
 *   GET  /v1/books/{id}/availability   - one book's availability
 *   PUT  /v1/books/{id}/availability   - update available copies     (librarian / administrator)
 */

require_once __DIR__ . '/../includes/bootstrap.php';

const STAFF_ROLES = ['librarian', 'administrator'];

/** A book is "Available" when at least one copy is on the shelf. */
function availabilityStatus(int $availableCopies): string
{
    return $availableCopies > 0 ? 'Available' : 'Unavailable';
}

/** Converts a database row into the JSON shape returned by the API. */
function formatBook(array $row): array
{
    return [
        'book_id'          => (int)$row['book_id'],
        'title'            => $row['title'],
        'author'           => $row['author'],
        'category'         => $row['category'],
        'total_copies'     => (int)$row['total_copies'],
        'available_copies' => (int)$row['available_copies'],
        'status'           => availabilityStatus((int)$row['available_copies']),
        'updated_at'       => $row['updated_at'],
    ];
}

/** Loads a book by ID or sends 404 Not Found. */
function findBookOr404(int $id): array
{
    $stmt = getConnection()->prepare('SELECT * FROM books WHERE book_id = ?');
    $stmt->execute([$id]);
    $book = $stmt->fetch();
    if (!$book) {
        sendError(404, 'Book not found', 'The requested book does not exist.');
    }
    return $book;
}

/**
 * Validates the fields of a new or edited book and returns the complete record to save.
 * For a new book ($current = null) title, author, category and total_copies are required and
 * available_copies defaults to total_copies. When editing, any field left out keeps its current value.
 */
function validateBook(array $body, ?array $current): array
{
    $isNew = $current === null;
    $book  = [];

    foreach (['title' => 255, 'author' => 100, 'category' => 100] as $field => $max) {
        if (array_key_exists($field, $body)) {
            $book[$field] = validText($body[$field], $field, $max);
        } elseif ($isNew) {
            requireField($body, $field);
        } else {
            $book[$field] = $current[$field];
        }
    }

    if (array_key_exists('total_copies', $body)) {
        $total = validWholeNumber($body['total_copies'], 'total_copies', 'Invalid inventory value');
    } elseif ($isNew) {
        requireField($body, 'total_copies');
    } else {
        $total = (int)$current['total_copies'];
    }
    if ($total < 0) {
        sendError(400, 'Invalid inventory value', 'Total copies cannot be negative.');
    }
    if ($total > 9999) {
        sendError(400, 'Invalid inventory value', 'Total copies cannot be more than 9999.');
    }

    if (array_key_exists('available_copies', $body)) {
        $available = validWholeNumber($body['available_copies'], 'available_copies', 'Invalid inventory value');
    } else {
        $available = $isNew ? $total : (int)$current['available_copies'];
    }
    if ($available < 0) {
        sendError(400, 'Invalid inventory value', 'Available copies cannot be negative.');
    }
    if ($available > $total) {
        sendError(400, 'Invalid inventory value',
            $isNew || array_key_exists('available_copies', $body)
                ? "Available copies cannot exceed total copies ($total)."
                : "Total copies cannot be less than the $available copies currently available. Lower the available copies first or in the same request.");
    }

    $book['total_copies']     = $total;
    $book['available_copies'] = $available;
    return $book;
}

function listBooks(): void
{
    requireAuth();
    $search = trim((string)($_GET['search'] ?? ''));

    if ($search !== '') {
        $stmt = getConnection()->prepare(
            'SELECT * FROM books WHERE title LIKE ? OR author LIKE ? ORDER BY title'
        );
        // Escape LIKE wildcards so "%" and "_" are searched for literally.
        $like = '%' . addcslashes($search, '\\%_') . '%';
        $stmt->execute([$like, $like]);
    } else {
        $stmt = getConnection()->query('SELECT * FROM books ORDER BY title');
    }

    $books = array_map('formatBook', $stmt->fetchAll());
    sendJson([
        'count'  => count($books),
        'search' => $search === '' ? null : $search,
        'books'  => $books,
    ]);
}

function createBook(): void
{
    $user = requireAuth();
    requireRole($user, STAFF_ROLES);
    $book = validateBook(getJsonBody(), null);

    $db = getConnection();
    $db->prepare('INSERT INTO books (title, author, category, total_copies, available_copies) VALUES (?, ?, ?, ?, ?)')
       ->execute([$book['title'], $book['author'], $book['category'], $book['total_copies'], $book['available_copies']]);

    sendJson([
        'message'    => 'Book added successfully',
        'book'       => formatBook(findBookOr404((int)$db->lastInsertId())),
        'updated_by' => $user['full_name'],
    ], 201);
}

function getBook(int $id): void
{
    requireAuth();
    sendJson(formatBook(findBookOr404($id)));
}

function updateBook(int $id): void
{
    $user = requireAuth();
    requireRole($user, STAFF_ROLES);
    $body = getJsonBody();
    $book = validateBook($body, findBookOr404($id));

    getConnection()->prepare(
        'UPDATE books SET title = ?, author = ?, category = ?, total_copies = ?, available_copies = ?,
                          updated_at = CURRENT_TIMESTAMP
          WHERE book_id = ?'
    )->execute([$book['title'], $book['author'], $book['category'], $book['total_copies'], $book['available_copies'], $id]);

    sendJson([
        'message'    => 'Book updated successfully',
        'book'       => formatBook(findBookOr404($id)),
        'updated_by' => $user['full_name'],
    ]);
}

function getAvailability(int $id): void
{
    requireAuth();
    $book = findBookOr404($id);
    sendJson([
        'book_id'          => (int)$book['book_id'],
        'title'            => $book['title'],
        'total_copies'     => (int)$book['total_copies'],
        'available_copies' => (int)$book['available_copies'],
        'status'           => availabilityStatus((int)$book['available_copies']),
        'updated_at'       => $book['updated_at'],
    ]);
}

function updateAvailability(int $id): void
{
    $user = requireAuth();
    requireRole($user, STAFF_ROLES);

    $body = getJsonBody();
    requireField($body, 'available_copies');
    $available = validWholeNumber($body['available_copies'], 'available_copies', 'Invalid inventory value');

    if ($available < 0) {
        sendError(400, 'Invalid inventory value', 'Available copies cannot be negative.');
    }

    $book = findBookOr404($id);
    if ($available > (int)$book['total_copies']) {
        sendError(
            400,
            'Invalid inventory value',
            'Available copies cannot exceed total copies (' . (int)$book['total_copies'] . ').'
        );
    }

    getConnection()->prepare('UPDATE books SET available_copies = ?, updated_at = CURRENT_TIMESTAMP WHERE book_id = ?')
                   ->execute([$available, $id]);

    $updated = findBookOr404($id);
    sendJson([
        'message'          => 'Book availability updated successfully',
        'book_id'          => (int)$updated['book_id'],
        'available_copies' => (int)$updated['available_copies'],
        'status'           => availabilityStatus((int)$updated['available_copies']),
        'updated_by'       => $user['full_name'],
        'updated_at'       => $updated['updated_at'],
    ]);
}

route(
    [
        ['GET',  '#^/v1/books$#',                    'listBooks'],
        ['POST', '#^/v1/books$#',                    'createBook'],
        ['GET',  '#^/v1/books/(\d+)$#',              'getBook'],
        ['PUT',  '#^/v1/books/(\d+)$#',              'updateBook'],
        ['GET',  '#^/v1/books/(\d+)/availability$#', 'getAvailability'],
        ['PUT',  '#^/v1/books/(\d+)/availability$#', 'updateAvailability'],
    ],
    // A non-numeric book ID such as /v1/books/abc is a missing resource.
    ['#^/v1/books/[^/]+(/availability)?$#', 'Book not found', 'The requested book does not exist.']
);
