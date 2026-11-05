// Local-only acceptance checks for review-3 fixes. Mocked HTTP only.
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || '/Users/ali/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const assert = require('node:assert/strict');
const { mkdirSync } = require('node:fs');
(async () => {
  const browser = await chromium.launch({ channel: 'chrome', headless: true });
  try {
    const context = await browser.newContext({ viewport: { width: 390, height: 844 }, serviceWorkers: 'block' });
    const cookie = JSON.parse(execFileSync('docker', ['compose', 'exec', '-T', 'wordpress', 'php', '-r', "require '/var/www/html/wp-load.php'; if(wp_parse_url(home_url(),PHP_URL_HOST)!=='localhost')exit(1); $u=get_users(['role'=>'administrator','number'=>1])[0]; echo json_encode(['name'=>LOGGED_IN_COOKIE,'value'=>wp_generate_auth_cookie($u->ID,time()+600,'logged_in'),'url'=>'http://localhost:8080']);"], { encoding: 'utf8' }));
    await context.addCookies([cookie]);
    const page = await context.newPage();
    let failed = false;
    let exportTable = null;
    await page.route('**/cafe24/v1/admin/reports/**', async route => {
      const url = new URL(route.request().url());
      if (url.pathname.endsWith('/export')) {
        exportTable = url.searchParams.get('table_id');
        return route.fulfill({ contentType: 'text/csv', body: 'test\n' });
      }
      if (failed) return route.fulfill({ status: 503, json: { code: 'unavailable', message: 'REVIEW_TABLE_FAILURE' } });
      return route.fulfill({ json: { data: url.pathname.endsWith('/summary') ? { order_count: 111, item_count: 1, ordered_total_toman: 111, settled_sales_toman: 111, settled_count: 1 } : url.pathname.endsWith('/products') ? { popular: [], least: [] } : [] } });
    });
    await page.goto('http://localhost:8080/staff/');
    await page.getByRole('button', { name: 'بخش‌ها', exact: true }).click();
    await page.getByRole('menuitem', { name: 'آمار', exact: true }).click();
    await page.locator('.c24-metrics').waitFor();
    const before = await page.locator('.c24-metrics').innerText();
    failed = true;
    await page.locator('.c24-report-filters select').selectOption({ index: 1 });
    await page.getByText('REVIEW_TABLE_FAILURE', { exact: true }).waitFor();
    const selectedTable = await page.locator('.c24-report-filters select').inputValue();
    await page.getByRole('button', { name: 'خروجی CSV خلاصه', exact: true }).click();
    await page.waitForTimeout(150);
    const report = { oldMetricsRetained: before === await page.locator('.c24-metrics').innerText(), selectedTable, exportTable };
    assert.equal(report.oldMetricsRetained, true);
    assert.equal(exportTable, null);
    console.log('PASS retained report export snapshot:', JSON.stringify(report));

    await page.locator('.c24-persian-field button').first().click();
    const cal = page.locator('dialog[open] .c24-persian-cal');
    // Find a 31-day month, focus its last day, then move to a 30-day month.
    for (let i = 0; i < 12 && await cal.locator('[data-day="31"]').count() === 0; i++) await cal.getByRole('button', { name: 'ماه قبل', exact: true }).click();
    await cal.locator('[data-day="31"]').focus();
    for (let i = 0; i < 12 && await cal.locator('[data-day="31"]').count() !== 0; i++) await cal.getByRole('button', { name: 'ماه بعد', exact: true }).click();
    const tabbableDays = await cal.locator('[role="gridcell"][tabindex="0"]').count();
    assert.equal(tabbableDays, 1);
    console.log('OBSERVED calendar after 31-to-30-day month:', JSON.stringify({ tabbableDays }));
    await cal.locator('[data-day="10"]').focus();
    await page.keyboard.press('Home');
    const home = await page.evaluate(() => {
      const el = document.activeElement;
      return { day: el?.getAttribute('data-day'), column: el?.parentElement ? [...el.parentElement.children].indexOf(el) : null };
    });
    console.log('OBSERVED calendar Home (expected start of actual week):', JSON.stringify(home));
    assert.equal(home.column, 0);
    await cal.locator('[data-day="10"]').focus();
    await page.keyboard.press('PageDown');
    const pageDown = await page.evaluate(() => ({ day: document.activeElement?.getAttribute('data-day'), tag: document.activeElement?.tagName }));
    console.log('OBSERVED calendar PageDown focus:', JSON.stringify(pageDown));
    assert.equal(pageDown.tag, 'BUTTON');
    await page.keyboard.press('Escape');

    // A date draft must not be applied indirectly by changing the table selector.
    failed = false;
    await page.getByLabel('ساعت شروع', { exact: true }).fill('01:00');
    const status = page.locator('.c24-report-filters p[role="status"]');
    assert.doesNotMatch((await status.innerText()).split('·')[0], /01:00/);
    const requests = [];
    page.on('request', request => {
      if (request.url().includes('/admin/reports/summary?')) requests.push(request.url());
    });
    const tableResponse = page.waitForResponse(response => response.url().includes('/admin/reports/summary?'));
    await page.locator('.c24-report-filters select').selectOption({ index: 0 });
    await tableResponse;
    await page.waitForFunction(() => document.querySelector('.c24-metrics')?.getAttribute('aria-busy') !== 'true');
    const indirectApply = { summaryRequests: requests.length, status: await status.innerText() };
    assert.ok(requests.length > 0);
    assert.doesNotMatch(indirectApply.status.split('·')[0], /01:00/);
    assert.match(indirectApply.status, /پیش‌نویس اعمال نشده/);
    const tableFrom = new URL(requests.at(-1)).searchParams.get('from');
    console.log('PASS table change preserves unapplied date:', JSON.stringify(indirectApply));
    await page.getByRole('button', { name: 'نمایش آمار در این تاریخ', exact: true }).click();
    await page.waitForFunction(() => (document.querySelector('.c24-report-filters p[role="status"]')?.textContent || '').split('·')[0].includes('01:00'));
    assert.doesNotMatch(await status.innerText(), /پیش‌نویس اعمال نشده/);
    const appliedFrom = new URL(requests.at(-1)).searchParams.get('from');
    assert.equal(Date.parse(appliedFrom) - Date.parse(tableFrom), 3600000);
    console.log('PASS explicit Apply commits the draft and correct UTC request');

    await page.getByRole('button', { name: 'غذاها', exact: true }).click();
    await page.getByRole('button', { name: 'افزودن محصول جدید', exact: true }).click();
    const editor = page.getByRole('dialog', { name: 'محصول جدید', exact: true });
    await editor.getByLabel('قیمت تومان', { exact: true }).fill('bad');
    await editor.getByRole('button', { name: 'ذخیره', exact: true }).click();
    await page.locator('.c24-toast').waitFor();
    await editor.getByRole('button', { name: 'افزودن دسته‌بندی', exact: true }).click();
    await page.getByRole('dialog', { name: 'افزودن دسته‌بندی', exact: true }).waitFor();
    await page.waitForTimeout(100);
    const toast = await page.locator('.c24-toast-viewport').evaluate(node => {
      const rect = node.firstElementChild.getBoundingClientRect();
      const hit = document.elementFromPoint(rect.x + rect.width / 2, rect.y + rect.height / 2);
      return { visibleOnTop: node.contains(hit), host: node.parentElement.getAttribute('aria-labelledby'), hit: hit?.className };
    });
    console.log('OBSERVED real toast over nested sheets:', JSON.stringify(toast));
    assert.equal(toast.visibleOnTop, true);
    mkdirSync('artifacts/task-41-review-3', { recursive: true });
    await page.screenshot({ path: 'artifacts/task-41-review-3/nested-toast.png' });
  } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
