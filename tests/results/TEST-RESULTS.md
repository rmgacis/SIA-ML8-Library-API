# Integration Test Results (for Section G of the paper)

Executed on 2026-12-09 against the working prototype (PHP 8.3, MariaDB 10.11 / MySQL-compatible).
API tests: `tests/api_tests.php` (18/18 passed). UI tests: `tests/ui_tests.js` (12/12 passed).

| Test Case ID | Test Scenario | Expected Result | Actual Result | Status |
|---|---|---|---|---|
| TC-001 | Log in using valid credentials | User successfully accesses the portal. | Login returned HTTP 200 with an access token; portal displayed "Juan Dela Cruz (student)" and loaded the catalog of 12 books. | Passed |
| TC-002 | Log in using invalid credentials | System displays an authentication error. | API returned HTTP 401 "Invalid credentials" and no token; portal showed "Login failed — The email or password is incorrect." | Passed |
| TC-003 | Retrieve the library catalog | API returns book records with HTTP 200. | GET /books returned HTTP 200 with 12 book records. | Passed |
| TC-004 | Search for an existing book | Matching book information is displayed. | Search "Programming" returned and displayed 1 match, "Introduction to Programming"; author search "Silberschatz" returned 2 matches. | Passed |
| TC-005 | Search for a nonexistent book | System displays no matching results. | Search "Harry Potter" returned HTTP 200 with 0 results; portal showed "No matching results found". | Passed |
| TC-006 | Check an available book | System displays the correct number of available copies. | Book 101 showed 3 of 5 copies available, status "Available". | Passed |
| TC-007 | Check an unavailable book | System displays an unavailable status. | Book 103 showed 0 of 3 copies available, status "Unavailable". | Passed |
| TC-008 | Update availability as a librarian | Updated record is saved to the database. | PUT /books/101/availability returned HTTP 200 "Book availability updated successfully"; database value changed from 3 to 2. | Passed |
| TC-009 | Retrieve an updated book record from the student portal | Student portal displays the updated availability. | After refreshing, the portal showed book 101 with "2 of 5 copies available". | Passed |
| TC-010 | Attempt to update inventory using a student account | API rejects the request with HTTP 403. | API returned HTTP 403 "Insufficient permissions"; record unchanged. The librarian interface also denies student logins. | Passed |
| TC-011 | Retrieve an invalid book ID | API returns HTTP 404 Not Found. | GET /books/999 returned HTTP 404 "Book not found". | Passed |
| TC-012 | Enter a negative number of available copies | System rejects the invalid inventory value. | API returned HTTP 400 "Available copies cannot be negative."; record unchanged; error shown in the librarian interface. | Passed |
| TC-013 | Access the portal when the API is unavailable | System displays a connection error. | With the web server stopped, the portal showed "Unable to connect to the Library API" without crashing. | Passed |

## Additional test cases

| Test Case ID | Test Scenario | Expected Result | Actual Result | Status |
|---|---|---|---|---|
| TC-014 | Access the catalog without logging in | API rejects the request with HTTP 401. | HTTP 401 "Authentication required". | Passed |
| TC-015 | Enter more available copies than total copies | HTTP 400 | HTTP 400 "Available copies cannot exceed total copies (5)." | Passed |
| TC-016 | Enter a non-numeric number of available copies | HTTP 400 | HTTP 400 "available_copies must be a whole number." | Passed |
| TC-017 | Use an invalid or expired access token | HTTP 401 | HTTP 401. | Passed |
| TC-018 | User management restricted to administrators | Admin 200; librarian 403 | Administrator HTTP 200 (3 users); librarian HTTP 403. | Passed |
| TC-019 | Database unavailable (MySQL stopped) | HTTP 500 and an error message | API returned HTTP 500 "Internal server error"; portal showed "Unable to connect to the library database." | Passed |
