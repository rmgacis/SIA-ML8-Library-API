# User Interface Test Results

- Run at: 12/9/2026, 2:50:52 PM
- Result: **12 / 12 passed**
- Screenshots: `docs/screenshots/`

| Test Case ID | Test Scenario | Expected Result | Actual Result | Status |
|---|---|---|---|---|
| TC-002 | Log in using invalid credentials | System displays an authentication error. | Error alert shown: "Login failed — The email or password is incorrect." | Passed |
| TC-001 | Log in using valid credentials | User successfully accesses the portal. | Logged in as "Juan Dela Cruz (student)"; catalog loaded with 12 books | Passed |
| TC-004 | Search for an existing book | Matching book information is displayed. | 1 result displayed: "Introduction to Programming" | Passed |
| TC-005 | Search for a nonexistent book | System displays no matching results. | Message shown: "No matching results found for "Harry Potter". Try another title or author." | Passed |
| TC-006 | Check an available book | System displays the correct number of available copies. | Book 101 details: 3 available copies, status "Available" | Passed |
| TC-007 | Check an unavailable book | System displays an unavailable status. | Book 103 details: 0 available copies, status "Unavailable" | Passed |
| TC-010 | Attempt to use the inventory interface with a student account | Access is denied (the API itself returns HTTP 403 for updates). | Alert shown: "Access denied — The Library Management System is restricted to authorized library personnel." | Passed |
| TC-008 | Update availability as a librarian | Updated record is saved to the database. | "Book availability updated successfully — Book #101 now has 2 available copies (Available)." | Passed |
| TC-009 | Retrieve an updated book record from the student portal | Student portal displays the updated availability. | After refresh the portal shows book 101 with "2 of 5 copies available" (was 3 of 5) | Passed |
| TC-012 | Enter a negative number of available copies | System rejects the invalid inventory value. | Error shown: "Invalid inventory value (HTTP 400) — Available copies cannot be negative." | Passed |
| TC-013 | Access the portal when the API is unavailable | System displays a connection error. | Error shown, no crash: "Unable to connect to the Library API — The library system is currently unavailable. Please check your connection and try again later." | Passed |
| TC-019 | Database is unavailable (MySQL stopped) | API returns HTTP 500 and the portal displays an error message. | API: HTTP 500 "Internal server error"; portal: "Internal server error — Unable to connect to the library database. Please try again later." | Passed |
