/**
 * Student Portal script (used by login.php and library.php).
 * All data comes from the Library REST API: the portal never touches the database.
 *   1. REST API client, login session and display helpers
 *   2. Page logic for login.php and library.php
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
   2. Student Portal pages
   login.php   - FR-01 log in
   library.php - FR-02 to FR-05, FR-07, FR-08: catalog, search, details, availability,
                 and the student's own borrowing records ("My borrowed books")
   The page is chosen by <body data-page="...">.
   ===================================================================== */
const APP = 'portal';
const PAGE = document.body.dataset.page;

/* ---------- login.php (FR-01) ---------- */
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
      Session.save(APP, result);
      location.href = 'library.php';
    } catch (err) {
      const title = err.status === 401 ? 'Login failed' : err.message;
      showAlert($('loginAlert'), 'danger', title, err.details);
      $('loginBtn').disabled = false;
    }
  });
}

/* ---------- library.php ---------- */
if (PAGE === 'library') {
  let currentSearch = '';      // text sent to the API
  let books = [];              // books returned by the last API call
  let activeCategory = '';     // '' = all categories
  let loadRequestId = 0;       // only the latest search may update the list
  let openRequestId = 0;       // ignore details for a book the user has already moved away from

  const user = Session.user(APP);
  if (!user || !Session.token(APP)) {
    location.replace('login.php');
  } else {
    $('userName').textContent = user.full_name + ' (' + user.role + ')';
    $('userAvatar').textContent = initials(user.full_name);
    $('userInfo').title = user.full_name + ' (' + user.role + ')';
  }

  /** If the token is rejected (expired / logged out), return to the login page. */
  function handleAuthError(err) {
    if (err.status === 401) {
      Session.clear(APP);
      location.href = 'login.php?expired=1';
      return true;
    }
    return false;
  }

  $('logoutBtn').addEventListener('click', async () => {
    try { await apiRequest('/logout', { method: 'POST', token: Session.token(APP) }); } catch (_) { /* ignore */ }
    Session.clear(APP);
    location.href = 'login.php';
  });

  /** Shows the announcement the administrator set in the Library Management System (if any). */
  async function loadNotice() {
    try {
      const { settings } = await apiRequest('/settings', { token: Session.token(APP) });
      $('portalNoticeText').textContent = settings.portal_notice;
      $('portalNotice').hidden = !settings.portal_notice;
    } catch (_) {
      $('portalNotice').hidden = true;   // the notice is optional; the catalog shows any real error
    }
  }

  /** "My borrowed books": the student's books on loan, with due dates. The API returns only their own records. */
  async function loadMyLoans() {
    try {
      const data = await apiRequest('/transactions', { token: Session.token(APP) });
      const open = data.transactions.filter((t) => t.status !== 'Returned');
      const { borrowed, overdue, returned } = data.summary;
      $('myLoans').hidden = data.transactions.length === 0;   // never borrowed anything: no panel
      $('myLoansSummary').textContent =
        [`${borrowed + overdue} on loan`, overdue ? `${overdue} overdue` : '', `${returned} returned`].filter(Boolean).join(' · ');

      if (open.length === 0) {
        $('myLoansList').innerHTML =
          '<div class="col-12 small text-body-secondary"><i class="bi bi-check2-circle"></i> You have no books on loan right now.</div>';
        return;
      }
      $('myLoansList').innerHTML = open.map((t) => {
        const late = t.status === 'Overdue';
        const due = new Date(t.due_date + 'T00:00:00');
        const dueText = isNaN(due) ? t.due_date : due.toLocaleDateString(undefined, { dateStyle: 'medium' });
        return `
          <div class="col"><div class="loan-item ${late ? 'overdue' : ''}" style="--hue:${categoryHue(t.category)}">
            <span class="loan-icon" aria-hidden="true"><i class="bi ${categoryIcon(t.category)}"></i></span>
            <div class="flex-grow-1" style="min-width:0">
              <div class="loan-title">${escapeHtml(t.title)}</div>
              <div class="loan-meta">${escapeHtml(t.author)}</div>
              <div class="loan-due mt-1">
                ${late
                  ? `<i class="bi bi-alarm"></i> Overdue by ${t.days_overdue} day${t.days_overdue === 1 ? '' : 's'} (due ${escapeHtml(dueText)})`
                  : `<i class="bi bi-calendar-event"></i> Due ${escapeHtml(dueText)}`}
              </div>
            </div>
          </div></div>`;
      }).join('');
    } catch (err) {
      if (handleAuthError(err)) return;
      $('myLoans').hidden = true;   // optional panel; the catalog shows any real connection error
    }
  }

  /* ---------- Catalog and search (FR-02, FR-03, FR-07) ---------- */
  function showSkeletons() {
    const card = `
      <div class="col"><div class="card h-100 placeholder-glow" aria-hidden="true">
        <span class="placeholder skeleton-cover"></span>
        <div class="card-body">
          <span class="placeholder col-5 mb-2"></span>
          <span class="placeholder col-10"></span><span class="placeholder col-7 mb-3"></span>
          <span class="placeholder col-12" style="height:6px"></span>
        </div>
      </div></div>`;
    $('bookList').innerHTML = card.repeat(8);
  }

  async function loadBooks() {
    const requestId = ++loadRequestId;
    $('catalogAlert').innerHTML = '';
    $('resultSummary').textContent = 'Loading…';
    if (books.length === 0) showSkeletons();
    const query = currentSearch ? '?search=' + encodeURIComponent(currentSearch) : '';

    try {
      const data = await apiRequest('/books' + query, { token: Session.token(APP) });
      if (requestId !== loadRequestId) return;
      books = data.books;
      renderBooks();
    } catch (err) {
      if (requestId !== loadRequestId) return;
      if (handleAuthError(err)) return;
      books = [];
      $('resultSummary').textContent = '';
      $('bookList').innerHTML = '';
      $('categoryChips').innerHTML = '';
      showAlert($('catalogAlert'), 'danger', err.message, err.details);   // FR-08
    }
  }

  /** Category chips with the number of matching books in each. */
  function renderChips() {
    const counts = new Map();
    books.forEach((b) => counts.set(b.category, (counts.get(b.category) || 0) + 1));
    if (activeCategory && !counts.has(activeCategory)) counts.set(activeCategory, 0);
    const names = [...counts.keys()].sort((a, b) => a.localeCompare(b));

    const chip = (value, label, count, hue) => `
      <button type="button" class="chip ${activeCategory === value ? 'active' : ''}" data-category="${escapeHtml(value)}"
              aria-pressed="${activeCategory === value}" ${hue === null ? '' : `style="--hue:${hue}"`}>
        ${hue === null ? '<i class="bi bi-grid-3x3-gap"></i>' : '<span class="dot"></span>'}
        ${escapeHtml(label)} <span class="count">${count}</span>
      </button>`;

    $('categoryChips').innerHTML =
      chip('', 'All', books.length, null) +
      names.map((n) => chip(n, n, counts.get(n), categoryHue(n))).join('');
  }

  /** Books after the category / availability filters and the chosen sort order. */
  function visibleBooks() {
    const availableOnly = $('availableOnly').checked;
    const list = books.filter((b) =>
      (!activeCategory || b.category === activeCategory) && (!availableOnly || b.available_copies > 0));

    const sorters = {
      title: (a, b) => a.title.localeCompare(b.title),
      author: (a, b) => a.author.localeCompare(b.author) || a.title.localeCompare(b.title),
      available: (a, b) => b.available_copies - a.available_copies || a.title.localeCompare(b.title),
      recent: (a, b) => String(b.updated_at).localeCompare(String(a.updated_at)),
    };
    return list.sort(sorters[$('sortSelect').value] || sorters.title);
  }

  function bookCard(b) {
    const hue = categoryHue(b.category);
    const unavailable = b.available_copies === 0;
    return `
      <div class="col">
        <article class="card book-card h-100 ${unavailable ? 'is-unavailable' : ''}" data-id="${b.book_id}" tabindex="0"
                 role="button" aria-label="View details for ${escapeHtml(b.title)}" style="--hue:${hue}">
          <div class="book-cover" aria-hidden="true">
            <i class="bi ${categoryIcon(b.category)}"></i>
            ${unavailable ? '<span class="cover-ribbon">All checked out</span>' : ''}
          </div>
          <div class="card-body d-flex flex-column">
            <div class="category">${escapeHtml(b.category)}</div>
            <h3 class="h6 mt-1 mb-1">${escapeHtml(b.title)}</h3>
            <div class="text-body-secondary small mb-3">${escapeHtml(b.author)}</div>
            <div class="mt-auto">
              ${availabilityMeter(b.available_copies, b.total_copies)}
              <div class="d-flex justify-content-between align-items-center mt-2 gap-2">
                <span class="copies">${b.available_copies} of ${b.total_copies} copies available</span>
                ${statusBadge(b.status)}
              </div>
            </div>
          </div>
        </article>
      </div>`;
  }

  function renderBooks() {
    const list = $('bookList');
    renderChips();

    if (books.length === 0) {
      $('resultSummary').textContent = '';
      const message = currentSearch
        ? `No matching results found for "<strong>${escapeHtml(currentSearch)}</strong>". Try another title or author.`
        : 'The library catalog is currently empty.';
      list.innerHTML = `
        <div class="col-12"><div class="alert alert-secondary empty-state mb-0">
          <i class="bi bi-search empty-icon" aria-hidden="true"></i>
          <div>${message}</div>
          ${currentSearch ? '<button type="button" class="btn btn-sm btn-accent mt-3" data-action="reset">Browse all books</button>' : ''}
        </div></div>`;
      return;
    }

    const shown = visibleBooks();
    const onShelf = shown.reduce((s, b) => s + b.available_copies, 0);
    const scope = currentSearch ? ` for "${currentSearch}"` : '';
    $('resultSummary').textContent = shown.length === books.length
      ? (currentSearch ? `${books.length} book(s) found${scope}` : `Showing all ${books.length} books`) + ` · ${onShelf} copies on the shelf`
      : `Showing ${shown.length} of ${books.length} book(s)${scope} · ${onShelf} copies on the shelf`;

    if (shown.length === 0) {
      list.innerHTML = `
        <div class="col-12"><div class="card empty-state">
          <i class="bi bi-funnel empty-icon" aria-hidden="true"></i>
          <div>No books match these filters.</div>
          <div><button type="button" class="btn btn-sm btn-outline-secondary mt-3" data-action="clear-filters">Clear filters</button></div>
        </div></div>`;
      return;
    }
    list.innerHTML = shown.map(bookCard).join('');
  }

  function resetAll() {
    $('searchInput').value = '';
    currentSearch = '';
    activeCategory = '';
    $('availableOnly').checked = false;
    $('sortSelect').value = 'title';
    loadBooks();
  }

  // One delegated listener for all cards and empty-state buttons, instead of new listeners on every render.
  $('bookList').addEventListener('click', (e) => {
    const action = e.target.closest('[data-action]');
    if (action) {
      if (action.dataset.action === 'reset') resetAll();
      if (action.dataset.action === 'clear-filters') {
        activeCategory = '';
        $('availableOnly').checked = false;
        renderBooks();
      }
      return;
    }
    const card = e.target.closest('.book-card');
    if (card) openBook(card.dataset.id);
  });
  $('bookList').addEventListener('keydown', (e) => {
    const card = e.target.closest('.book-card');
    if (card && (e.key === 'Enter' || e.key === ' ')) {
      e.preventDefault();
      openBook(card.dataset.id);
    }
  });

  $('categoryChips').addEventListener('click', (e) => {
    const chip = e.target.closest('.chip');
    if (!chip) return;
    activeCategory = chip.dataset.category;
    renderBooks();
  });
  $('availableOnly').addEventListener('change', renderBooks);
  $('sortSelect').addEventListener('change', renderBooks);

  $('searchForm').addEventListener('submit', (e) => {
    e.preventDefault();
    currentSearch = $('searchInput').value.trim();
    loadBooks();
  });
  $('clearBtn').addEventListener('click', resetAll);
  $('refreshBtn').addEventListener('click', () => { loadBooks(); loadNotice(); loadMyLoans(); });

  // Press "/" anywhere (outside a text field) to jump to the search box.
  document.addEventListener('keydown', (e) => {
    if (e.key !== '/' || e.target.matches('input, textarea, select')) return;
    e.preventDefault();
    $('searchInput').focus();
    $('searchInput').select();
  });

  /* ---------- Book details + availability (FR-04, FR-05) ---------- */
  const bookModal = new bootstrap.Modal($('bookModal'));

  async function openBook(id) {
    const requestId = ++openRequestId;
    $('bookModalTitle').textContent = 'Book Details';
    $('bookModalBody').innerHTML = `
      <div class="text-center text-body-secondary py-4">
        <div class="spinner-border spinner-border-sm me-2" role="status"></div>Loading live availability…
      </div>`;
    bookModal.show();

    try {
      const token = Session.token(APP);
      // Two API calls (book information + live availability), sent in parallel.
      const [book, avail] = await Promise.all([
        apiRequest('/books/' + id, { token }),
        apiRequest('/books/' + id + '/availability', { token }),
      ]);
      if (requestId !== openRequestId) return;   // a newer book was opened meanwhile

      const hue = categoryHue(book.category);
      $('bookModalTitle').textContent = book.title;
      $('bookModalBody').innerHTML = `
        <div class="detail-hero" style="--hue:${hue}">
          <div class="cover-icon" aria-hidden="true"><i class="bi ${categoryIcon(book.category)}"></i></div>
          <div>
            <div class="eyebrow">${escapeHtml(book.category)}</div>
            <div class="author">by ${escapeHtml(book.author)}</div>
          </div>
        </div>

        <div class="d-flex justify-content-between align-items-center mb-2">
          ${statusBadge(avail.status)}
          <span class="small text-body-secondary">${avail.available_copies} of ${avail.total_copies} copies on the shelf</span>
        </div>
        ${availabilityMeter(avail.available_copies, avail.total_copies, 'lg')}

        <dl class="detail-grid">
          <div><dt>Book ID</dt><dd>${book.book_id}</dd></div>
          <div><dt>Total copies</dt><dd>${avail.total_copies}</dd></div>
          <div><dt>Available copies</dt><dd id="modalAvailable">${avail.available_copies}</dd></div>
          <div><dt>Last updated</dt><dd>${escapeHtml(formatDate(avail.updated_at))}</dd></div>
        </dl>

        <div class="explore-actions">
          <span class="toolbar-label w-100">Keep exploring</span>
          <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" data-explore="author"
                  data-value="${escapeHtml(book.author)}"><i class="bi bi-person"></i> More by ${escapeHtml(book.author)}</button>
          <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" data-explore="category"
                  data-value="${escapeHtml(book.category)}"><i class="bi bi-tag"></i> More in ${escapeHtml(book.category)}</button>
        </div>`;
    } catch (err) {
      if (requestId !== openRequestId) return;
      if (handleAuthError(err)) { bookModal.hide(); return; }
      $('bookModalBody').innerHTML =
        `<div class="alert alert-danger mb-0"><strong>${escapeHtml(err.message)}</strong><br>${escapeHtml(err.details)}</div>`;
    }
  }

  // "More by this author" searches by the author's name; "More in this category" shows that category.
  $('bookModalBody').addEventListener('click', (e) => {
    const btn = e.target.closest('[data-explore]');
    if (!btn) return;
    bookModal.hide();
    activeCategory = '';
    $('availableOnly').checked = false;
    if (btn.dataset.explore === 'author') {
      currentSearch = btn.dataset.value;
    } else {
      currentSearch = '';
      activeCategory = btn.dataset.value;
    }
    $('searchInput').value = currentSearch;
    loadBooks();
    window.scrollTo({ top: 0, behavior: 'smooth' });
  });

  /* ---------- Start ---------- */
  if (user && Session.token(APP)) {
    loadBooks();
    loadNotice();
    loadMyLoans();
  }
}
