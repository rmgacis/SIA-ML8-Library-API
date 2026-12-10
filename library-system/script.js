/**
 * Library Management System script (used by index.php and inventory.php).
 * Every change goes through the Library REST API, which checks the user's role.
 *   1. REST API client, login session and display helpers
 *   2. Page logic for index.php and inventory.php
 */
/* =====================================================================
   1. REST API client, login session and display helpers
   ===================================================================== */
const API_BASE = '../api/v1';
const $ = (id) => document.getElementById(id);

/** Error thrown for any failed request. `status` is the HTTP status (0 = could not connect). */
class ApiError extends Error {
  constructor(status, message, details = '') {
    super(message);
    this.status = status;
    this.details = details;
  }
}

/**
 * Sends a request to the Library REST API and returns the parsed JSON body.
 * @param {string} path     e.g. '/books?search=java'
 * @param {object} options  { method, body, token }
 */
async function apiRequest(path, { method = 'GET', body = null, token = null } = {}) {
  const headers = { Accept: 'application/json' };
  if (body !== null) headers['Content-Type'] = 'application/json';
  if (token) headers['Authorization'] = 'Bearer ' + token;

  let response;
  try {
    response = await fetch(API_BASE + path, {
      method,
      headers,
      body: body !== null ? JSON.stringify(body) : null,
    });
  } catch (networkError) {
    // fetch() only throws when the server cannot be reached at all (TC-013).
    throw new ApiError(0, 'Unable to connect to the Library API',
      'The library system is currently unavailable. Please check your connection and try again later.');
  }

  let data = null;
  try {
    data = await response.json();
  } catch (_) {
    throw new ApiError(response.status, 'Unexpected response from the server',
      'The library system returned an invalid response.');
  }

  if (!response.ok) {
    const err = (data && data.error) || {};
    throw new ApiError(response.status, err.message || 'Request failed', err.details || '');
  }
  return data;
}

/** Stores the login session separately per application (so both can be open in one browser). */
const Session = {
  save(app, loginResult) {
    sessionStorage.setItem(app + '_token', loginResult.token);
    sessionStorage.setItem(app + '_user', JSON.stringify(loginResult.user));
  },
  token(app) { return sessionStorage.getItem(app + '_token'); },
  user(app) {
    try {
      const u = sessionStorage.getItem(app + '_user');
      return u ? JSON.parse(u) : null;
    } catch (_) { return null; }
  },
  clear(app) {
    sessionStorage.removeItem(app + '_token');
    sessionStorage.removeItem(app + '_user');
  },
};

/** Escapes text before inserting it into HTML (prevents script injection). */
function escapeHtml(value) {
  return String(value ?? '').replace(/[&<>"']/g, (c) => (
    { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]
  ));
}

/** Shows a Bootstrap alert inside the given container. type: success | danger | warning | info */
function showAlert(container, type, title, details = '') {
  container.innerHTML =
    `<div class="alert alert-${type} alert-dismissible fade show" role="alert">
       <strong>${escapeHtml(title)}</strong>${details ? ' &mdash; ' + escapeHtml(details) : ''}
       <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
     </div>`;
}

function statusBadge(status) {
  const available = status === 'Available';
  const cls = available ? 'text-bg-success' : 'text-bg-danger';
  const icon = available ? 'bi-check-circle-fill' : 'bi-x-circle-fill';
  return `<span class="badge rounded-pill status-badge ${cls}"><i class="bi ${icon}" aria-hidden="true"></i>${escapeHtml(status)}</span>`;
}

/** Login form extras: demo-account buttons fill in the form, and the eye button shows/hides the password. */
function initLoginHelpers() {
  document.querySelectorAll('.demo-fill').forEach((btn) => {
    btn.addEventListener('click', () => {
      $('email').value = btn.dataset.email;
      $('password').value = btn.dataset.password;
      $('loginBtn').focus();
    });
  });
  const toggle = $('togglePassword');
  if (toggle) {
    toggle.addEventListener('click', () => {
      const input = $('password');
      const show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      toggle.innerHTML = `<i class="bi ${show ? 'bi-eye-slash' : 'bi-eye'}"></i>`;
      toggle.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    });
  }
}

/** Initials for an avatar circle, e.g. "Juan Dela Cruz" -> "JC". */
function initials(name) {
  const parts = String(name ?? '').trim().split(/\s+/).filter(Boolean);
  if (parts.length === 0) return '?';
  return (parts[0][0] + (parts.length > 1 ? parts[parts.length - 1][0] : '')).toUpperCase();
}

/**
 * A colour (hue 0-359) per category. Each new category takes the next colour from a palette of
 * clearly different hues, so no two categories look alike (up to 12); the page's first load is the
 * full catalog, so every category keeps the same colour for the whole visit.
 */
const CATEGORY_PALETTE = [352, 205, 140, 36, 265, 180, 320, 52, 222, 18, 165, 290];
const categoryHues = new Map();
function categoryHue(category) {
  const key = String(category ?? '');
  if (!categoryHues.has(key)) {
    let hue;
    if (categoryHues.size < CATEGORY_PALETTE.length) {
      hue = CATEGORY_PALETTE[categoryHues.size];
    } else {   // more categories than palette colours: fall back to a hash of the name
      let hash = 0;
      for (const ch of key) hash = (hash * 31 + ch.charCodeAt(0)) >>> 0;
      hue = hash % 360;
    }
    categoryHues.set(key, hue);
  }
  return categoryHues.get(key);
}

