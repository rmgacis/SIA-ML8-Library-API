/**
 * End-to-end user-interface tests for the Student Portal and Library Management interface.
 * Uses Playwright (a browser automation tool) to click through both web apps the way a user would,
 * and saves screenshots to docs/screenshots/ for the documentation.
 *
 * Requirements: Node.js, Playwright (npm install playwright && npx playwright install chromium),
 *               PHP on the PATH, MySQL running with library_db imported.
 * Run from the project folder:   node tests/ui_tests.js
 *
 * The script starts its own PHP web server, so it can shut the server down for TC-013
 * (API unavailable) and start one with a wrong database port for the HTTP 500 test.
 */
const { chromium } = require('playwright');
const { spawn } = require('child_process');
const path = require('path');
const fs = require('fs');

const ROOT = path.resolve(__dirname, '..');
const SHOTS = path.join(ROOT, 'docs', 'screenshots');
const PORT = 8090;
const BASE = `http://127.0.0.1:${PORT}`;
fs.mkdirSync(SHOTS, { recursive: true });

function startServer(port, extraEnv = {}) {
  const proc = spawn('php', ['-S', `127.0.0.1:${port}`, 'tests/dev-router.php'],
    { cwd: ROOT, env: { ...process.env, ...extraEnv }, stdio: 'ignore' });
  return new Promise((resolve) => setTimeout(() => resolve(proc), 800));
}

const results = [];
async function test(id, scenario, expected, fn) {
  try {
    const actual = await fn();
    results.push({ id, scenario, expected, actual, pass: true });
    console.log(`${id.padEnd(7)} PASS ${scenario}\n        -> ${actual}`);
  } catch (e) {
    results.push({ id, scenario, expected, actual: e.message.split('\n')[0], pass: false });
    console.log(`${id.padEnd(7)} FAIL ${scenario}\n        -> ${e.message.split('\n')[0]}`);
  }
}
function assert(cond, msg) { if (!cond) throw new Error(msg); }
const shot = (page, name) => page.screenshot({ path: path.join(SHOTS, name), fullPage: false });

/** Sets a book's available copies directly through the API (used to reset sample data). */
async function setAvailability(bookId, copies) {
  const post = (url, body, token) => fetch(`${BASE}/api/v1${url}`, {
    method: url === '/login' ? 'POST' : 'PUT',
    headers: { 'Content-Type': 'application/json', ...(token ? { Authorization: 'Bearer ' + token } : {}) },
    body: JSON.stringify(body),
  }).then((r) => r.json());
  const { token } = await post('/login', { email: 'librarian@library.local', password: 'librarian123' });
  await post(`/books/${bookId}/availability`, { available_copies: copies }, token);
}

async function login(page, url, email, password) {
  await page.goto(url);
  await page.fill('#email', email);
  await page.fill('#password', password);
  await page.click('#loginBtn');
}

