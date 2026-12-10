<?php
$asset = fn(string $file): string => $file . '?v=' . filemtime(__DIR__ . '/' . $file);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Student Portal - Library Catalog</title>
  <script>
    try { if (!sessionStorage.getItem('portal_token') || !sessionStorage.getItem('portal_user')) location.replace('login.php'); } catch (e) {}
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
<body class="app-portal" data-page="library">
  <nav class="navbar navbar-dark app-navbar sticky-top">
    <div class="container">
      <a class="navbar-brand" href="../">
        <span class="brand-mark"><i class="bi bi-mortarboard-fill"></i></span>
        <span>Student Portal <span class="brand-sub d-none d-sm-inline">&middot; Library</span></span>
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

  <!-- ============ Catalog ============ -->
  <section id="catalogView">
    <div class="hero">
      <div class="container">
        <h1 class="h2 mb-1">Find your next book</h1>
        <p class="lead mb-0">Book records come live from the Library Management System through the REST API.</p>
        <div id="portalNotice" class="hero-notice" role="status" hidden>
          <i class="bi bi-megaphone-fill" aria-hidden="true"></i>
          <div><span class="label">Library notice:</span><span id="portalNoticeText"></span></div>
        </div>
        <form id="searchForm" class="hero-search" role="search">
          <div class="input-group input-group-lg">
            <span class="input-group-text"><i class="bi bi-search"></i></span>
            <input id="searchInput" type="search" class="form-control" placeholder="Search by title or author&hellip;" aria-label="Search books">
            <button class="btn btn-gold px-4" type="submit">Search</button>
            <button id="clearBtn" class="btn btn-light" type="button" title="Clear search and filters" aria-label="Clear search and filters">
              <i class="bi bi-x-lg d-sm-none"></i><span class="d-none d-sm-inline">Clear</span>
            </button>
          </div>
          <div class="hero-tip">Press <kbd>/</kbd> to search &middot; Click any book to see details and live availability</div>
        </form>
      </div>
    </div>

    <div class="container pb-5">
      <div class="card explore-panel mb-4">
        <div class="card-body">
          <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div class="flex-grow-1 chip-wrap">
              <div class="toolbar-label mb-2">Browse by category</div>
              <div id="categoryChips" class="chip-row" role="group" aria-label="Filter by category"></div>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-3">
              <div class="form-check form-switch mb-0">
                <input class="form-check-input" type="checkbox" role="switch" id="availableOnly">
                <label class="form-check-label small" for="availableOnly">Available now</label>
              </div>
              <select id="sortSelect" class="form-select form-select-sm w-auto" aria-label="Sort books">
                <option value="title">Title A&ndash;Z</option>
                <option value="author">Author A&ndash;Z</option>
                <option value="available">Most copies available</option>
                <option value="recent">Recently updated</option>
              </select>
            </div>
          </div>
        </div>
      </div>

      <!-- My borrowed books: the student's own borrowing records (GET /v1/transactions) -->
      <section id="myLoans" class="card my-loans mb-4" aria-labelledby="myLoansTitle" hidden>
        <div class="card-body">
          <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h2 class="h6 mb-0" id="myLoansTitle"><i class="bi bi-bookmark-check text-accent"></i> My borrowed books</h2>
            <span id="myLoansSummary" class="small text-body-secondary"></span>
          </div>
          <div id="myLoansList" class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-2"></div>
        </div>
      </section>

      <div id="catalogAlert"></div>
      <div class="d-flex justify-content-between align-items-center mb-3">
        <p id="resultSummary" class="text-body-secondary small mb-0" aria-live="polite"></p>
        <button id="refreshBtn" class="btn btn-sm btn-outline-secondary rounded-pill"><i class="bi bi-arrow-clockwise"></i> Refresh</button>
      </div>
      <div id="bookList" class="row row-cols-1 row-cols-sm-2 row-cols-lg-3 row-cols-xl-4 g-3"></div>
    </div>
  </section>

  <!-- ============ Book details modal ============ -->
  <div class="modal fade" id="bookModal" tabindex="-1" aria-labelledby="bookModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header">
          <h2 class="modal-title h5" id="bookModalTitle">Book Details</h2>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body" id="bookModalBody"></div>
      </div>
    </div>
  </div>
</body>
</html>