/** A Bootstrap Icons class that fits the category name. */
function categoryIcon(category) {
  const c = String(category ?? '').toLowerCase();
  const map = [
    ['network', 'bi-diagram-3'], ['web', 'bi-globe2'], ['computer', 'bi-cpu'],
    ['information', 'bi-kanban'], ['integration', 'bi-plug'], ['math', 'bi-calculator'],
    ['history', 'bi-bank'], ['social', 'bi-bank'], ['communication', 'bi-pen'], ['writing', 'bi-pen'],
    ['science', 'bi-lightbulb'],
  ];
  const hit = map.find(([word]) => c.includes(word));
  return hit ? hit[1] : 'bi-book';
}

/** "2026-12-10 12:53:01" -> "Dec 10, 2026, 12:53 PM" (falls back to the original text). */
function formatDate(value) {
  const d = new Date(String(value ?? '').replace(' ', 'T'));
  return isNaN(d) ? String(value ?? '') : d.toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' });
}

/** A small bar showing available copies out of total copies. */
function availabilityMeter(available, total, extraClass = '') {
  const pct = total > 0 ? Math.round((available / total) * 100) : 0;
  const level = available === 0 ? 'empty' : (pct <= 34 ? 'low' : '');
  return `<div class="meter ${level} ${extraClass}" role="img" aria-label="${available} of ${total} copies available">
            <span style="width:${pct}%"></span></div>`;
}

/* Light / dark theme switch: any button with data-theme-toggle switches it (saved in localStorage).
   The saved theme itself is applied by a small script in each page's <head>, before the page is drawn. */
(function initThemeToggle() {
  const root = document.documentElement;
  function apply(theme) {
    root.setAttribute('data-bs-theme', theme);
    document.querySelectorAll('[data-theme-toggle]').forEach((btn) => {
      const dark = theme === 'dark';
      btn.innerHTML = `<i class="bi ${dark ? 'bi-sun' : 'bi-moon-stars'}"></i>`;
      btn.setAttribute('aria-label', dark ? 'Switch to light mode' : 'Switch to dark mode');
      btn.title = btn.getAttribute('aria-label');
    });
  }
  apply(root.getAttribute('data-bs-theme') || 'light');
  document.querySelectorAll('[data-theme-toggle]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const next = root.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
      apply(next);
      try { localStorage.setItem('library-theme', next); } catch (_) { /* ignore */ }
    });
  });
})();

/* =====================================================================
   2. Library Management System pages
   index.php     - staff log in (librarians and administrators only, FR-09)
   inventory.php - Book Inventory (FR-06): update copies, add and edit books
                   Transactions: borrowing records (record loans and returns)
                   Users and Settings tabs for administrators (paper Section F)
   The page is chosen by <body data-page="...">.
   ===================================================================== */
const APP = 'librarian';
const PAGE = document.body.dataset.page;
const STAFF_ROLES = ['librarian', 'administrator'];

/** Turns a typed value into a number when it is a whole number; anything else is sent as typed
 *  so the API can validate it and explain the problem. '' becomes null. */
function numberOrRaw(raw) {
  raw = String(raw ?? '').trim();
  if (raw === '') return null;
  return /^-?\d+$/.test(raw) ? Number(raw) : raw;
}

/* ---------- index.php: staff login ---------- */
if (PAGE === 'login') {
  initLoginHelpers();

  if (new URLSearchParams(location.search).has('expired')) {
    showAlert($('loginAlert'), 'warning', 'Session expired', 'Please log in again.');
  }

  $('loginForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const email = $('email').value.trim();
    const password = $('password').value;
    $('loginAlert').innerHTML = '';
    if (!email || !password) {
      showAlert($('loginAlert'), 'warning', 'Missing information', 'Please enter your email and password.');
      return;
    }

    $('loginBtn').disabled = true;
    try {
      const result = await apiRequest('/login', { method: 'POST', body: { email, password } });
      if (!STAFF_ROLES.includes(result.user.role)) {
        // Friendly message for students. The API enforces the same rule with HTTP 403.
        await apiRequest('/logout', { method: 'POST', token: result.token }).catch(() => {});
        showAlert($('loginAlert'), 'danger', 'Access denied',
          'The Library Management System is restricted to authorized library personnel.');
        $('loginBtn').disabled = false;
        return;
      }
      Session.save(APP, result);
      location.href = 'inventory.php';
    } catch (err) {
      showAlert($('loginAlert'), 'danger', err.status === 401 ? 'Login failed' : err.message, err.details);
      $('loginBtn').disabled = false;
    }
  });
}