(async () => {
  let server = await startServer(PORT);
  await setAvailability(101, 3);        // start every run from the same sample data
  const browser = await chromium.launch();
  const ctx = await browser.newContext({ viewport: { width: 1280, height: 820 }, deviceScaleFactor: 2 });
  const portal = await ctx.newPage();
  const lib = await ctx.newPage();
  const PORTAL = `${BASE}/student-portal/`;
  const LIB = `${BASE}/library-system/`;

  await test('TC-002', 'Log in using invalid credentials', 'System displays an authentication error.', async () => {
    await login(portal, PORTAL, 'student@library.local', 'wrongpassword');
    const alert = portal.locator('#loginAlert .alert-danger');
    await alert.waitFor();
    await shot(portal, '01-portal-login-failed.png');
    const text = (await alert.innerText()).replace(/\s+/g, ' ').replace('×', '').trim();
    assert(text.includes('Login failed'), 'no error shown');
    return `Error alert shown: "${text}"`;
  });

  await test('TC-001', 'Log in using valid credentials', 'User successfully accesses the portal.', async () => {
    await login(portal, PORTAL, 'student@library.local', 'student123');
    await portal.locator('.book-card').first().waitFor();
    await shot(portal, '02-portal-catalog.png');
    const name = await portal.locator('#userName').innerText();
    const n = await portal.locator('.book-card').count();
    return `Logged in as "${name}"; catalog loaded with ${n} books`;
  });

  await test('TC-004', 'Search for an existing book', 'Matching book information is displayed.', async () => {
    await portal.fill('#searchInput', 'Programming');
    await portal.click('#searchForm button[type=submit]');
    await portal.waitForFunction(() => document.querySelectorAll('.book-card').length === 1);
    await shot(portal, '03-portal-search-result.png');
    const title = await portal.locator('.book-card h3').first().innerText();
    return `1 result displayed: "${title}"`;
  });

  await test('TC-005', 'Search for a nonexistent book', 'System displays no matching results.', async () => {
    await portal.fill('#searchInput', 'Harry Potter');
    await portal.click('#searchForm button[type=submit]');
    const msg = portal.locator('#bookList .alert-secondary');
    await msg.waitFor();
    await shot(portal, '04-portal-no-results.png');
    return `Message shown: "${(await msg.innerText()).trim()}"`;
  });

  await test('TC-006', 'Check an available book', 'System displays the correct number of available copies.', async () => {
    await portal.click('#clearBtn');
    await portal.locator('.book-card[data-id="101"]').click();
    await portal.locator('#modalAvailable').waitFor();
    await portal.waitForTimeout(400);   // let the modal finish its fade-in animation
    await shot(portal, '05-portal-book-details-available.png');
    const avail = await portal.locator('#modalAvailable').innerText();
    const status = await portal.locator('#bookModalBody .badge').innerText();
    assert(avail === '3' && status === 'Available', `got ${avail} / ${status}`);
    await portal.keyboard.press('Escape');
    await portal.waitForTimeout(400);
    return `Book 101 details: ${avail} available copies, status "${status}"`;
  });

  await test('TC-007', 'Check an unavailable book', 'System displays an unavailable status.', async () => {
    await portal.locator('.book-card[data-id="103"]').click();
    await portal.locator('#modalAvailable').waitFor();
    await portal.waitForTimeout(400);
    await shot(portal, '06-portal-book-details-unavailable.png');
    const avail = await portal.locator('#modalAvailable').innerText();
    const status = await portal.locator('#bookModalBody .badge').innerText();
    assert(avail === '0' && status === 'Unavailable', `got ${avail} / ${status}`);
    await portal.keyboard.press('Escape');
    await portal.waitForTimeout(400);
    return `Book 103 details: ${avail} available copies, status "${status}"`;
  });

  await test('TC-010', 'Attempt to use the inventory interface with a student account',
    'Access is denied (the API itself returns HTTP 403 for updates).', async () => {
    await login(lib, LIB, 'student@library.local', 'student123');
    const alert = lib.locator('#loginAlert .alert-danger');
    await alert.waitFor();
    await shot(lib, '07-librarian-student-denied.png');
    return `Alert shown: "${(await alert.innerText()).replace(/\s+/g, ' ').replace('×', '').trim()}"`;
  });

  const row101 = lib.locator('tr[data-id="101"]');
  await test('TC-008', 'Update availability as a librarian', 'Updated record is saved to the database.', async () => {
    await login(lib, LIB, 'librarian@library.local', 'librarian123');
    await row101.waitFor();
    await shot(lib, '08-librarian-inventory.png');
    await row101.locator('input').fill('2');
    await row101.locator('.update-btn').click();
    const alert = lib.locator('#inventoryAlert .alert-success');
    await alert.waitFor();
    await lib.waitForFunction(() => document.querySelector('tr[data-id="101"] input').value === '2');
    await shot(lib, '09-librarian-update-success.png');
    return `"${(await alert.innerText()).replace(/\s+/g, ' ').replace('×', '').trim()}"`;
  });

  await test('TC-009', 'Retrieve an updated book record from the student portal',
    'Student portal displays the updated availability.', async () => {
    await portal.click('#refreshBtn');
    const copies = portal.locator('.book-card[data-id="101"] .copies');
    await portal.waitForFunction(() =>
      document.querySelector('.book-card[data-id="101"] .copies')?.innerText.startsWith('2 of'));
    await portal.locator('.book-card[data-id="101"]').scrollIntoViewIfNeeded();
    await shot(portal, '10-portal-updated-availability.png');
    return `After refresh the portal shows book 101 with "${await copies.innerText()}" (was 3 of 5)`;
  });

  await test('TC-012', 'Enter a negative number of available copies', 'System rejects the invalid inventory value.', async () => {
    await row101.locator('input').fill('-1');
    await row101.locator('.update-btn').click();
    const alert = lib.locator('#inventoryAlert .alert-danger');
    await alert.waitFor();
    await shot(lib, '11-librarian-negative-rejected.png');
    return `Error shown: "${(await alert.innerText()).replace(/\s+/g, ' ').replace('×', '').trim()}"`;
  });

  // Restore the sample data before the outage tests.
  await setAvailability(101, 3);

  await test('TC-013', 'Access the portal when the API is unavailable', 'System displays a connection error.', async () => {
    server.kill();                      // the API (web server) is now really down
    await new Promise((r) => setTimeout(r, 500));
    await portal.click('#refreshBtn');
    const alert = portal.locator('#catalogAlert .alert-danger');
    await alert.waitFor();
    await shot(portal, '12-portal-api-unavailable.png');
    return `Error shown, no crash: "${(await alert.innerText()).replace(/\s+/g, ' ').replace('×', '').trim()}"`;
  });

  await test('TC-019', 'Database is unavailable (MySQL stopped)',
    'API returns HTTP 500 and the portal displays an error message.', async () => {
    server = await startServer(PORT, { LIB_DB_PORT: '1' });   // wrong DB port = database unreachable
    const resp = await (await fetch(`${BASE}/api/v1/login`, {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ email: 'student@library.local', password: 'student123' }),
    })).json().catch(() => null);
    const p = await ctx.newPage();
    await login(p, PORTAL, 'student@library.local', 'student123');
    const alert = p.locator('#loginAlert .alert-danger');
    await alert.waitFor();
    await shot(p, '13-portal-database-error.png');
    assert(resp && resp.error.code === 500, 'expected HTTP 500');
    return `API: HTTP ${resp.error.code} "${resp.error.message}"; portal: "${(await alert.innerText()).replace(/\s+/g, ' ').replace('×', '').trim()}"`;
  });

  await browser.close();
  server.kill();

  const passed = results.filter((r) => r.pass).length;
  console.log(`\n${passed} / ${results.length} UI test cases passed.`);
  let md = `# User Interface Test Results\n\n- Run at: ${new Date().toLocaleString()}\n- Result: **${passed} / ${results.length} passed**\n- Screenshots: \`docs/screenshots/\`\n\n`;
  md += '| Test Case ID | Test Scenario | Expected Result | Actual Result | Status |\n|---|---|---|---|---|\n';
  for (const r of results) md += `| ${r.id} | ${r.scenario} | ${r.expected} | ${r.actual.replace(/\|/g, '\\|')} | ${r.pass ? 'Passed' : 'Failed'} |\n`;
  fs.mkdirSync(path.join(__dirname, 'results'), { recursive: true });
  fs.writeFileSync(path.join(__dirname, 'results', 'ui-test-results.md'), md);
  console.log('Report saved to tests/results/ui-test-results.md');
  process.exit(passed === results.length ? 0 : 1);
})();
