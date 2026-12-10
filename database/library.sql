-- =====================================================================
--  Student Portal + Library Management System Integration
--  Database: library_db  (MySQL / MariaDB - XAMPP)
--  Import this file in phpMyAdmin (Import tab) or run:
--     mysql -u root < library.sql
-- =====================================================================

DROP DATABASE IF EXISTS library_db;
CREATE DATABASE library_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE library_db;

-- ---------------------------------------------------------------------
-- Users table: registered accounts and their roles
-- ---------------------------------------------------------------------
CREATE TABLE users (
    user_id    INT AUTO_INCREMENT PRIMARY KEY,
    full_name  VARCHAR(100) NOT NULL,
    email      VARCHAR(100) NOT NULL UNIQUE,
    password   VARCHAR(255) NOT NULL,              -- bcrypt hash (password_hash)
    role       VARCHAR(20)  NOT NULL DEFAULT 'student',
    CONSTRAINT chk_role CHECK (role IN ('student', 'librarian', 'administrator'))
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Books table: book information and availability records
-- ---------------------------------------------------------------------
CREATE TABLE books (
    book_id          INT AUTO_INCREMENT PRIMARY KEY,
    title            VARCHAR(255) NOT NULL,
    author           VARCHAR(100) NOT NULL,
    category         VARCHAR(100) NOT NULL,
    total_copies     INT NOT NULL DEFAULT 0,
    available_copies INT NOT NULL DEFAULT 0,
    updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT chk_copies CHECK (available_copies >= 0 AND available_copies <= total_copies)
) ENGINE=InnoDB AUTO_INCREMENT=101;

-- ---------------------------------------------------------------------
-- API tokens table: access tokens issued after a successful login
-- (only a SHA-256 hash of each token is stored)
-- ---------------------------------------------------------------------
CREATE TABLE api_tokens (
    token_id   INT AUTO_INCREMENT PRIMARY KEY,
    user_id    INT NOT NULL,
    token_hash CHAR(64) NOT NULL UNIQUE,
    expires_at DATETIME NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Transactions table: borrowing records (who borrowed which book, when it is due,
-- and when it was returned). A record with returned_at = NULL is a book still on loan;
-- it is "Overdue" once due_date has passed. Recording a loan takes one copy off the
-- shelf (available_copies - 1); recording the return puts it back (+ 1).
-- ---------------------------------------------------------------------
CREATE TABLE transactions (
    transaction_id INT AUTO_INCREMENT PRIMARY KEY,
    book_id        INT NOT NULL,
    user_id        INT NOT NULL,                   -- the student who borrowed the book
    issued_by      INT NULL,                       -- staff member who recorded the loan
    borrowed_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    due_date       DATE NOT NULL,
    returned_at    DATETIME NULL,                  -- NULL = not returned yet
    received_by    INT NULL,                       -- staff member who recorded the return
    INDEX idx_open_loans (returned_at, due_date),
    FOREIGN KEY (book_id)     REFERENCES books(book_id) ON DELETE CASCADE,
    FOREIGN KEY (user_id)     REFERENCES users(user_id) ON DELETE CASCADE,
    FOREIGN KEY (issued_by)   REFERENCES users(user_id) ON DELETE SET NULL,
    FOREIGN KEY (received_by) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=1001;

-- ---------------------------------------------------------------------
-- Settings table: system settings managed by the administrator
--   token_lifetime_hours - how long a login stays valid (1-168)
--   portal_notice        - announcement shown on the Student Portal ('' = none)
--   loan_period_days     - default number of days a student may keep a borrowed book (1-90)
-- ---------------------------------------------------------------------
CREATE TABLE settings (
    setting_key   VARCHAR(50)  PRIMARY KEY,
    setting_value VARCHAR(255) NOT NULL DEFAULT '',
    updated_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT INTO settings (setting_key, setting_value) VALUES
('token_lifetime_hours', '8'),
('portal_notice',        ''),
('loan_period_days',     '7');

-- ---------------------------------------------------------------------
-- Sample accounts
--   student@library.local    / student123    (Student)
--   librarian@library.local  / librarian123  (Librarian)
--   admin@library.local      / admin123      (Administrator)
-- ---------------------------------------------------------------------
INSERT INTO users (full_name, email, password, role) VALUES
('Juan Dela Cruz',   'student@library.local',   '$2y$10$DtyPnx63YKm0mIBwURGE8uh1ax8DdgrzRVGNtqPU3XBMcXu3VmJfC', 'student'),
('Maria Santos',     'librarian@library.local', '$2y$10$7HKzkvoy4ihvMMa/8/UXhethaFF3V8vxxhNcJfq1goBGn7Ub9AEPS', 'librarian'),
('System Administrator', 'admin@library.local', '$2y$10$7rlqUEUzQlncMkcLGH24qOl4g7oyDnstOzuy1aeukHzSt6d4dwOY.', 'administrator');

-- ---------------------------------------------------------------------
-- Sample books (book_id starts at 101)
-- ---------------------------------------------------------------------
INSERT INTO books (title, author, category, total_copies, available_copies) VALUES
('Introduction to Programming',              'John Smith',        'Computer Science',       5, 3),  -- 101
('Database System Concepts',                 'Abraham Silberschatz', 'Computer Science',    4, 2),  -- 102
('Computer Networking: A Top-Down Approach', 'James Kurose',      'Networking',             3, 0),  -- 103 (unavailable)
('Systems Analysis and Design',              'Alan Dennis',       'Information Systems',    6, 4),  -- 104
('Software Engineering',                     'Ian Sommerville',   'Computer Science',       4, 1),  -- 105
('Web Development with PHP and MySQL',       'Luke Welling',      'Web Development',        5, 5),  -- 106
('Operating System Concepts',                'Abraham Silberschatz', 'Computer Science',    3, 0),  -- 107 (unavailable)
('Discrete Mathematics and Its Applications', 'Kenneth Rosen',    'Mathematics',            4, 3),  -- 108
('Enterprise Integration Patterns',          'Gregor Hohpe',      'Systems Integration',    2, 1),  -- 109
('RESTful Web APIs',                         'Leonard Richardson', 'Web Development',       3, 2),  -- 110
('Philippine History and Government',        'Teodoro Agoncillo', 'Social Science',         5, 4),  -- 111
('Technical Writing for IT Professionals',   'Ana Reyes',         'Communication',          2, 2);  -- 112

-- ---------------------------------------------------------------------
-- Sample borrowing records (transaction_id starts at 1001; dates are relative to the
-- import date). Juan Dela Cruz (user 1) has one book on loan, one overdue book and
-- one returned book; Maria Santos (user 2) recorded them.
-- ---------------------------------------------------------------------
INSERT INTO transactions (book_id, user_id, issued_by, borrowed_at, due_date, returned_at, received_by) VALUES
(101, 1, 2, NOW() - INTERVAL 2 DAY,  CURDATE() + INTERVAL 5 DAY, NULL, NULL),                               -- 1001 on loan
(105, 1, 2, NOW() - INTERVAL 10 DAY, CURDATE() - INTERVAL 3 DAY, NULL, NULL),                               -- 1002 overdue
(106, 1, 2, NOW() - INTERVAL 20 DAY, CURDATE() - INTERVAL 13 DAY, NOW() - INTERVAL 14 DAY, 2);             -- 1003 returned
