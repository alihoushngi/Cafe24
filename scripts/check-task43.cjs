// Task 43 local acceptance: real UI, mocked failures, actual FoodImage source. No production writes.
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const { randomBytes } = require('node:crypto');
const { mkdirSync } = require('node:fs');
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || '/Users/ali/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
function php(code) {
  return execFileSync('docker', ['compose', 'exec', '-T', 'wordpress', 'php', '-r', `require '/var/www/html/wp-load.php'; if(wp_parse_url(home_url(),PHP_URL_HOST)!=='localhost')exit(1); ${code}`], { encoding: 'utf8' });
}

function contrast(a, b) {
  const luminance = color => color.match(/[\d.]+/g).slice(0, 3).map(Number).map(v => v / 255).map(v => v <= .04045 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4).reduce((n, v, i) => n + v * [.2126, .7152, .0722][i], 0);
  const x = luminance(a), y = luminance(b);
  return (Math.max(x, y) + .05) / (Math.min(x, y) + .05);
}
async function checkImages(page) {
  const { buildSync } = require('../frontend/node_modules/esbuild');
  const { resolve } = require('node:path');
  const bundle = buildSync({
    stdin: { contents: `import React from 'react'; import {createRoot} from 'react-dom/client'; import {FoodImage} from './src/ui/FoodImage'; import {apiFetch} from './src/api/client'; window.fetchCafe=apiFetch; const host=document.createElement('div');host.id='image-check';host.style.cssText='position:fixed;top:100px;left:10px;z-index:99999';document.body.append(host); const root=createRoot(host);window.renderFood=(src)=>root.render(React.createElement(FoodImage,{src,name:'Test image',width:100,height:120}));`, resolveDir: resolve('frontend') },
    bundle: true, write: false, format: 'iife', jsx: 'automatic', tsconfig: resolve('frontend/tsconfig.json'), define: { 'process.env.NODE_ENV': '"production"' }
  }).outputFiles[0].text;
  await page.addScriptTag({ content: bundle });
  const host = page.locator('#image-check');
  await page.evaluate(() => window.renderFood(null));
  await host.locator('.c24-food-placeholder').waitFor();
  const size = await host.locator('.c24-food-image').evaluate(el => ({ width: el.offsetWidth, height: el.offsetHeight }));
  const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l9sAAAAASUVORK5CYII=', 'base64');
  let release;
  const delay = new Promise(resolve => { release = resolve; });
  await page.route('**/task43/delayed.png', async route => { await delay; await route.fulfill({ contentType: 'image/png', body: png }); });
  await page.route('**/task43/bad.png', route => route.fulfill({ status: 404, body: '' }));
  await page.route('**/task43/good.png', route => route.fulfill({ contentType: 'image/png', body: png }));
  await page.evaluate(() => window.renderFood('/task43/delayed.png'));
  await host.locator('.c24-food-placeholder.is-loading').waitFor();
  release();
  await host.locator('img.is-ready').waitFor();
  await page.evaluate(() => window.renderFood('/task43/bad.png'));
  await host.locator('.c24-food-placeholder:not(.is-loading)').waitFor();
  await page.evaluate(() => window.renderFood('/task43/good.png'));
  await host.locator('img.is-ready').waitFor();
  await page.evaluate(() => window.renderFood(null));
  await host.locator('.c24-food-placeholder').waitFor();
  await page.evaluate(() => window.renderFood('/task43/good.png'));
  await host.locator('img.is-ready').waitFor();
  assert.deepEqual(await host.locator('.c24-food-image').evaluate(el => ({ width: el.offsetWidth, height: el.offsetHeight })), size);
  assert.deepEqual(size, { width: 100, height: 120 });
  console.log('PASS actual FoodImage: absent/delayed/success/error/changed/cached URLs; fixed dimensions');
  await page.evaluate(() => { window.invalidations = 0; addEventListener('cafe24:session-invalid', () => window.invalidations++); });
  await page.route('**/cafe24/v1/orders?page=9', route => route.fulfill({ status: 401, json: { code: 'session_expired' } }));
  await page.evaluate(() => window.fetchCafe('orders?page=9').catch(() => {}));
  assert.equal(await page.evaluate(() => window.invalidations), 1, 'query-string guest list invalidates');
  let releaseOld;
  const oldGate = new Promise(resolve => { releaseOld = resolve; });
  const started = page.waitForRequest(request => request.url().includes('/orders/stale'));
  await page.route('**/cafe24/v1/orders/stale', async route => { await oldGate; await route.fulfill({ status: 401, json: { code: 'session_expired' } }); });
  const oldRequest = page.evaluate(() => window.fetchCafe('orders/stale').catch(() => {}));
  await started;
  await page.route('**/cafe24/v1/sessions/exchange', route => route.fulfill({ json: { data: { session_ref: 'new-session' } } }));
  await page.evaluate(() => window.fetchCafe('sessions/exchange', { method: 'POST' }));
  releaseOld();
  await oldRequest;
  assert.equal(await page.evaluate(() => window.invalidations), 1, 'old 401 must not invalidate newly scanned session');
  console.log('PASS guest API invalidation: query strings and old-response/new-session race');

}

