# API Integration Test Results

- Run at: 2026-12-10 14:52:18
- Base URL: `http://localhost/library/api/v1`
- Result: **37 / 37 passed**

| Test Case ID | Test Scenario | Expected Result | Actual Result | Status |
|---|---|---|---|---|
| TC-001 | Log in using valid credentials | User successfully accesses the portal. | HTTP 200; token issued; role = student; user = Juan Dela Cruz | Passed |
| TC-002 | Log in using invalid credentials | System displays an authentication error. | HTTP 401; "Invalid credentials"; no token issued | Passed |
| TC-003 | Retrieve the library catalog | API returns book records with HTTP 200. | HTTP 200; 12 book records returned | Passed |
| TC-004 | Search for an existing book | Matching book information is displayed. | HTTP 200; search "Programming" returned 1 match(es): Introduction to Programming | Passed |
| TC-004b | Search for an existing book by author | Books by the author are displayed. | HTTP 200; search "Silberschatz" returned 2 match(es) | Passed |
| TC-005 | Search for a nonexistent book | System displays no matching results. | HTTP 200; search "Harry Potter" returned 0 results (portal shows "No matching results found") | Passed |
| TC-006 | Check an available book | System displays the correct number of available copies. | HTTP 200; book 101: 3 of 5 available, status "Available" | Passed |
| TC-007 | Check an unavailable book | System displays an unavailable status. | HTTP 200; book 103: 0 of 3 available, status "Unavailable" | Passed |
| TC-008 | Update availability as a librarian | Updated record is saved to the database. | HTTP 200; "Book availability updated successfully"; book 101 available_copies = 2 | Passed |
| TC-009 | Retrieve an updated book record from the student portal | Student portal displays the updated availability. | HTTP 200; student now sees book 101 with 2 available copies (was 3) | Passed |
| TC-010 | Attempt to update inventory using a student account | API rejects the request with HTTP 403. | HTTP 403; "Insufficient permissions"; record unchanged (available_copies = 2) | Passed |
| TC-011 | Retrieve an invalid book ID | API returns HTTP 404 Not Found. | HTTP 404; "Book not found" | Passed |
| TC-012 | Enter a negative number of available copies | System rejects the invalid inventory value. | HTTP 400; "Available copies cannot be negative."; record unchanged (available_copies = 2) | Passed |
| TC-014 | Access the book catalog without logging in | API rejects the request with HTTP 401. | HTTP 401; "Authentication required" | Passed |
| TC-015 | Enter more available copies than total copies | System rejects the invalid inventory value with HTTP 400. | HTTP 400; "Available copies cannot exceed total copies (5)." | Passed |
| TC-016 | Enter a non-numeric number of available copies | System rejects the invalid inventory value with HTTP 400. | HTTP 400; ""available_copies" must be a whole number." | Passed |
| TC-017 | Use an invalid or expired access token | API rejects the request with HTTP 401. | HTTP 401 | Passed |
| TC-018 | Role-based access to user management (administrator only) | Administrator gets HTTP 200; librarian gets HTTP 403. | Administrator: HTTP 200 (3 users); librarian: HTTP 403 | Passed |
| TC-020 | Add a new book as a librarian | Book is saved (HTTP 201) and the student portal can retrieve it. | HTTP 201; "Book added successfully"; book #113 has 4 of 4 copies; student GET: HTTP 200 | Passed |
| TC-021 | Edit a book's information as a librarian | Updated title and copies are saved to the database. | HTTP 200; "Book updated successfully"; now "Test Book 145217 (2nd ed.)", 5 of 6 copies | Passed |
| TC-022 | Attempt to add or edit a book using a student account | API rejects both requests with HTTP 403. | Add: HTTP 403; edit: HTTP 403 | Passed |
| TC-023 | Enter invalid book information | System rejects the book with HTTP 400 and explains why. | Missing title: HTTP 400 "The field "title" is required."; available > total: HTTP 400; total below available: HTTP 400 "Total copies cannot be less than the 2 copies currently available. Lower the available copies first or in the same request." | Passed |
| TC-024 | Create a user account as an administrator | Account is created (HTTP 201) and the new user can log in. | HTTP 201; "User account created successfully"; new user login: HTTP 200 as student | Passed |
| TC-025 | Change a user's role (permissions) as an administrator | The new role takes effect immediately. | HTTP 200; role is now "librarian"; the user's inventory update now returns HTTP 200 | Passed |
| TC-026 | Reset a user's password as an administrator | Only the new password works and the user's old sessions end. | HTTP 200; old password: HTTP 401; new password: HTTP 200; old session: HTTP 401 | Passed |
| TC-027 | Create an account with an email that is already registered | API rejects the request with HTTP 409 Conflict. | HTTP 409; "Email already in use" | Passed |
| TC-028 | Attempt to manage user accounts without the administrator role | API rejects the requests with HTTP 403. | Librarian creating an administrator: HTTP 403; student deleting an account: HTTP 403 | Passed |
| TC-029 | Administrator tries to delete or demote their own account | API refuses with HTTP 400 so the system keeps an administrator. | Delete self: HTTP 400 "You cannot delete your own account."; demote self: HTTP 400 | Passed |
| TC-030 | Delete a user account as an administrator | Account is removed and can no longer log in. | HTTP 200; "User account deleted successfully"; login afterwards: HTTP 401; GET account: HTTP 404 | Passed |
| TC-031 | Change the system settings as an administrator | Settings are saved and the portal sees them; non-administrators get HTTP 403; invalid values get HTTP 400. | HTTP 200; student sees notice: "Test notice 145218"; loan period: 14 days; librarian: HTTP 403; 0 hours: HTTP 400 | Passed |
| TC-032 | Record a loan (a student borrows a book) as a librarian | Loan is saved (HTTP 201) and the book has one fewer available copy. | HTTP 201; "Loan recorded successfully"; #1004 status Borrowed, due 2026-12-17; available copies 5 -> 4 | Passed |
| TC-033 | Student views their own borrowing records | The new loan is listed, and only the student's own records are returned. | HTTP 200; 3 book(s) on loan; borrower IDs in the list: 1; staff GET of the record: HTTP 200 | Passed |
| TC-034 | Record an invalid loan | Rejected: no copies (409), already borrowed (409), not a student (400), unknown borrower (404), past due date (400). | Unavailable book: HTTP 409 "All copies of "Computer Networking: A Top-Down Approach" are currently checked out."; same book twice: HTTP 409; librarian as borrower: HTTP 400; unknown email: HTTP 404; past due date: HTTP 400 | Passed |
| TC-035 | Attempt to record a loan or a return using a student account | API rejects both requests with HTTP 403. | Loan: HTTP 403; return: HTTP 403 | Passed |
| TC-036 | Delete a student account that still has borrowed books | API refuses with HTTP 409 until the books are returned. | HTTP 409; "Juan Dela Cruz has 3 books that have not been returned. Record the returns before deleting the account." | Passed |
| TC-037 | A loan passes its due date | The record shows as Overdue with the number of days late. | Due date moved 2 days into the past; HTTP 200; status Overdue, 2 day(s) overdue; in the Overdue list: yes | Passed |
| TC-038 | Record the return of a borrowed book as a librarian | Record becomes Returned, the copy goes back on the shelf, and a second return is refused (409). | HTTP 200; "Return recorded successfully"; status Returned; available copies back to 5; returning again: HTTP 409 | Passed |
