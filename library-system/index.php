<?php
/** Adds the file's modification time to its URL so browsers always load the newest version. */
$asset = fn(string $file): string => $file . '?v=' . filemtime(__DIR__ . '/' . $file);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Library Management System - Log In</title>
  <script>
    // Already logged in? Go straight to the inventory.
    try { if (sessionStorage.getItem('librarian_token') && sessionStorage.getItem('librarian_user')) location.replace('inventory.php'); } catch (e) {}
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
<body class="app-librarian" data-page="login">
  <nav class="navbar navbar-dark app-navbar sticky-top">
    <div class="container">
      <a class="navbar-brand" href="../">
        <span class="brand-mark"><i class="bi bi-building"></i></span>
        <span>Library Management <span class="brand-sub d-none d-sm-inline">&middot; Staff</span></span>
      </a>
      <button type="button" class="btn btn-icon btn-outline-light" data-theme-toggle></button>
    </div>
  </nav>

  <section id="loginView" class="login-wrap">
    <div class="card login-card">
      <div class="card-body">
        <div class="login-icon"><i class="bi bi-shield-lock"></i></div>
        <h1 class="h4 text-center mb-1">Library Personnel Log In</h1>
        <p class="text-body-secondary text-center small mb-4">For librarians and administrators managing the library.</p>
        <div id="loginAlert"></div>
        <form id="loginForm" novalidate>
          <div class="mb-3">
            <label for="email" class="form-label small fw-semibold">Email</label>
            <div class="input-group">
              <span class="input-group-text"><i class="bi bi-envelope"></i></span>
              <input id="email" type="email" class="form-control" required autocomplete="username" placeholder="you@library.local">
            </div>
          </div>
          <div class="mb-4">
            <label for="password" class="form-label small fw-semibold">Password</label>
            <div class="input-group">
              <span class="input-group-text"><i class="bi bi-lock"></i></span>
              <input id="password" type="password" class="form-control" required autocomplete="current-password" placeholder="Your password">
              <button id="togglePassword" class="btn btn-outline-secondary" type="button" aria-label="Show password">
                <i class="bi bi-eye"></i>
              </button>
            </div>
          </div>
          <button id="loginBtn" type="submit" class="btn btn-accent btn-lg w-100">Log In</button>
        </form>
        <div class="demo-box">
          <div class="label">Try a demo account</div>
          <button type="button" class="demo-fill" data-email="librarian@library.local" data-password="librarian123">
            <span><i class="bi bi-person-badge me-1"></i><code>librarian@library.local</code> / <code>librarian123</code></span>
            <span class="small text-accent">Use <i class="bi bi-arrow-right"></i></span>
          </button>
          <button type="button" class="demo-fill" data-email="admin@library.local" data-password="admin123">
            <span><i class="bi bi-person-gear me-1"></i><code>admin@library.local</code> / <code>admin123</code></span>
            <span class="small text-accent">Use <i class="bi bi-arrow-right"></i></span>
          </button>
        </div>
      </div>
    </div>
  </section>
</body>
</html>