(async () => {
  const login = 'task43_' + randomBytes(5).toString('hex');
  const id = Number(php(`$id=wp_insert_user(['user_login'=>'${login}','user_pass'=>'${randomBytes(24).toString('hex')}','role'=>'waiter']); if(is_wp_error($id))exit(1); echo $id;`));
  assert(id > 0);
  const browser = await chromium.launch({ channel: 'chrome', headless: true });
  try {
    mkdirSync('artifacts/task-43', { recursive: true });
    const context = await browser.newContext({ viewport: { width: Number(process.env.CHECK_WIDTH || 390), height: 844 }, serviceWorkers: 'block' });
    const page = await context.newPage();
    const cookie = JSON.parse(php(`echo json_encode(['name'=>LOGGED_IN_COOKIE,'value'=>wp_generate_auth_cookie(${id},time()+600,'logged_in'),'url'=>'http://localhost:8080']);`));
    await context.addCookies([cookie]);
    await page.goto('http://localhost:8080/staff/');
    await page.getByRole('button', { name: 'بخش‌ها', exact: true }).click();
    await page.route('**/cafe24/v1/staff/preferences', route => route.fulfill({ status: 503, json: { code: 'unavailable', message: 'REVIEW_PREF_FAILURE' } }));
    const failedSave = page.waitForResponse(response => response.url().includes('/staff/preferences'));
    await page.getByRole('radio', { name: 'تیره' }).check();
    await failedSave;
    await page.getByRole('alert').filter({ hasText: 'ظاهر پنل ذخیره نشد' }).waitFor();
    assert.equal(await page.evaluate(() => document.documentElement.dataset.theme), 'light');
    await page.unroute('**/cafe24/v1/staff/preferences');
    await page.reload();
    await page.getByRole('button', { name: 'بخش‌ها', exact: true }).waitFor();
    assert.equal(await page.evaluate(() => document.documentElement.dataset.theme), 'light');
    console.log('PASS theme failure: visible error, rollback, refresh stays light');
    await page.getByRole('button', { name: 'بخش‌ها', exact: true }).click();
    const saved = page.waitForResponse(response => response.url().includes('/staff/preferences') && response.status() === 200);
    await page.getByRole('radio', { name: 'تیره' }).check();
    await saved;
    await page.reload();
    await page.getByRole('button', { name: 'بخش‌ها', exact: true }).click();
    assert.equal(await page.evaluate(() => document.documentElement.dataset.theme), 'dark');
    await page.getByText('آمار', { exact: true }).click();
    await page.locator('.c24-metrics').waitFor();
    const metricColors = await page.locator('.c24-metrics p').first().evaluate(el => ({ background: getComputedStyle(el).backgroundColor, color: getComputedStyle(el).color }));
    console.log('OBSERVED dark report metric colors:', JSON.stringify(metricColors));
    assert.ok(contrast(metricColors.color, metricColors.background) >= 4.5, 'dark report contrast');
    assert.equal(metricColors.color, 'rgb(244, 240, 234)');
    await page.screenshot({ path: 'artifacts/task-43/dark-reports.png', fullPage: true });
    await page.getByRole('button', { name: 'غذاها', exact: true }).click();
    await page.locator('.c24-table tbody .c24-food-image').first().waitFor();
    assert.equal(await page.locator('.c24-table tbody td > img').count(), 0);
    await page.getByRole('button', { name: 'افزودن محصول جدید', exact: true }).click();
    await page.getByRole('dialog', { name: 'محصول جدید', exact: true }).locator('.c24-media-preview .c24-food-placeholder').waitFor();
    console.log('PASS management thumbnails and absent featured-image preview use shared fallback');
    await context.close();

    const guest = await browser.newContext({ viewport: { width: Number(process.env.CHECK_WIDTH || 390), height: 844 }, serviceWorkers: 'block' });
    const menu = await guest.newPage();
    const cart = [{ productId: 1, nameFa: 'آزمایش حفظ سبد', nameEn: null, unitPrice: 1000, quantity: 2, note: 'حفظ یادداشت', available: true, priceConflict: null, unavailableReason: null }];
    await menu.addInitScript(cart => localStorage.setItem('cafe24.cart.v1', JSON.stringify(cart)), cart);
    await menu.route('**/cafe24/v1/session**', route => route.fulfill({ json: { data: { session_ref: 'review-session', csrf_token: 'review-csrf', table: { id: 7, label: 'میز ۷' } } } }));
    let expired = false;
    await menu.route('**/cafe24/v1/calls**', route => {
      if (route.request().method() === 'GET' && !expired) return route.fulfill({ json: { data: null } });
      return route.fulfill({ status: expired ? 401 : 503, json: { code: expired ? 'session_expired' : 'unavailable', message: expired ? 'REVIEW_SESSION_EXPIRED' : 'REVIEW_TRANSIENT' } });
    });
    await menu.goto('http://localhost:8080/');
    await menu.locator('.c24-table-chip').filter({ hasText: '۷' }).waitFor();
    await menu.getByRole('button', { name: /گارسون|Waiter/ }).click();
    const callSheet = menu.getByRole('dialog').filter({ has: menu.getByRole('button', { name: 'فراخوان گارسون', exact: true }) });
    await callSheet.getByRole('button', { name: 'فراخوان گارسون', exact: true }).click();
    await menu.getByText('REVIEW_TRANSIENT', { exact: true }).waitFor();
    assert.equal(await callSheet.getByRole('button', { name: 'اسکن QR میز با دوربین', exact: true }).count(), 0, '503 must not invalidate session');
    expired = true;
    await callSheet.getByRole('button', { name: 'فراخوان گارسون', exact: true }).click();
    await menu.getByText('REVIEW_SESSION_EXPIRED', { exact: true }).waitFor();
    const staleSession = { scannerButtons: await callSheet.getByRole('button', { name: 'اسکن QR میز با دوربین', exact: true }).count(), callStillEnabled: await callSheet.getByRole('button', { name: 'فراخوان گارسون', exact: true }).isEnabled() };
    assert.equal(staleSession.scannerButtons, 1);
    assert.equal(staleSession.callStillEnabled, false);
    console.log('PASS session invalidation:', JSON.stringify(staleSession));
    await menu.screenshot({ path: 'artifacts/task-43/expired-session.png' });
    const storedCart = await menu.evaluate(() => JSON.parse(localStorage.getItem('cafe24.cart.v1')));
    assert.deepEqual(storedCart, cart);
    await menu.keyboard.press('Escape');
    await menu.getByRole('button', { name: 'سبد', exact: true }).click();
    await menu.getByText('آزمایش حفظ سبد', { exact: true }).waitFor();
    assert.equal(await menu.locator('.c24-qr-scan').count(), 1);
    console.log('PASS expired session restores scanner and preserves cart/line notes; transient 503 keeps session');
    await checkImages(menu);
    await guest.close();
  } finally {
    await browser.close();
    php(`require_once ABSPATH.'wp-admin/includes/user.php'; wp_delete_user(${id});`);
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
