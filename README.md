# Student Portal + Library Management System Integration

INTE 301 – Machine Experiment No. 8 (Final Integration Project)

A student portal and a library management interface that exchange data through a
PHP REST API (JSON) backed by a MySQL database, running on XAMPP.

```
 Student Portal (HTML/Bootstrap/JS) ─┐
                                     ├─ HTTP + JSON ─▶  Library REST API (PHP)  ─▶  MySQL (library_db)
 Librarian Interface (HTML/JS)  ─────┘                 /library/api/v1
```

## Project structure

The layout follows the project file structure in Section I.3 of the paper. The folder is named
`library` (not `library-integration`) because the API base URL is `/library/api/v1`.

```
library/
├── index.html                  Landing page (links to both systems)
├── student-portal/             Student Portal
│   ├── index.php               Entry point: redirects to login.php
│   ├── login.php               Student log in (FR-01)
│   ├── library.php             Catalog, search, book details, availability (FR-02 – FR-05, FR-07), my borrowed books
│   ├── style.css
│   └── script.js               REST API client + page logic
├── library-system/             Library Management System
│   ├── index.php               Staff log in (librarians and administrators only)
│   ├── inventory.php           Book Inventory (update copies, add/edit books), Transactions (loans and returns)
│   │                           + Users and Settings (administrator)
│   ├── style.css
│   └── script.js               REST API client + page logic
├── api/                        Library REST API (PHP)
│   ├── .htaccess               Sends each /library/api/v1/... URL to the right file in v1/
│   ├── v1/
│   │   ├── login.php           /login, /logout, /me
│   │   ├── books.php           /books ... (catalog, details, availability, add, edit)
│   │   ├── users.php           /users ... (administrator: user accounts and roles)
│   │   ├── settings.php        /settings (administrator: system settings)
│   │   └── transactions.php    /transactions ... (borrowing records: loans and returns)
│   ├── config/database.php     Database settings (XAMPP defaults: root, no password)
│   ├── includes/               Shared helpers: JSON responses, authentication, routing, settings
│   └── index.php               JSON 404 for unknown API URLs
├── database/library.sql        Tables + sample data
├── tests/
│   ├── api_tests.php           Automated API integration tests (TC-001 – TC-038)
│   ├── ui_tests.js             Browser tests with screenshots (Playwright, optional)
│   ├── dev-router.php          Run without Apache using PHP's built-in server
│   └── results/                Latest test reports
└── docs/screenshots/           Screenshots captured by the UI tests
```

## Installation (XAMPP)

1. Install XAMPP and start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Copy this folder to `C:\xampp\htdocs\library` (the folder **must** be named `library`).
3. Open <http://localhost/phpmyadmin> → **Import** → choose `database/library.sql` → **Go**.
   This creates `library_db` with the `users`, `books`, `transactions`, `api_tokens` and `settings` tables.
   (Importing again resets the database to the sample data.)
4. If your MySQL root account has a password, set it in `api/config/database.php`.
5. Open <http://localhost/library/>. (Bootstrap loads from cdn.jsdelivr.net, so the PC needs internet access.)

| Account | Email | Password |
|---|---|---|
| Student | `student@library.local` | `student123` |
| Librarian | `librarian@library.local` | `librarian123` |
| Administrator | `admin@library.local` | `admin123` |

**Troubleshooting:** if every API call returns *404 Not Found* from Apache, make sure
`mod_rewrite` is enabled and `AllowOverride All` is set for `htdocs` in `httpd.conf`
(both are the XAMPP defaults).

## REST API

Base URL: `http://localhost/library/api/v1`. All endpoints except `/login` need the header
`Authorization: Bearer <token>` (the token is returned by `/login`).

