// Local-only independent review. No production access or real calls/orders.
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const { randomBytes } = require('node:crypto');
const { mkdirSync } = require('node:fs');
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || '/Users/ali/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
function php(code) {
  return execFileSync('docker', ['compose', 'exec', '-T', 'wordpress', 'php', '-r', `require '/var/www/html/wp-load.php'; if(wp_parse_url(home_url(),PHP_URL_HOST)!=='localhost')exit(1); ${code}`], { encoding: 'utf8' });
}
(async () => {
  const login = 'review42_' + randomBytes(5).toString('hex');
  const id = Number(php(`$id=wp_insert_user(['user_login'=>'${login}','user_pass'=>'${randomBytes(24).toString('hex')}','role'=>'waiter']); if(is_wp_error($id))exit(1); echo $id;`));
  assert(id > 0);
  const browser = await chromium.launch({ channel: 'chrome', headless: true });
  try {
    mkdirSync('artifacts/task-42-review', { recursive: true });
    const context = await browser.newContext({ viewport: { width: 390, height: 844 }, serviceWorkers: 'block' });
    const page = await context.newPage();
    const cookie = JSON.parse(php(`echo json_encode(['name'=>LOGGED_IN_COOKIE,'value'=>wp_generate_auth_cookie(${id},time()+600,'logged_in'),'url'=>'http://localhost:8080']);`));
    await context.addCookies([cookie]);
    await page.goto('http://localhost:8080/staff/');
    await page.getByRole('button', { name: 'بخش‌ها', exact: true }).click();
    await page.route('**/cafe24/v1/staff/preferences', route => route.fulfill({ status: 503, json: { code: 'unavailable', message: 'REVIEW_PREF_FAILURE' } }));
    const failedSave = page.waitForResponse(response => response.url().includes('/staff/preferences'));
    await page.getByRole('radio', { name: 'تیره' }).check();
    await failedSave;
    assert.equal(await page.evaluate(() => document.documentElement.dataset.theme), 'dark');
    await page.unroute('**/cafe24/v1/staff/preferences');
    await page.reload();
    await page.getByRole('button', { name: 'بخش‌ها', exact: true }).waitFor();
    assert.equal(await page.evaluate(() => document.documentElement.dataset.theme), 'light');
    console.log('OBSERVED theme save failure: UI became dark, refresh reverted to light without a save error');
    await page.getByRole('button', { name: 'بخش‌ها', exact: true }).click();
    const saved = page.waitForResponse(response => response.url().includes('/staff/preferences') && response.status() === 200);
    await page.getByRole('radio', { name: 'تیره' }).check();
    await saved;
    await page.getByRole('button', { name: 'بخش‌ها', exact: true }).click();
    await page.getByText('آمار', { exact: true }).click();
    await page.locator('.c24-metrics').waitFor();
    const metricColors = await page.locator('.c24-metrics p').first().evaluate(el => ({ background: getComputedStyle(el).backgroundColor, color: getComputedStyle(el).color }));
    console.log('OBSERVED dark report metric colors:', JSON.stringify(metricColors));
    assert.equal(metricColors.background, 'rgb(255, 247, 241)');
    assert.equal(metricColors.color, 'rgb(244, 240, 234)');
    await page.screenshot({ path: 'artifacts/task-42-review/dark-reports.png', fullPage: true });
    await context.close();

    const guest = await browser.newContext({ viewport: { width: 390, height: 844 }, serviceWorkers: 'block' });
    const menu = await guest.newPage();
    await menu.route('**/cafe24/v1/session**', route => route.fulfill({ json: { data: { session_ref: 'review-session', csrf_token: 'review-csrf', table: { id: 7, label: 'میز ۷' } } } }));
    await menu.route('**/cafe24/v1/calls**', route => route.fulfill({ status: 401, json: { code: 'auth_required', message: 'REVIEW_SESSION_EXPIRED', data: { status: 401 } } }));
    await menu.goto('http://localhost:8080/');
    await menu.locator('.c24-table-chip').filter({ hasText: '۷' }).waitFor();
    await menu.getByRole('button', { name: /گارسون|Waiter/ }).click();
    const callSheet = menu.getByRole('dialog').filter({ has: menu.getByRole('button', { name: 'فراخوان گارسون', exact: true }) });
    await callSheet.getByRole('button', { name: 'فراخوان گارسون', exact: true }).click();
    await menu.getByText('REVIEW_SESSION_EXPIRED', { exact: true }).waitFor();
    const staleSession = { scannerButtons: await callSheet.getByRole('button', { name: 'اسکن QR میز با دوربین', exact: true }).count(), callStillEnabled: await callSheet.getByRole('button', { name: 'فراخوان گارسون', exact: true }).isEnabled() };
    assert.equal(staleSession.scannerButtons, 0);
    assert.equal(staleSession.callStillEnabled, true);
    console.log('OBSERVED expired session still hides scanner:', JSON.stringify(staleSession));
    await menu.screenshot({ path: 'artifacts/task-42-review/expired-session.png' });
    await guest.close();
  } finally {
    await browser.close();
    php(`require_once ABSPATH.'wp-admin/includes/user.php'; wp_delete_user(${id});`);
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
