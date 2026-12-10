<?php
/** Adds the file's modification time to its URL so browsers always load the newest version. */
$asset = fn(string $file): string => $file . '?v=' . filemtime(__DIR__ . '/' . $file);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Library Management System - Inventory</title>
  <script>
    // Not logged in? Go to the login page first.
    try { if (!sessionStorage.getItem('librarian_token') || !sessionStorage.getItem('librarian_user')) location.replace('index.php'); } catch (e) {}
    // Apply the saved light/dark theme before the page is drawn.
    try { document.documentElement.setAttribute('data-bs-theme', localStorage.getItem('library-theme') || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light')); } catch (e) {}
  </script>
  <!-- Bootstrap 5.3.3 + Bootstrap Icons (CDN); preconnect starts the connection to the CDN early -->
  <link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"
        integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="<?= $asset('style.css') ?>" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" defer
          integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
  <script src="<?= $asset('script.js') ?>" defer></script>
</head>
<body class="app-librarian" data-page="inventory">
  <nav class="navbar navbar-dark app-navbar sticky-top">
    <div class="container">
      <a class="navbar-brand" href="../">
        <span class="brand-mark"><i class="bi bi-building"></i></span>
        <span>Library Management <span class="brand-sub d-none d-sm-inline">&middot; Staff</span></span>
      </a>
      <div class="d-flex align-items-center gap-2">
        <div id="userInfo" class="user-chip text-white small">
          <span id="userAvatar" class="avatar" aria-hidden="true"></span>
          <span id="userName" class="d-none d-md-inline"></span>
          <button id="logoutBtn" class="btn btn-sm btn-light rounded-pill px-3">
            <i class="bi bi-box-arrow-right"></i><span class="d-none d-sm-inline ms-1">Log out</span>
          </button>
        </div>
        <button type="button" class="btn btn-icon btn-outline-light" data-theme-toggle></button>
      </div>
    </div>
  </nav>

  <main class="container py-4">
    <!-- Tabs: Users and Settings are shown to administrators only (the API enforces this too) -->
    <ul class="nav app-tabs mb-4" role="tablist">
      <li class="nav-item" role="presentation">
        <button class="nav-link active" id="inventoryTabBtn" data-bs-toggle="tab" data-bs-target="#tabInventory" type="button" role="tab" aria-controls="tabInventory" aria-selected="true">
          <i class="bi bi-journals"></i> Book Inventory
        </button>
      </li>
      <li class="nav-item" role="presentation">
        <button class="nav-link" id="transactionsTabBtn" data-bs-toggle="tab" data-bs-target="#tabTransactions" type="button" role="tab" aria-controls="tabTransactions" aria-selected="false">
          <i class="bi bi-arrow-left-right"></i> Transactions <span id="overdueTabBadge" class="tab-count" hidden></span>
        </button>
      </li>
      <li class="nav-item admin-only" role="presentation" hidden>
        <button class="nav-link" id="usersTabBtn" data-bs-toggle="tab" data-bs-target="#tabUsers" type="button" role="tab" aria-controls="tabUsers" aria-selected="false">
          <i class="bi bi-people"></i> Users <span class="admin-tag">Admin</span>
        </button>
      </li>
      <li class="nav-item admin-only" role="presentation" hidden>
        <button class="nav-link" id="settingsTabBtn" data-bs-toggle="tab" data-bs-target="#tabSettings" type="button" role="tab" aria-controls="tabSettings" aria-selected="false">
          <i class="bi bi-gear"></i> Settings <span class="admin-tag">Admin</span>
        </button>
      </li>
    </ul>

    <div class="tab-content">
      <!-- ================= Book Inventory ================= -->
      <section class="tab-pane fade show active" id="tabInventory" role="tabpanel" aria-labelledby="inventoryTabBtn" tabindex="0">
        <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
          <div>
            <h1 class="h3 page-title mb-0">Book Inventory</h1>
            <div class="small text-body-secondary">Changes are saved through the REST API and appear in the Student Portal right away.</div>
          </div>
          <button id="addBookBtn" class="btn btn-accent"><i class="bi bi-plus-lg"></i> Add Book</button>
        </div>

        <div class="row g-3 mb-4">
          <div class="col-md-3 col-6"><div class="card stat-card h-100"><div class="card-body">
            <div class="stat-icon"><i class="bi bi-journals"></i></div>
            <div><div class="value" id="statTitles">0</div><div class="label">Titles</div></div>
          </div></div></div>
          <div class="col-md-3 col-6"><div class="card stat-card h-100"><div class="card-body">
            <div class="stat-icon info"><i class="bi bi-stack"></i></div>
            <div><div class="value" id="statTotal">0</div><div class="label">Total copies</div></div>
          </div></div></div>
          <div class="col-md-3 col-6"><div class="card stat-card h-100"><div class="card-body">
            <div class="stat-icon success"><i class="bi bi-check2-circle"></i></div>
            <div><div class="value text-success" id="statAvailable">0</div><div class="label">Available copies</div></div>
          </div></div></div>
          <div class="col-md-3 col-6"><div class="card stat-card h-100"><div class="card-body">
            <div class="stat-icon danger"><i class="bi bi-exclamation-octagon"></i></div>
            <div><div class="value text-danger" id="statUnavailable">0</div><div class="label">Unavailable titles</div></div>
          </div></div></div>
        </div>

        <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3">
          <div id="statusFilter" class="btn-group btn-group-sm" role="group" aria-label="Filter by status">
            <button type="button" class="btn btn-outline-secondary active" data-filter="all" aria-pressed="true">All</button>
            <button type="button" class="btn btn-outline-secondary" data-filter="available" aria-pressed="false">Available</button>
            <button type="button" class="btn btn-outline-secondary" data-filter="unavailable" aria-pressed="false">Unavailable</button>
            <button type="button" class="btn btn-outline-secondary" data-filter="low" aria-pressed="false">Low stock</button>
          </div>
          <form id="searchForm" class="d-flex gap-2" role="search">
            <div class="input-group input-group-sm">
              <span class="input-group-text"><i class="bi bi-search"></i></span>
              <input id="searchInput" type="search" class="form-control" placeholder="Filter by title or author" aria-label="Filter by title or author">
            </div>
            <button class="btn btn-sm btn-accent" type="submit">Search</button>
            <button id="refreshBtn" class="btn btn-sm btn-outline-secondary" type="button" title="Reload inventory" aria-label="Reload inventory">
              <i class="bi bi-arrow-clockwise"></i>
            </button>
          </form>
        </div>

        <div id="inventoryAlert"></div>

        <div class="card inventory-card">
          <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 inventory-table">
              <thead>
                <tr>
                  <th class="ps-3">ID</th><th>Book</th><th>Category</th><th>Stock</th>
                  <th>Available</th><th>Status</th><th class="pe-3 text-end">Actions</th>
                </tr>
              </thead>
              <tbody id="inventoryBody"></tbody>
            </table>
          </div>
        </div>
        <p class="small text-body-secondary mt-2 mb-0">
          <i class="bi bi-info-circle"></i> Use <i class="bi bi-dash-lg"></i>/<i class="bi bi-plus-lg"></i> or type a number, then press <kbd>Enter</kbd> or <strong>Save</strong>.
          Use <i class="bi bi-pencil"></i> to edit a book's title, author, category or total copies.
        </p>
      </section>

      <!-- ================= Transactions: borrowing records ================= -->
      <section class="tab-pane fade" id="tabTransactions" role="tabpanel" aria-labelledby="transactionsTabBtn" tabindex="0">
        <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
          <div>
            <h1 class="h3 page-title mb-0">Borrowing Records</h1>
            <div class="small text-body-secondary">Record loans and returns. Each one updates the book's available copies right away.</div>
          </div>
          <button id="newLoanBtn" class="btn btn-accent"><i class="bi bi-box-arrow-up-right"></i> New Loan</button>
        </div>

        <div class="row g-3 mb-4">
          <div class="col-md-4 col-12"><div class="card stat-card h-100"><div class="card-body">
            <div class="stat-icon info"><i class="bi bi-book-half"></i></div>
            <div><div class="value" id="statOnLoan">0</div><div class="label">On loan (not yet due)</div></div>
          </div></div></div>
          <div class="col-md-4 col-6"><div class="card stat-card h-100"><div class="card-body">
            <div class="stat-icon danger"><i class="bi bi-alarm"></i></div>
            <div><div class="value text-danger" id="statOverdue">0</div><div class="label">Overdue</div></div>
          </div></div></div>
          <div class="col-md-4 col-6"><div class="card stat-card h-100"><div class="card-body">
            <div class="stat-icon success"><i class="bi bi-box-arrow-in-down-left"></i></div>
            <div><div class="value text-success" id="statReturned">0</div><div class="label">Returned</div></div>
          </div></div></div>
        </div>

        <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3">
          <div id="loanFilter" class="btn-group btn-group-sm" role="group" aria-label="Filter by loan status">
            <button type="button" class="btn btn-outline-secondary active" data-status="active" aria-pressed="true">On loan</button>
            <button type="button" class="btn btn-outline-secondary" data-status="overdue" aria-pressed="false">Overdue</button>
            <button type="button" class="btn btn-outline-secondary" data-status="returned" aria-pressed="false">Returned</button>
            <button type="button" class="btn btn-outline-secondary" data-status="all" aria-pressed="false">All</button>
          </div>
          <form id="loanSearchForm" class="d-flex gap-2" role="search">
            <div class="input-group input-group-sm">
              <span class="input-group-text"><i class="bi bi-search"></i></span>
              <input id="loanSearch" type="search" class="form-control" placeholder="Book, student name or email" aria-label="Filter by book, student name or email">
            </div>
            <button class="btn btn-sm btn-accent" type="submit">Search</button>
            <button id="loanRefreshBtn" class="btn btn-sm btn-outline-secondary" type="button" title="Reload borrowing records" aria-label="Reload borrowing records">
              <i class="bi bi-arrow-clockwise"></i>
            </button>
          </form>
        </div>

        <div id="loansAlert"></div>

        <div class="card inventory-card">
          <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 inventory-table">
              <thead>
                <tr>
                  <th class="ps-3">ID</th><th>Book</th><th>Borrower</th><th>Borrowed</th>
                  <th>Due</th><th>Status</th><th class="pe-3 text-end">Actions</th>
                </tr>
              </thead>
              <tbody id="loansBody"></tbody>
            </table>
          </div>
        </div>
      </section>

      <!-- ================= Users (administrator) ================= -->
      <section class="tab-pane fade" id="tabUsers" role="tabpanel" aria-labelledby="usersTabBtn" tabindex="0">
        <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
          <div>
            <h1 class="h3 page-title mb-0">User Accounts</h1>
            <div class="small text-body-secondary">Create accounts, change roles (permissions) and reset passwords.</div>
          </div>
          <button id="addUserBtn" class="btn btn-accent"><i class="bi bi-person-plus"></i> Add User</button>
        </div>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
          <div id="roleCounts" class="d-flex flex-wrap gap-3 role-count"></div>
          <div class="input-group input-group-sm" style="max-width: 280px">
            <span class="input-group-text"><i class="bi bi-search"></i></span>
            <input id="userSearch" type="search" class="form-control" placeholder="Filter by name or email" aria-label="Filter users by name or email">
          </div>
        </div>
        <div id="usersAlert"></div>
        <div class="card inventory-card">
          <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 inventory-table">
              <thead>
                <tr><th class="ps-3">ID</th><th>Name</th><th>Email</th><th>Role</th><th class="pe-3 text-end">Actions</th></tr>
              </thead>
              <tbody id="usersBody"></tbody>
            </table>
          </div>
        </div>
      </section>

      <!-- ================= Settings (administrator) ================= -->
      <section class="tab-pane fade" id="tabSettings" role="tabpanel" aria-labelledby="settingsTabBtn" tabindex="0">
        <div class="mb-3">
          <h1 class="h3 page-title mb-0">System Settings</h1>
          <div class="small text-body-secondary">Settings apply to both the Student Portal and the Library Management System.</div>
        </div>
        <div id="settingsAlert"></div>
        <div class="card settings-card" style="max-width: 720px">
          <div class="card-body">
            <form id="settingsForm" novalidate>
              <div class="mb-4">
                <label for="tokenHours" class="form-label">Login session length (hours)</label>
                <input id="tokenHours" type="number" min="1" max="168" step="1" class="form-control" style="max-width: 160px" required>
                <div class="form-hint">How long a login stays valid before the user must log in again (1&ndash;168 hours). Applies to new logins.</div>
              </div>
              <div class="mb-4">
                <label for="loanDays" class="form-label">Loan period (days)</label>
                <input id="loanDays" type="number" min="1" max="90" step="1" class="form-control" style="max-width: 160px" required>
                <div class="form-hint">The default due date of a new loan, counted from the day it is recorded (1&ndash;90 days).</div>
              </div>
              <div class="mb-3">
                <label for="portalNotice" class="form-label">Student Portal notice</label>
                <textarea id="portalNotice" class="form-control" rows="3" maxlength="255" placeholder="e.g. The library closes at 3:00 PM on Friday."></textarea>
                <div class="d-flex justify-content-between form-hint">
                  <span>Shown at the top of the Student Portal catalog. Leave empty to hide it.</span>
                  <span id="noticeCount">0 / 255</span>
                </div>
              </div>
              <div class="mb-4">
                <div class="toolbar-label mb-2">Preview</div>
                <div id="noticePreview" class="notice-preview">
                  <i class="bi bi-megaphone-fill" aria-hidden="true"></i><div id="noticePreviewText"></div>
                </div>
              </div>
              <button id="saveSettingsBtn" type="submit" class="btn btn-accent"><i class="bi bi-check2"></i> Save Settings</button>
            </form>
          </div>
        </div>
      </section>
    </div>
  </main>

  <!-- ============ Add / edit book modal ============ -->
  <div class="modal fade" id="bookFormModal" tabindex="-1" aria-labelledby="bookFormTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <form id="bookForm" class="modal-content" novalidate>
        <div class="modal-header">
          <h2 class="modal-title h5" id="bookFormTitle">Add Book</h2>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <div id="bookFormAlert"></div>
          <div class="mb-3">
            <label for="bookTitle" class="form-label">Title</label>
            <input id="bookTitle" class="form-control" maxlength="255" required>
          </div>
          <div class="mb-3">
            <label for="bookAuthor" class="form-label">Author</label>
            <input id="bookAuthor" class="form-control" maxlength="100" required>
          </div>
          <div class="mb-3">
            <label for="bookCategory" class="form-label">Category</label>
            <input id="bookCategory" class="form-control" maxlength="100" list="categoryOptions" required>
            <datalist id="categoryOptions"></datalist>
            <div class="form-hint">Pick an existing category or type a new one.</div>
          </div>
          <div class="row g-3">
            <div class="col-6">
              <label for="bookTotal" class="form-label">Total copies</label>
              <input id="bookTotal" type="number" min="0" max="9999" step="1" class="form-control" required>
            </div>
            <div class="col-6">
              <label for="bookAvailable" class="form-label">Available copies</label>
              <input id="bookAvailable" type="number" min="0" step="1" class="form-control">
              <div class="form-hint" id="bookAvailableHint">Leave empty to use the total.</div>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
          <button id="bookFormSubmit" type="submit" class="btn btn-accent"><i class="bi bi-check2"></i> Save Book</button>
        </div>
      </form>
    </div>
  </div>

  <!-- ============ New loan modal ============ -->
  <div class="modal fade" id="loanFormModal" tabindex="-1" aria-labelledby="loanFormTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <form id="loanForm" class="modal-content" novalidate>
        <div class="modal-header">
          <h2 class="modal-title h5" id="loanFormTitle">New Loan</h2>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <div id="loanFormAlert"></div>
          <div class="mb-3">
            <label for="loanBook" class="form-label">Book</label>
            <select id="loanBook" class="form-select" required></select>
            <div class="form-hint">Only books with a copy on the shelf are listed.</div>
          </div>
          <div class="mb-3">
            <label for="loanBorrower" class="form-label">Student's email</label>
            <input id="loanBorrower" type="email" class="form-control" maxlength="100" list="borrowerOptions" required autocomplete="off" placeholder="e.g. student@library.local">
            <datalist id="borrowerOptions"></datalist>
            <div class="form-hint">The student's registered account email.</div>
          </div>
          <div class="mb-1">
            <label for="loanDue" class="form-label">Due date</label>
            <input id="loanDue" type="date" class="form-control" style="max-width: 200px" required>
            <div class="form-hint" id="loanDueHint"></div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
          <button id="loanFormSubmit" type="submit" class="btn btn-accent"><i class="bi bi-check2"></i> Record Loan</button>
        </div>
      </form>
    </div>
  </div>

  <!-- ============ Add / edit user modal ============ -->
  <div class="modal fade" id="userFormModal" tabindex="-1" aria-labelledby="userFormTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <form id="userForm" class="modal-content" novalidate>
        <div class="modal-header">
          <h2 class="modal-title h5" id="userFormTitle">Add User</h2>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <div id="userFormAlert"></div>
          <div class="mb-3">
            <label for="userFullName" class="form-label">Full name</label>
            <input id="userFullName" class="form-control" maxlength="100" required autocomplete="off">
          </div>
          <div class="mb-3">
            <label for="userEmail" class="form-label">Email</label>
            <input id="userEmail" type="email" class="form-control" maxlength="100" required autocomplete="off">
          </div>
          <div class="mb-3">
            <label for="userRole" class="form-label">Role</label>
            <select id="userRole" class="form-select">
              <option value="student">Student &mdash; search books, view information, check availability</option>
              <option value="librarian">Librarian &mdash; view books and update inventory</option>
              <option value="administrator">Administrator &mdash; manage users, permissions and settings</option>
            </select>
            <div class="form-hint" id="userRoleHint" hidden>You cannot remove your own administrator role.</div>
          </div>
          <div class="mb-1">
            <label for="userPassword" class="form-label" id="userPasswordLabel">Password</label>
            <input id="userPassword" type="password" class="form-control" minlength="8" maxlength="72" autocomplete="new-password">
            <div class="form-hint" id="userPasswordHint">At least 8 characters.</div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
          <button id="userFormSubmit" type="submit" class="btn btn-accent"><i class="bi bi-check2"></i> Save User</button>
        </div>
      </form>
    </div>
  </div>

  <!-- ============ Confirmation modal (delete an account, record a return) ============ -->
  <div class="modal fade" id="confirmModal" tabindex="-1" aria-labelledby="confirmTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
      <div class="modal-content">
        <div class="modal-body text-center pt-4">
          <div class="danger-icon" id="confirmIcon"><i class="bi bi-trash3"></i></div>
          <h2 class="h5" id="confirmTitle">Delete user?</h2>
          <p class="text-body-secondary small mb-0" id="confirmText"></p>
        </div>
        <div class="modal-footer justify-content-center border-0 pt-0 pb-4">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="button" class="btn btn-danger" id="confirmBtn">Delete</button>
        </div>
      </div>
    </div>
  </div>
</body>
</html>