| Endpoint | Method | Who | Description |
|---|---|---|---|
| `/login` | POST | anyone | Authenticate; returns an access token (valid 8 hours by default) |
| `/logout` | POST | logged in | Revoke the current token |
| `/me` | GET | logged in | Current user |
| `/books` | GET | logged in | List all books |
| `/books?search=keyword` | GET | logged in | Search by title or author |
| `/books` | POST | librarian, administrator | Add a book: `title`, `author`, `category`, `total_copies`, optional `available_copies` (defaults to total) → 201 |
| `/books/{id}` | GET | logged in | One book's information |
| `/books/{id}` | PUT | librarian, administrator | Edit a book; fields left out keep their current values |
| `/books/{id}/availability` | GET | logged in | Availability status |
| `/books/{id}/availability` | PUT | librarian, administrator | Update available copies |
| `/users` | GET | administrator | List user accounts |
| `/users` | POST | administrator | Create an account: `full_name`, `email`, `password` (8+ characters), `role` → 201 |
| `/users/{id}` | GET | administrator | One account |
| `/users/{id}` | PUT | administrator | Change name, email, role, or reset the password (signs the user out) |
| `/users/{id}` | DELETE | administrator | Delete an account (not your own) |
| `/settings` | GET | logged in | System settings (`token_lifetime_hours`, `portal_notice`, `loan_period_days`) |
| `/settings` | PUT | administrator | Change system settings |
| `/transactions` | GET | logged in | Borrowing records; staff see all, a student sees only their own. Optional `?status=active\|borrowed\|overdue\|returned` and `?search=` |
| `/transactions` | POST | librarian, administrator | Record a loan: `book_id`, `borrower_email` (a student), optional `due_date` (default: today + loan period) → 201; one copy leaves the shelf |
| `/transactions/{id}` | GET | staff, or the borrower | One borrowing record |
| `/transactions/{id}/return` | PUT | librarian, administrator | Record the return; the copy goes back on the shelf |

Example:

```bash
curl -X POST http://localhost/library/api/v1/login -H "Content-Type: application/json" \
     -d '{"email":"librarian@library.local","password":"librarian123"}'

curl -X PUT http://localhost/library/api/v1/books/101/availability \
     -H "Authorization: Bearer <token>" -H "Content-Type: application/json" \
     -d '{"available_copies": 2}'
```

Errors always use one format, e.g. `GET /books/999`:

```json
{ "error": { "code": 404, "message": "Book not found", "details": "The requested book does not exist." } }
```

| Status | When |
|---|---|
| 200 OK | Successful request |
| 201 Created | Book, user account or loan created |
| 400 Bad Request | Negative, non-numeric, or more-than-total copies; missing or invalid fields; invalid JSON; an administrator deleting or demoting their own account; a loan to a non-student or with a past due date |
| 401 Unauthorized | Wrong credentials; missing, invalid or expired token |
| 403 Forbidden | Role not allowed (e.g. a student updating inventory, a librarian managing users) |
| 404 Not Found | Unknown book ID, user ID, transaction ID, borrower email or endpoint |
| 409 Conflict | Email address already registered; no copy of the book on the shelf; the student already has that book; book already returned; deleting a student who has unreturned books |
| 405 Method Not Allowed | Wrong HTTP method for an endpoint |
| 500 Internal Server Error | Database connection failure / unexpected error |

### Security measures
- Passwords are stored as bcrypt hashes (`password_hash` / `password_verify`).
- Access tokens are 256-bit random values; only their SHA-256 hash is stored, and they expire.
- Authorization is enforced **by the API** (not only hidden in the UI), so calling the API
  directly with a student token still returns 403.
- All SQL uses prepared statements (prevents SQL injection); the UI escapes output (prevents XSS).
- Inventory values are validated on the server (whole number, 0 ≤ available ≤ total).

## Running the tests

API integration tests (needs only PHP; XAMPP running):

```bash
C:\xampp\php\php.exe tests\api_tests.php
```

Browser tests with screenshots (optional; needs Node.js and Playwright):

```bash
npm install playwright && npx playwright install chromium
node tests/ui_tests.js
```

Both scripts reset book 101 and the settings to their sample values afterwards and remove the
book and account they create, so they can be re-run. The API test also removes the loan it records.
Use XAMPP's `php.exe`: it has the MySQL driver the API test needs to remove its test book and loan,
and to move a test loan's due date into the past (TC-037, overdue).

### Running without Apache
From inside the project folder (MySQL must be running):
`php -S localhost:8000 tests/dev-router.php`, then open <http://localhost:8000/>.