/* ---------- inventory.php ---------- */
if (PAGE === 'inventory') {
  let me = Session.user(APP);
  const isAdmin = !!me && me.role === 'administrator';

  if (!me || !Session.token(APP)) {
    location.replace('index.php');
  } else {
    showUser();
    // Users and Settings tabs are for administrators only (the API checks this too).
    document.querySelectorAll('.admin-only').forEach((el) => { el.hidden = !isAdmin; });
  }

  function showUser() {
    $('userName').textContent = me.full_name + ' (' + me.role + ')';
    $('userAvatar').textContent = initials(me.full_name);
    $('userInfo').title = me.full_name + ' (' + me.role + ')';
  }

  /** If the token is rejected (expired / logged out), return to the login page. */
  function handleAuthError(err) {
    if (err.status === 401) {
      Session.clear(APP);
      location.href = 'index.php?expired=1';
      return true;
    }
    return false;
  }

  /** Error alert text, with the HTTP status when there is one. */
  function showError(container, err) {
    showAlert(container, 'danger', `${err.message}${err.status ? ' (HTTP ' + err.status + ')' : ''}`, err.details);
  }

  $('logoutBtn').addEventListener('click', async () => {
    try { await apiRequest('/logout', { method: 'POST', token: Session.token(APP) }); } catch (_) { /* ignore */ }
    Session.clear(APP);
    location.href = 'index.php';
  });

  /* ---------- Confirmation dialog (delete an account, record a return) ---------- */
  const confirmModal = new bootstrap.Modal($('confirmModal'));
  let confirmAction = null;   // the async function to run when the user confirms

  /** Asks before doing something that cannot be undone. tone: 'danger' (red) or 'success' (green). */
  function askConfirm({ title, text, icon, button, tone = 'danger', onConfirm }) {
    confirmAction = onConfirm;
    $('confirmTitle').textContent = title;
    $('confirmText').textContent = text;
    $('confirmIcon').className = 'danger-icon' + (tone === 'success' ? ' success' : '');
    $('confirmIcon').innerHTML = `<i class="bi ${icon}"></i>`;
    $('confirmBtn').className = 'btn ' + (tone === 'success' ? 'btn-success' : 'btn-danger');
    $('confirmBtn').textContent = button;
    confirmModal.show();
  }

  $('confirmBtn').addEventListener('click', async () => {
    if (!confirmAction) return;
    const action = confirmAction;
    confirmAction = null;
    $('confirmBtn').disabled = true;
    try {
      await action();
    } finally {
      confirmModal.hide();
      $('confirmBtn').disabled = false;
    }
  });
  $('confirmModal').addEventListener('hidden.bs.modal', () => { confirmAction = null; });

  /* =================== Book Inventory (FR-06) =================== */
  let books = [];          // the rows returned by the API, kept so stats can be updated without a reload
  let statusFilter = 'all';
  let loadRequestId = 0;   // only the latest search may update the table
  const knownCategories = new Set();

  async function loadInventory() {
    const requestId = ++loadRequestId;
    const search = $('searchInput').value.trim();
    const query = search ? '?search=' + encodeURIComponent(search) : '';
    if (books.length === 0) {
      $('inventoryBody').innerHTML =
        '<tr><td colspan="7" class="text-center text-body-secondary py-4"><span class="spinner-border spinner-border-sm me-2"></span>Loading inventory…</td></tr>';
    }
    try {
      const data = await apiRequest('/books' + query, { token: Session.token(APP) });
      if (requestId !== loadRequestId) return;
      $('inventoryAlert').innerHTML = '';
      books = data.books;
      books.forEach((b) => knownCategories.add(b.category));
      renderInventory();
    } catch (err) {
      if (requestId !== loadRequestId) return;
      if (handleAuthError(err)) return;
      books = [];
      renderStats();
      $('inventoryBody').innerHTML = '';
      showError($('inventoryAlert'), err);
    }
  }

  function renderStats() {
    $('statTitles').textContent = books.length;
    $('statTotal').textContent = books.reduce((s, b) => s + b.total_copies, 0);
    $('statAvailable').textContent = books.reduce((s, b) => s + b.available_copies, 0);
    $('statUnavailable').textContent = books.filter((b) => b.available_copies === 0).length;
  }

  const isLowStock = (b) => b.available_copies > 0 && b.available_copies / b.total_copies <= 1 / 3;

  function matchesFilter(b) {
    if (statusFilter === 'available') return b.available_copies > 0;
    if (statusFilter === 'unavailable') return b.available_copies === 0;
    if (statusFilter === 'low') return isLowStock(b);
    return true;
  }

  function rowHtml(b) {
    const hue = categoryHue(b.category);
    return `
      <tr data-id="${b.book_id}" class="${b.available_copies === 0 ? 'is-unavailable' : ''}">
        <td class="ps-3 id-cell">#${b.book_id}</td>
        <td>
          <div class="book-title">${escapeHtml(b.title)}</div>
          <div class="book-author">${escapeHtml(b.author)}</div>
        </td>
        <td><span class="cat-pill" style="--hue:${hue}"><span class="dot"></span>${escapeHtml(b.category)}</span></td>
        <td class="stock-cell">
          ${availabilityMeter(b.available_copies, b.total_copies)}
          <span class="copies">${b.available_copies} of ${b.total_copies}</span>
        </td>
        <td>
          <div class="stepper">
            <button type="button" class="step-btn" data-step="-1" aria-label="One fewer copy"><i class="bi bi-dash-lg"></i></button>
            <input type="number" step="1" value="${b.available_copies}" aria-label="Available copies for ${escapeHtml(b.title)}">
            <button type="button" class="step-btn" data-step="1" aria-label="One more copy"><i class="bi bi-plus-lg"></i></button>
          </div>
        </td>
        <td class="status-cell">${statusBadge(b.status)}</td>
        <td class="pe-3 text-end text-nowrap">
          <button class="btn btn-sm btn-outline-secondary edit-btn" title="Edit book" aria-label="Edit ${escapeHtml(b.title)}"><i class="bi bi-pencil"></i></button>
          <button class="btn btn-sm btn-accent update-btn"><i class="bi bi-check2"></i> Save</button>
        </td>
      </tr>`;
  }

  function renderInventory() {
    renderStats();
    const shown = books.filter(matchesFilter);

    if (shown.length === 0) {
      const msg = books.length === 0 ? 'No books found.' : 'No books match this status filter.';
      $('inventoryBody').innerHTML =
        `<tr><td colspan="7" class="text-center text-body-secondary py-5"><i class="bi bi-inbox d-block fs-3 mb-1"></i>${msg}</td></tr>`;
      return;
    }
    $('inventoryBody').innerHTML = shown.map(rowHtml).join('');
  }

  const findBook = (id) => books.find((b) => String(b.book_id) === String(id));

  /** Highlights a row whose input differs from the saved value. */
  function markDirty(row) {
    const book = findBook(row.dataset.id);
    const value = row.querySelector('input').value.trim();
    row.classList.toggle('is-dirty', !!book && value !== String(book.available_copies));
  }

  // One delegated listener set for the whole table.
  $('inventoryBody').addEventListener('click', (e) => {
    const row = e.target.closest('tr[data-id]');
    if (!row) return;
    if (e.target.closest('.update-btn')) { updateRow(row); return; }
    if (e.target.closest('.edit-btn')) { openBookForm(findBook(row.dataset.id)); return; }

    const step = e.target.closest('.step-btn');
    if (step) {
      const book = findBook(row.dataset.id);
      const input = row.querySelector('input');
      const current = parseInt(input.value, 10);
      const next = (isNaN(current) ? (book ? book.available_copies : 0) : current) + Number(step.dataset.step);
      input.value = Math.max(0, book ? Math.min(book.total_copies, next) : next);
      markDirty(row);
    }
  });
  $('inventoryBody').addEventListener('input', (e) => {
    const row = e.target.closest('tr[data-id]');
    if (row) markDirty(row);
  });
  // Pressing Enter in a row's input also saves it.
  $('inventoryBody').addEventListener('keydown', (e) => {
    if (e.key === 'Enter' && e.target.matches('input')) updateRow(e.target.closest('tr'));
  });

  $('statusFilter').addEventListener('click', (e) => {
    const btn = e.target.closest('[data-filter]');
    if (!btn) return;
    statusFilter = btn.dataset.filter;
    $('statusFilter').querySelectorAll('[data-filter]').forEach((b) => {
      const on = b === btn;
      b.classList.toggle('active', on);
      b.setAttribute('aria-pressed', on);
    });
    renderInventory();
  });

  /** PUT /books/{id}/availability for one row. */
  async function updateRow(row) {
    const id = row.dataset.id;
    const raw = row.querySelector('input').value.trim();
    const btn = row.querySelector('.update-btn');
    $('inventoryAlert').innerHTML = '';

    if (btn.disabled) return;   // an update for this row is already in progress

    // The value is sent as typed; the API validates it (whole number, not negative, not above total).
    btn.disabled = true;
    try {
      const result = await apiRequest('/books/' + id + '/availability', {
        method: 'PUT',
        body: { available_copies: numberOrRaw(raw) },
        token: Session.token(APP),
      });
      showAlert($('inventoryAlert'), 'success', result.message,
        `Book #${result.book_id} now has ${result.available_copies} available cop${result.available_copies === 1 ? 'y' : 'ies'} (${result.status}).`);

      // Update just this row and the stats from the response (no need to reload the whole table).
      const book = books.find((b) => b.book_id === result.book_id);
      if (book) {
        Object.assign(book, { available_copies: result.available_copies, status: result.status, updated_at: result.updated_at });
        row.outerHTML = rowHtml(book);
      }
      renderStats();
    } catch (err) {
      if (handleAuthError(err)) return;
      showError($('inventoryAlert'), err);
    } finally {
      btn.disabled = false;
    }
  }

  $('searchForm').addEventListener('submit', (e) => { e.preventDefault(); loadInventory(); });
  $('refreshBtn').addEventListener('click', loadInventory);

  /* ---------- Add / edit book: POST /books, PUT /books/{id} ---------- */
  const bookFormModal = new bootstrap.Modal($('bookFormModal'));
  let editingBookId = null;   // null = adding a new book

  function openBookForm(book = null) {
    editingBookId = book ? book.book_id : null;
    $('bookFormAlert').innerHTML = '';
    $('bookFormTitle').textContent = book ? `Edit Book #${book.book_id}` : 'Add Book';
    $('bookTitle').value = book ? book.title : '';
    $('bookAuthor').value = book ? book.author : '';
    $('bookCategory').value = book ? book.category : '';
    $('bookTotal').value = book ? book.total_copies : '';
    $('bookAvailable').value = book ? book.available_copies : '';
    $('bookAvailableHint').textContent = book ? 'Between 0 and the total copies.' : 'Leave empty to use the total.';
    $('categoryOptions').innerHTML = [...knownCategories].sort()
      .map((c) => `<option value="${escapeHtml(c)}"></option>`).join('');
    bookFormModal.show();
  }
  $('bookFormModal').addEventListener('shown.bs.modal', () => $('bookTitle').focus());
  $('addBookBtn').addEventListener('click', () => openBookForm());

  $('bookForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    $('bookFormAlert').innerHTML = '';
    const body = {
      title: $('bookTitle').value,
      author: $('bookAuthor').value,
      category: $('bookCategory').value,
      total_copies: numberOrRaw($('bookTotal').value),
    };
    const available = numberOrRaw($('bookAvailable').value);
    if (available !== null) body.available_copies = available;

    $('bookFormSubmit').disabled = true;
    try {
      const result = await apiRequest(editingBookId ? '/books/' + editingBookId : '/books', {
        method: editingBookId ? 'PUT' : 'POST', body, token: Session.token(APP),
      });
      bookFormModal.hide();
      await loadInventory();
      const b = result.book;
      showAlert($('inventoryAlert'), 'success', result.message,
        `#${b.book_id} "${b.title}" by ${b.author} · ${b.available_copies} of ${b.total_copies} copies available.`);
    } catch (err) {
      if (handleAuthError(err)) return;
      showError($('bookFormAlert'), err);
    } finally {
      $('bookFormSubmit').disabled = false;
    }
  });

  /* =================== Transactions: borrowing records =================== */
  const LOAN_BADGES = {
    Borrowed: { cls: 'text-bg-primary', icon: 'bi-book-half' },
    Overdue:  { cls: 'text-bg-danger',  icon: 'bi-alarm' },
    Returned: { cls: 'text-bg-success', icon: 'bi-check2-circle' },
  };
  let loans = [];
  let loanStatus = 'active';   // the status filter sent to the API
  let loansRequestId = 0;      // only the latest request may update the table
  const knownBorrowers = new Set();

  function loanBadge(status) {
    const info = LOAN_BADGES[status] || { cls: 'text-bg-secondary', icon: 'bi-circle' };
    return `<span class="badge rounded-pill status-badge ${info.cls}"><i class="bi ${info.icon}" aria-hidden="true"></i>${escapeHtml(status)}</span>`;
  }

  /** "2026-12-15" -> "Dec 15, 2026" */
  function formatDay(value) {
    const d = new Date(String(value ?? '') + 'T00:00:00');
    return isNaN(d) ? String(value ?? '') : d.toLocaleDateString(undefined, { dateStyle: 'medium' });
  }

  /** Today's date in this computer's time zone as YYYY-MM-DD, optionally plus some days. */
  function isoDay(plusDays = 0) {
    const d = new Date();
    d.setDate(d.getDate() + plusDays);
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
  }

  /** "due in 5 days" / "due today" / "3 days overdue" under the due date. */
  function dueNote(t) {
    if (t.status === 'Returned') return '';
    if (t.status === 'Overdue') {
      return `<div class="due-note overdue">${t.days_overdue} day${t.days_overdue === 1 ? '' : 's'} overdue</div>`;
    }
    const days = Math.round((new Date(t.due_date + 'T00:00:00') - new Date(isoDay() + 'T00:00:00')) / 86400000);
    if (days <= 0) return '<div class="due-note soon">due today</div>';
    return `<div class="due-note ${days <= 2 ? 'soon' : ''}">due in ${days} day${days === 1 ? '' : 's'}</div>`;
  }

  async function loadLoans() {
    const requestId = ++loansRequestId;
    const params = new URLSearchParams({ status: loanStatus });
    const search = $('loanSearch').value.trim();
    if (search) params.set('search', search);
    if (loans.length === 0) {
      $('loansBody').innerHTML =
        '<tr><td colspan="7" class="text-center text-body-secondary py-4"><span class="spinner-border spinner-border-sm me-2"></span>Loading borrowing records…</td></tr>';
    }
    try {
      const data = await apiRequest('/transactions?' + params, { token: Session.token(APP) });
      if (requestId !== loansRequestId) return;
      loans = data.transactions;
      loans.forEach((t) => knownBorrowers.add(t.borrower_email));
      renderLoanSummary(data.summary);
      renderLoans();
    } catch (err) {
      if (requestId !== loansRequestId) return;
      if (handleAuthError(err)) return;
      loans = [];
      $('loansBody').innerHTML = '';
      showError($('loansAlert'), err);
    }
  }

  function renderLoanSummary(summary) {
    $('statOnLoan').textContent = summary.borrowed;
    $('statOverdue').textContent = summary.overdue;
    $('statReturned').textContent = summary.returned;
    // A red count on the tab, so overdue books are noticed from any tab.
    $('overdueTabBadge').hidden = summary.overdue === 0;
    $('overdueTabBadge').textContent = summary.overdue;
    $('overdueTabBadge').title = `${summary.overdue} overdue`;
  }

  function loanRowHtml(t) {
    const open = t.status !== 'Returned';
    return `
      <tr data-loan-id="${t.transaction_id}" class="${t.status === 'Overdue' ? 'is-unavailable' : ''}">
        <td class="ps-3 id-cell">#${t.transaction_id}</td>
        <td>
          <div class="book-title">${escapeHtml(t.title)}</div>
          <div class="book-author">${escapeHtml(t.author)} &middot; #${t.book_id}</div>
        </td>
        <td>
          <div class="fw-semibold">${escapeHtml(t.borrower_name)}</div>
          <div class="book-author">${escapeHtml(t.borrower_email)}</div>
        </td>
        <td class="small text-nowrap">
          ${escapeHtml(formatDate(t.borrowed_at))}
          ${t.issued_by ? `<div class="book-author">by ${escapeHtml(t.issued_by)}</div>` : ''}
        </td>
        <td class="small text-nowrap">${escapeHtml(formatDay(t.due_date))}${dueNote(t)}</td>
        <td>${loanBadge(t.status)}</td>
        <td class="pe-3 text-end">
          ${open
            ? `<button class="btn btn-sm btn-success return-btn text-nowrap"><i class="bi bi-box-arrow-in-down-left"></i> Return</button>`
            : `<div class="small text-nowrap">${escapeHtml(formatDate(t.returned_at))}</div>
               ${t.received_by ? `<div class="book-author">received by ${escapeHtml(t.received_by)}</div>` : ''}`}
        </td>
      </tr>`;
  }

  function renderLoans() {
    if (loans.length === 0) {
      const searching = $('loanSearch').value.trim() !== '';
      const msg = searching ? 'No borrowing records match this search.' : {
        active: 'No books are on loan right now.',
        overdue: 'No overdue books. Everything is on time.',
        returned: 'No returned books yet.',
        all: 'No borrowing records yet. Use New Loan to record one.',
      }[loanStatus];
      $('loansBody').innerHTML =
        `<tr><td colspan="7" class="text-center text-body-secondary py-5"><i class="bi bi-inbox d-block fs-3 mb-1"></i>${msg}</td></tr>`;
      return;
    }
    $('loansBody').innerHTML = loans.map(loanRowHtml).join('');
  }

  $('loanFilter').addEventListener('click', (e) => {
    const btn = e.target.closest('[data-status]');
    if (!btn) return;
    loanStatus = btn.dataset.status;
    $('loanFilter').querySelectorAll('[data-status]').forEach((b) => {
      const on = b === btn;
      b.classList.toggle('active', on);
      b.setAttribute('aria-pressed', on);
    });
    loadLoans();
  });
  $('loanSearchForm').addEventListener('submit', (e) => { e.preventDefault(); loadLoans(); });
  $('loanRefreshBtn').addEventListener('click', loadLoans);

  /** After a loan or return, show the book's new availability in the inventory without a reload. */
  function patchBook(bookInfo) {
    const book = books.find((b) => b.book_id === bookInfo.book_id);
    if (!book) return;
    Object.assign(book, { available_copies: bookInfo.available_copies, status: bookInfo.status });
    renderInventory();
  }

  /* ---------- Record a return: PUT /transactions/{id}/return (asks first) ---------- */
  $('loansBody').addEventListener('click', (e) => {
    const btn = e.target.closest('.return-btn');
    if (!btn) return;
    const loan = loans.find((t) => String(t.transaction_id) === btn.closest('tr').dataset.loanId);
    if (!loan) return;
    askConfirm({
      title: 'Record this return?',
      text: `"${loan.title}" borrowed by ${loan.borrower_name} goes back on the shelf.` +
        (loan.status === 'Overdue' ? ` It is ${loan.days_overdue} day${loan.days_overdue === 1 ? '' : 's'} overdue.` : ''),
      icon: 'bi-box-arrow-in-down-left',
      button: 'Record Return',
      tone: 'success',
      onConfirm: async () => {
        $('loansAlert').innerHTML = '';
        try {
          const result = await apiRequest(`/transactions/${loan.transaction_id}/return`, { method: 'PUT', token: Session.token(APP) });
          patchBook(result.book);
          await loadLoans();
          const t = result.transaction;
          showAlert($('loansAlert'), 'success', result.message,
            `"${t.title}" from ${t.borrower_name}. ${result.book.available_copies} of ${result.book.total_copies} copies are now on the shelf.`);
        } catch (err) {
          if (handleAuthError(err)) return;
          showError($('loansAlert'), err);
          loadLoans();   // the record may have changed meanwhile (e.g. already returned)
        }
      },
    });
  });

  /* ---------- Record a loan: POST /transactions ---------- */
  const loanFormModal = new bootstrap.Modal($('loanFormModal'));

  async function openLoanForm() {
    $('loanFormAlert').innerHTML = '';
    $('loanBook').innerHTML = '<option value="">Loading books…</option>';
    $('loanBorrower').value = '';
    $('borrowerOptions').innerHTML = [...knownBorrowers].sort()
      .map((email) => `<option value="${escapeHtml(email)}"></option>`).join('');
    $('loanDue').min = isoDay();
    $('loanDue').value = isoDay(7);
    $('loanDueHint').textContent = '';
    loanFormModal.show();

    try {
      const token = Session.token(APP);
      // The full catalog (not the inventory search) and the loan period, in parallel.
      const [catalog, { settings }] = await Promise.all([
        apiRequest('/books', { token }),
        apiRequest('/settings', { token }),
      ]);
      const onShelf = catalog.books.filter((b) => b.available_copies > 0);
      $('loanBook').innerHTML = onShelf.length
        ? '<option value="">Choose a book…</option>' + onShelf.map((b) =>
            `<option value="${b.book_id}">#${b.book_id} · ${escapeHtml(b.title)} — ${escapeHtml(b.author)} (${b.available_copies} on the shelf)</option>`).join('')
        : '<option value="">No books have a copy on the shelf</option>';
      $('loanDue').value = isoDay(settings.loan_period_days);
      $('loanDueHint').textContent = `Default: ${settings.loan_period_days} day${settings.loan_period_days === 1 ? '' : 's'} from today (set by the administrator).`;
    } catch (err) {
      if (handleAuthError(err)) return;
      $('loanBook').innerHTML = '<option value="">Could not load books</option>';
      showError($('loanFormAlert'), err);
    }
  }
  $('newLoanBtn').addEventListener('click', openLoanForm);
  $('loanFormModal').addEventListener('shown.bs.modal', () => $('loanBook').focus());

  $('loanForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    $('loanFormAlert').innerHTML = '';
    if (!$('loanBook').value) {
      showAlert($('loanFormAlert'), 'warning', 'Missing information', 'Please choose a book.');
      return;
    }
    const body = {
      book_id: Number($('loanBook').value),
      borrower_email: $('loanBorrower').value.trim(),
      due_date: $('loanDue').value,
    };

    $('loanFormSubmit').disabled = true;
    try {
      const result = await apiRequest('/transactions', { method: 'POST', body, token: Session.token(APP) });
      loanFormModal.hide();
      patchBook(result.book);
      await loadLoans();
      const t = result.transaction;
      showAlert($('loansAlert'), 'success', result.message,
        `"${t.title}" to ${t.borrower_name}, due ${formatDay(t.due_date)}. ${result.book.available_copies} of ${result.book.total_copies} copies left on the shelf.`);
    } catch (err) {
      if (handleAuthError(err)) return;
      showError($('loanFormAlert'), err);
    } finally {
      $('loanFormSubmit').disabled = false;
    }
  });

  /* =================== Users (administrator, paper Section F) =================== */
  const ROLE_INFO = {
    student:       { label: 'Student',       icon: 'bi-mortarboard', plural: 'students' },
    librarian:     { label: 'Librarian',     icon: 'bi-person-badge', plural: 'librarians' },
    administrator: { label: 'Administrator', icon: 'bi-shield-lock', plural: 'administrators' },
  };
  let users = [];

  function rolePill(role) {
    const info = ROLE_INFO[role] || { label: role, icon: 'bi-person' };
    return `<span class="role-pill ${escapeHtml(role)}"><i class="bi ${info.icon}"></i>${escapeHtml(info.label)}</span>`;
  }

  async function loadUsers() {
    if (users.length === 0) {
      $('usersBody').innerHTML =
        '<tr><td colspan="5" class="text-center text-body-secondary py-4"><span class="spinner-border spinner-border-sm me-2"></span>Loading accounts…</td></tr>';
    }
    try {
      const data = await apiRequest('/users', { token: Session.token(APP) });
      users = data.users;
      renderUsers();
    } catch (err) {
      if (handleAuthError(err)) return;
      $('usersBody').innerHTML = '';
      showError($('usersAlert'), err);
    }
  }

  function renderUsers() {
    $('roleCounts').innerHTML = Object.entries(ROLE_INFO).map(([role, info]) => {
      const n = users.filter((u) => u.role === role).length;
      return `<span><i class="bi ${info.icon}"></i> <strong>${n}</strong> ${n === 1 ? info.label.toLowerCase() : info.plural}</span>`;
    }).join('');

    const q = $('userSearch').value.trim().toLowerCase();
    const shown = users.filter((u) => !q || u.full_name.toLowerCase().includes(q) || u.email.toLowerCase().includes(q));
    if (shown.length === 0) {
      $('usersBody').innerHTML =
        `<tr><td colspan="5" class="text-center text-body-secondary py-5"><i class="bi bi-people d-block fs-3 mb-1"></i>${users.length ? 'No accounts match this filter.' : 'No accounts yet.'}</td></tr>`;
      return;
    }

    $('usersBody').innerHTML = shown.map((u) => {
      const self = u.user_id === me.user_id;
      return `
        <tr data-user-id="${u.user_id}">
          <td class="ps-3 id-cell">#${u.user_id}</td>
          <td>
            <div class="d-flex align-items-center gap-2">
              <span class="user-avatar" aria-hidden="true">${escapeHtml(initials(u.full_name))}</span>
              <span class="fw-semibold">${escapeHtml(u.full_name)}</span>${self ? '<span class="you-tag">You</span>' : ''}
            </div>
          </td>
          <td>${escapeHtml(u.email)}</td>
          <td>${rolePill(u.role)}</td>
          <td class="pe-3 text-end text-nowrap">
            <button class="btn btn-sm btn-outline-secondary user-edit-btn" title="Edit account" aria-label="Edit ${escapeHtml(u.full_name)}"><i class="bi bi-pencil"></i></button>
            <button class="btn btn-sm btn-outline-danger user-delete-btn" ${self ? 'disabled title="You cannot delete your own account"' : 'title="Delete account"'}
                    aria-label="Delete ${escapeHtml(u.full_name)}"><i class="bi bi-trash3"></i></button>
          </td>
        </tr>`;
    }).join('');
  }

  $('userSearch').addEventListener('input', renderUsers);
  $('usersBody').addEventListener('click', (e) => {
    const row = e.target.closest('tr[data-user-id]');
    if (!row) return;
    const user = users.find((u) => String(u.user_id) === row.dataset.userId);
    if (!user) return;
    if (e.target.closest('.user-edit-btn')) openUserForm(user);
    if (e.target.closest('.user-delete-btn')) confirmDelete(user);
  });

  /* ---------- Add / edit user: POST /users, PUT /users/{id} ---------- */
  const userFormModal = new bootstrap.Modal($('userFormModal'));
  let editingUserId = null;   // null = creating a new account

  function openUserForm(user = null) {
    editingUserId = user ? user.user_id : null;
    const self = !!user && user.user_id === me.user_id;
    $('userFormAlert').innerHTML = '';
    $('userFormTitle').textContent = user ? `Edit Account #${user.user_id}` : 'Add User';
    $('userFullName').value = user ? user.full_name : '';
    $('userEmail').value = user ? user.email : '';
    $('userRole').value = user ? user.role : 'student';
    $('userRole').disabled = self;
    $('userRoleHint').hidden = !self;
    $('userPassword').value = '';
    $('userPasswordLabel').textContent = user ? 'New password (optional)' : 'Password';
    $('userPasswordHint').textContent = user
      ? 'Leave empty to keep the current password. A new password signs the user out of other sessions.'
      : 'At least 8 characters.';
    userFormModal.show();
  }
  $('userFormModal').addEventListener('shown.bs.modal', () => $('userFullName').focus());
  $('addUserBtn').addEventListener('click', () => openUserForm());

  $('userForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    $('userFormAlert').innerHTML = '';
    const body = {
      full_name: $('userFullName').value,
      email: $('userEmail').value.trim(),
      role: $('userRole').value,
    };
    const password = $('userPassword').value;
    if (password !== '' || !editingUserId) body.password = password;

    $('userFormSubmit').disabled = true;
    try {
      const result = await apiRequest(editingUserId ? '/users/' + editingUserId : '/users', {
        method: editingUserId ? 'PUT' : 'POST', body, token: Session.token(APP),
      });
      userFormModal.hide();
      const u = result.user;
      if (u.user_id === me.user_id) {          // the administrator edited their own name or email
        me = { ...me, full_name: u.full_name, email: u.email };
        sessionStorage.setItem(APP + '_user', JSON.stringify(me));
        showUser();
      }
      await loadUsers();
      showAlert($('usersAlert'), 'success', result.message,
        `${u.full_name} (${u.email}) · ${ROLE_INFO[u.role]?.label || u.role}${result.password_changed ? ' · password changed' : ''}.`);
    } catch (err) {
      if (handleAuthError(err)) return;
      showError($('userFormAlert'), err);
    } finally {
      $('userFormSubmit').disabled = false;
    }
  });

  /* ---------- Delete user: DELETE /users/{id} (asks first) ---------- */
  function confirmDelete(user) {
    askConfirm({
      title: 'Delete this account?',
      text: `${user.full_name} (${user.email}) will no longer be able to log in. This cannot be undone.`,
      icon: 'bi-trash3',
      button: 'Delete',
      onConfirm: async () => {
        try {
          const result = await apiRequest('/users/' + user.user_id, { method: 'DELETE', token: Session.token(APP) });
          await loadUsers();
          showAlert($('usersAlert'), 'success', result.message, `${result.user.full_name} (${result.user.email}) was removed.`);
        } catch (err) {
          if (handleAuthError(err)) return;
          showError($('usersAlert'), err);
        }
      },
    });
  }

  /* =================== Settings (administrator, paper Section F) =================== */
  function updateNoticePreview() {
    const text = $('portalNotice').value;
    $('noticeCount').textContent = `${text.length} / 255`;
    $('noticePreviewText').textContent = text.trim() ? 'Library notice: ' + text.trim() : '(No notice: nothing is shown on the Student Portal.)';
  }

  async function loadSettings() {
    try {
      const { settings } = await apiRequest('/settings', { token: Session.token(APP) });
      $('tokenHours').value = settings.token_lifetime_hours;
      $('loanDays').value = settings.loan_period_days;
      $('portalNotice').value = settings.portal_notice;
      updateNoticePreview();
    } catch (err) {
      if (handleAuthError(err)) return;
      showError($('settingsAlert'), err);
    }
  }

  $('portalNotice').addEventListener('input', updateNoticePreview);
  $('settingsForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    $('settingsAlert').innerHTML = '';
    $('saveSettingsBtn').disabled = true;
    try {
      const result = await apiRequest('/settings', {
        method: 'PUT',
        body: {
          token_lifetime_hours: numberOrRaw($('tokenHours').value),
          loan_period_days: numberOrRaw($('loanDays').value),
          portal_notice: $('portalNotice').value,
        },
        token: Session.token(APP),
      });
      const s = result.settings;
      $('tokenHours').value = s.token_lifetime_hours;
      $('loanDays').value = s.loan_period_days;
      $('portalNotice').value = s.portal_notice;
      updateNoticePreview();
      showAlert($('settingsAlert'), 'success', result.message,
        `Logins now last ${s.token_lifetime_hours} hour${s.token_lifetime_hours === 1 ? '' : 's'}; ` +
        `new loans are due after ${s.loan_period_days} day${s.loan_period_days === 1 ? '' : 's'}; ` +
        (s.portal_notice ? 'the Student Portal shows your notice.' : 'no notice is shown on the Student Portal.'));
    } catch (err) {
      if (handleAuthError(err)) return;
      showError($('settingsAlert'), err);
    } finally {
      $('saveSettingsBtn').disabled = false;
    }
  });

  // Load each tab's data when it is opened (and again each time, so it is always current).
  // Loans and returns change the stock, so the inventory reloads too.
  $('inventoryTabBtn').addEventListener('shown.bs.tab', loadInventory);
  $('transactionsTabBtn').addEventListener('shown.bs.tab', () => { $('loansAlert').innerHTML = ''; loadLoans(); });
  $('usersTabBtn').addEventListener('shown.bs.tab', () => { $('usersAlert').innerHTML = ''; loadUsers(); });
  $('settingsTabBtn').addEventListener('shown.bs.tab', () => { $('settingsAlert').innerHTML = ''; loadSettings(); });

  /* ---------- Start ---------- */
  if (me && Session.token(APP)) {
    loadInventory();
    loadLoans();   // also fills the overdue count on the Transactions tab
  }
}
