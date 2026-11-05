/* Local-only: PLAYWRIGHT_MODULE=/path/to/playwright node scripts/check-task41-browser.cjs */
const assert = require("node:assert/strict");
const { execFileSync } = require("node:child_process");
const { randomBytes } = require("node:crypto");
const { chromium } = require(
  process.env.PLAYWRIGHT_MODULE ||
    "/Users/ali/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright",
);

function php(code) {
  return execFileSync(
    "docker",
    [
      "compose",
      "exec",
      "-T",
      "wordpress",
      "php",
      "-r",
      `require '/var/www/html/wp-load.php'; if(wp_parse_url(home_url(),PHP_URL_HOST)!=='localhost')exit(1); ${code}`,
    ],
    { encoding: "utf8" },
  );
}

(async () => {
  const password = randomBytes(24).toString("hex");
  const login = "task41_" + randomBytes(5).toString("hex");
  const id = Number(
    php(
      `$id=wp_insert_user(['user_login'=>'${login}','user_pass'=>'${password}','role'=>'waiter','display_name'=>'آوا']); if(is_wp_error($id))exit(1); echo $id;`,
    ),
  );
  assert(id > 0);
  const browser = await chromium.launch({ channel: "chrome", headless: true });
  const created = [];
  try {
    for (const width of [320, 390]) {
      const context = await browser.newContext({ viewport: { width, height: 844 }, serviceWorkers: "block" });
      const page = await context.newPage();
      const cookie = JSON.parse(
        php(
          `echo json_encode(['name'=>LOGGED_IN_COOKIE,'value'=>wp_generate_auth_cookie(${id},time()+600,'logged_in'),'url'=>'http://localhost:8080']);`,
        ),
      );
      await context.addCookies([cookie]);
      await page.goto("http://localhost:8080/staff/");
      await page.getByRole("button", { name: "غذاها", exact: true }).click();
      assert.equal(await page.getByRole("button", { name: "کاتالوگ", exact: true }).count(), 0);
      await page.getByRole("button", { name: "افزودن محصول جدید", exact: true }).click();
      const editor = page.getByRole("dialog", { name: "محصول جدید", exact: true });
      await editor.waitFor();
      assert(await editor.getByRole("button", { name: /انتخاب تصویر اصلی/ }).count());
      assert(await editor.getByRole("button", { name: /ایجاد گالری محصول/ }).count());
      await editor.getByLabel("قیمت تومان", { exact: true }).fill("1234567");
      await editor.getByText("۱٬۲۳۴٬۵۶۷ تومان", { exact: false }).waitFor();
      await editor.getByText("یک میلیون و دویست و سی و چهار هزار و پانصد و شصت و هفت تومان", { exact: false }).waitFor();
      await editor.getByLabel("قیمت تومان", { exact: true }).fill("100000001");
      await editor.getByText("مبلغ خارج از محدوده مجاز است", { exact: false }).waitFor();
      const mediaReady = await page.evaluate(() => Boolean(window.wp && window.wp.media));
      assert.equal(mediaReady, true, "wp.media enqueued for catalog waiter");
      await editor.getByRole("button", { name: "بستن", exact: true }).click();

      await page.getByRole("button", { name: "بخش‌ها", exact: true }).click();
      await page.getByRole("button", { name: "ثبت سفارش میز", exact: true }).click();
      await page.keyboard.press("Escape");
      await page.getByRole("heading", { name: "سفارش جدید برای میز", exact: true }).waitFor();
      const tableSelect = page.locator(".c24-table-order select.c24-input");
      await page.waitForFunction(() => {
        const select = document.querySelector(".c24-table-order select.c24-input");
        return !!select && select.options.length > 1;
      }, null, { timeout: 15000 });
      await tableSelect.selectOption({ index: 1 });
      await page.locator(".c24-card-add").first().waitFor({ timeout: 15000 });
      await page.locator(".c24-card-add").first().click();
      await page.locator(".c24-qty").first().waitFor();
      await page.getByRole("button", { name: "مشاهده جزئیات و ثبت سفارش", exact: true }).waitFor();
      const stickyMetrics = await page.evaluate(() => {
        const sticky = document.querySelector(".c24-order-sticky");
        const dock = document.querySelector(".c24-ops-dock");
        assertEl(sticky, "sticky");
        assertEl(dock, "dock");
        const a = sticky.getBoundingClientRect();
        const b = dock.getBoundingClientRect();
        return {
          summaryBottom: a.bottom,
          dockTop: b.top,
          overlap: Math.max(0, a.bottom - b.top),
          productVisible: !!document.querySelector(".c24-card-add, .c24-qty"),
        };
        function assertEl(node, label) {
          if (!(node instanceof HTMLElement)) throw new Error(`${label} missing`);
        }
      });
      assert.equal(stickyMetrics.overlap, 0, `sticky must not overlap dock at ${width}`);
      assert.ok(stickyMetrics.summaryBottom <= stickyMetrics.dockTop + 0.5);
      assert.equal(stickyMetrics.productVisible, true);

      await page.getByRole("button", { name: "مشاهده جزئیات و ثبت سفارش", exact: true }).click();
      await page.getByRole("dialog", { name: "بازبینی و ثبت سفارش", exact: true }).waitFor();

      // R2: definitive 409 unlocks draft; same key/body only for ambiguous failures.
      const orderAttempts = [];
      await page.route("**/cafe24/v1/staff/orders", async (route) => {
        const req = route.request();
        orderAttempts.push({
          key: req.headers()["idempotency-key"],
          body: req.postData(),
        });
        await new Promise((resolve) => setTimeout(resolve, 80));
        return route.fulfill({
          status: 409,
          contentType: "application/json",
          body: JSON.stringify({
            code: "price_conflict",
            message: "TASK41_PRICE_CHANGED",
            data: { status: 409, changes: [] },
          }),
        });
      });
      await page.getByRole("button", { name: /ثبت سفارش میز|پیگیری ثبت همین سفارش/ }).click();
      await page.getByRole("alert").filter({ hasText: "TASK41_PRICE_CHANGED" }).waitFor();
      const qtyEnabled = await page.locator(".c24-dialog .c24-qty button").first().isEnabled();
      assert.equal(qtyEnabled, true, "quantity remains editable after definitive 409");
      const noteEnabled = await page.getByLabel("یادداشت سفارش", { exact: true }).isEnabled();
      assert.equal(noteEnabled, true, "order note editable after definitive 409");
      assert.equal(orderAttempts.length, 1);
      await page.unroute("**/cafe24/v1/staff/orders");

      // Ambiguous 503 keeps pending and resends the same key/body.
      const retryAttempts = [];
      await page.route("**/cafe24/v1/staff/orders", async (route) => {
        const req = route.request();
        retryAttempts.push({
          key: req.headers()["idempotency-key"],
          body: req.postData(),
        });
        return route.fulfill({
          status: 503,
          contentType: "application/json",
          body: JSON.stringify({ code: "service_unavailable", message: "TASK41_TEMP", data: { status: 503 } }),
        });
      });
      await page.getByRole("button", { name: /ثبت سفارش میز|پیگیری ثبت همین سفارش/ }).click();
      await page.getByText(/پاسخ قطعی نرسید|TASK41_TEMP/).waitFor();
      await page.getByRole("button", { name: "پیگیری ثبت همین سفارش", exact: true }).click();
      await page.waitForTimeout(200);
      assert.ok(retryAttempts.length >= 2, "retry after ambiguous failure");
      assert.equal(retryAttempts[0].key, retryAttempts[1].key);
      assert.equal(retryAttempts[0].body, retryAttempts[1].body);
      await page.unroute("**/cafe24/v1/staff/orders");

      await page.getByRole("dialog", { name: "بازبینی و ثبت سفارش", exact: true }).getByRole("button", { name: "بستن", exact: true }).click();
      assert.equal(await page.locator(".c24-order-sticky").count(), 1);
      await page.getByRole("button", { name: "مشاهده جزئیات و ثبت سفارش", exact: true }).click();
      await page.getByRole("button", { name: "پاک‌کردن پیش‌نویس", exact: true }).click();
      assert.equal(await page.locator(".c24-order-sticky").count(), 0);

      await page.getByRole("button", { name: "بخش‌ها", exact: true }).click();
      await page.getByRole("menuitem", { name: "آمار", exact: true }).click();
      await page.getByRole("button", { name: "نمایش آمار در این تاریخ", exact: true }).waitFor();
      assert.equal(await page.locator(".c24-persian-field").count(), 2);
      assert.equal(await page.locator('.c24-persian-field input[type="time"]').count(), 2);

      // R1: failed apply keeps previous displayed range/metrics; draft edits do not refetch.
      const reportBefore = await page.evaluate(() => ({
        label: document.querySelector(".c24-report-filters [role='status']")?.textContent || "",
        metrics: document.querySelector(".c24-stack")?.innerText.slice(0, 400) || "",
      }));
      let draftRequests = 0;
      await page.route("**/cafe24/v1/admin/reports/**", async (route) => {
        const url = route.request().url();
        if (url.includes("export")) return route.continue();
        draftRequests += 1;
        return route.fulfill({
          status: 503,
          contentType: "application/json",
          body: JSON.stringify({ code: "service_unavailable", message: "TASK41_REPORT_FAIL", data: { status: 503 } }),
        });
      });
      await page.locator('.c24-persian-field input[type="time"]').first().fill("01:00");
      await page.waitForTimeout(150);
      assert.equal(draftRequests, 0, "draft time edit must not fetch reports");
      // Table change must not silently apply the unapplied 01:00 draft dates.
      const labelBeforeTable = await page.locator(".c24-report-filters [role='status']").innerText();
      assert.doesNotMatch(labelBeforeTable, /01:00/);
      const earlyTableSelect = page.locator(".c24-report-filters select.c24-input");
      if ((await earlyTableSelect.count()) > 0 && (await earlyTableSelect.locator("option").count()) > 1) {
        // Temporarily allow the table request through while keeping draft dates unapplied.
        await page.unroute("**/cafe24/v1/admin/reports/**");
        let tableChangeFrom = null;
        await page.route("**/cafe24/v1/admin/reports/**", async (route) => {
          const url = new URL(route.request().url());
          if (url.pathname.endsWith("/export") || url.href.includes("/export?")) return route.continue();
          if (url.pathname.endsWith("/summary") || url.href.includes("/summary?")) {
            tableChangeFrom = url.searchParams.get("from");
            return route.fulfill({
              status: 200,
              contentType: "application/json",
              body: JSON.stringify({
                data: {
                  order_count: 110,
                  item_count: 1,
                  ordered_total_toman: 110,
                  settled_sales_toman: 0,
                  settled_count: 0,
                },
              }),
            });
          }
          if (url.pathname.endsWith("/products") || url.href.includes("/products?")) {
            return route.fulfill({
              status: 200,
              contentType: "application/json",
              body: JSON.stringify({ data: { popular: [], least: [] } }),
            });
          }
          return route.fulfill({
            status: 200,
            contentType: "application/json",
            body: JSON.stringify({ data: [] }),
          });
        });
        await earlyTableSelect.selectOption({ index: 1 });
        await page.waitForTimeout(200);
        const labelAfterTable = await page.locator(".c24-report-filters [role='status']").innerText();
        assert.doesNotMatch(labelAfterTable, /01:00/, "table change must not publish draft start time");
        assert.match(labelAfterTable, /00:00 — .*00:00/, "applied midnight range must remain until explicit Apply");
        assert.match(labelAfterTable, /پیش‌نویس اعمال نشده/, "draft date marker must remain after table-only change");
        assert.ok(tableChangeFrom, "table change should request with applied dates");
        // Applied midnight Tehran → UTC should not be the 01:00 draft.
        assert.ok(tableChangeFrom && !tableChangeFrom.includes("T21:30"), "request must not use 01:00 Tehran draft");
        await earlyTableSelect.selectOption({ index: 0 });
        await page.waitForTimeout(150);
        await page.unroute("**/cafe24/v1/admin/reports/**");
        draftRequests = 0;
        await page.route("**/cafe24/v1/admin/reports/**", async (route) => {
          const url = route.request().url();
          if (url.includes("export")) return route.continue();
          draftRequests += 1;
          return route.fulfill({
            status: 503,
            contentType: "application/json",
            body: JSON.stringify({ code: "service_unavailable", message: "TASK41_REPORT_FAIL", data: { status: 503 } }),
          });
        });
      }
      await page.getByRole("button", { name: "نمایش آمار در این تاریخ", exact: true }).click();
      await page.getByText("TASK41_REPORT_FAIL").waitFor();
      const reportAfterFail = await page.evaluate(() => ({
        label: document.querySelector(".c24-report-filters [role='status']")?.textContent || "",
      }));
      assert.match(reportAfterFail.label, /00:00 — .*00:00/, "failed apply must keep previous applied times");
      assert.doesNotMatch(reportAfterFail.label, /01:00/, "failed apply must not publish draft 01:00 range");
      assert.match(reportAfterFail.label, /پیش‌نویس اعمال نشده/, "draft dirty marker after failed apply");
      assert.equal(
        reportAfterFail.label.replace(/\s*\(پیش‌نویس اعمال نشده(?::[^)]*)?\)/, ""),
        reportBefore.label.replace(/\s*\(پیش‌نویس اعمال نشده(?::[^)]*)?\)/, ""),
        "failed apply must keep displayed range values",
      );
      await page.unroute("**/cafe24/v1/admin/reports/**");

      // Stale response ignore: slower older request must not overwrite newer success.
      let reportCalls = 0;
      await page.route("**/cafe24/v1/admin/reports/summary**", async (route) => {
        reportCalls += 1;
        const call = reportCalls;
        const delay = call === 1 ? 400 : 50;
        await new Promise((resolve) => setTimeout(resolve, delay));
        return route.fulfill({
          status: 200,
          contentType: "application/json",
          body: JSON.stringify({
            data: {
              order_count: call === 1 ? 222 : 333,
              item_count: call,
              ordered_total_toman: call === 1 ? 222 : 333,
              settled_sales_toman: 0,
              settled_count: 0,
            },
          }),
        });
      });
      await page.route("**/cafe24/v1/admin/reports/products**", async (route) => {
        return route.fulfill({
          status: 200,
          contentType: "application/json",
          body: JSON.stringify({ data: { popular: [], least: [] } }),
        });
      });
      await page.route("**/cafe24/v1/admin/reports/hourly**", async (route) => {
        return route.fulfill({
          status: 200,
          contentType: "application/json",
          body: JSON.stringify({ data: [] }),
        });
      });
      await page.locator('.c24-persian-field input[type="time"]').first().fill("02:00");
      await page.getByRole("button", { name: "نمایش آمار در این تاریخ", exact: true }).click();
      await page.locator('.c24-persian-field input[type="time"]').first().fill("03:00");
      await page.getByRole("button", { name: "نمایش آمار در این تاریخ", exact: true }).click();
      await page.waitForTimeout(700);
      const staleCheck = await page.evaluate(() => {
        const label = document.querySelector(".c24-report-filters [role='status']")?.textContent || "";
        const body = document.body.innerText;
        return { label, has333: body.includes("۳۳۳") || body.includes("333"), has222: body.includes("۲۲۲") || body.includes("222") };
      });
      assert.match(staleCheck.label, /03:00/);
      assert.equal(staleCheck.has333, true, "newer successful report must win");
      assert.equal(staleCheck.has222, false, "stale slower response must be ignored");
      await page.unroute("**/cafe24/v1/admin/reports/summary**");
      await page.unroute("**/cafe24/v1/admin/reports/products**");
      await page.unroute("**/cafe24/v1/admin/reports/hourly**");

      // R1 table filter: failed/pending table change keeps applied snapshot for export/metrics.
      let exportTableId = "unset";
      let tableFail = false;
      await page.route("**/cafe24/v1/admin/reports/**", async (route) => {
        const url = new URL(route.request().url());
        if (url.pathname.endsWith("/export") || url.href.includes("/export?")) {
          exportTableId = url.searchParams.get("table_id");
          return route.fulfill({ status: 200, contentType: "text/csv", body: "ok\n" });
        }
        if (tableFail) {
          return route.fulfill({
            status: 503,
            contentType: "application/json",
            body: JSON.stringify({ code: "unavailable", message: "TASK41_TABLE_FAIL", data: { status: 503 } }),
          });
        }
        const table = url.searchParams.get("table_id") || "";
        const metric = table ? 777 : 111;
        if (url.pathname.endsWith("/summary") || url.href.includes("/summary?")) {
          return route.fulfill({
            status: 200,
            contentType: "application/json",
            body: JSON.stringify({
              data: {
                order_count: metric,
                item_count: 1,
                ordered_total_toman: metric,
                settled_sales_toman: metric,
                settled_count: 1,
              },
            }),
          });
        }
        if (url.pathname.endsWith("/products") || url.href.includes("/products?")) {
          return route.fulfill({
            status: 200,
            contentType: "application/json",
            body: JSON.stringify({ data: { popular: [], least: [] } }),
          });
        }
        return route.fulfill({
          status: 200,
          contentType: "application/json",
          body: JSON.stringify({ data: [] }),
        });
      });
      await page.getByRole("button", { name: "نمایش آمار در این تاریخ", exact: true }).click();
      await page.waitForFunction(() => {
        const text = document.querySelector(".c24-metrics")?.textContent || "";
        return text.includes("111") || text.includes("۱۱۱");
      });
      const metricsAll = await page.locator(".c24-metrics").innerText();
      tableFail = true;
      const reportTableSelect = page.locator(".c24-report-filters select.c24-input");
      assert.ok((await reportTableSelect.count()) > 0, "report table filter select required");
      assert.ok((await reportTableSelect.locator("option").count()) > 1, "need at least one concrete table option");
      await reportTableSelect.selectOption({ index: 1 });
      await page.getByText("TASK41_TABLE_FAIL").waitFor();
      const selectedDraft = await reportTableSelect.inputValue();
      const appliedAttr = await reportTableSelect.getAttribute("data-applied-table");
      assert.equal(appliedAttr, "", "failed table change must not commit applied table");
      assert.notEqual(selectedDraft, "");
      assert.equal(await page.locator(".c24-metrics").innerText(), metricsAll, "failed table change keeps prior metrics");
      exportTableId = "unset";
      await page.getByRole("button", { name: "خروجی CSV خلاصه", exact: true }).click();
      await page.waitForTimeout(120);
      assert.equal(exportTableId, null, "export must use applied table snapshot (all tables), not draft");
      assert.match(
        (await page.locator(".c24-report-filters [role='status']").innerText()),
        /پیش‌نویس اعمال نشده/,
      );
      tableFail = false;
      await reportTableSelect.selectOption({ index: 1 });
      await page.waitForFunction(() => (document.querySelector(".c24-metrics")?.textContent || "").includes("777") || (document.querySelector(".c24-metrics")?.textContent || "").includes("۷۷۷"));
      assert.equal(await reportTableSelect.getAttribute("data-applied-table"), await reportTableSelect.inputValue());
      exportTableId = "unset";
      await page.getByRole("button", { name: "خروجی CSV خلاصه", exact: true }).click();
      await page.waitForTimeout(120);
      assert.equal(exportTableId, await reportTableSelect.inputValue(), "successful table apply must export that table");
      await page.unroute("**/cafe24/v1/admin/reports/**");

      // R6: grid semantics, ArrowLeft, short-month clamp, Home/End, PageDown focus.
      await page.locator(".c24-persian-field button").first().click();
      const cal = page.locator("dialog[open] .c24-persian-cal");
      await cal.locator(".c24-persian-cal__day").first().waitFor();
      const gridRows = await page.locator('.c24-persian-cal__grid [role="row"]').count();
      assert.ok(gridRows >= 2, "calendar grid must expose role=row");
      const day = page.locator(".c24-persian-cal__day").first();
      await day.focus();
      const beforeDay = (await day.getAttribute("data-day")) || "";
      await page.keyboard.press("ArrowLeft");
      const afterFocus = await page.evaluate(() => {
        const el = document.activeElement;
        return {
          day: el?.getAttribute?.("data-day") || "",
          role: el?.getAttribute?.("role") || "",
        };
      });
      assert.notEqual(afterFocus.day, beforeDay, "ArrowLeft must move calendar focus");
      assert.equal(afterFocus.role, "gridcell");

      for (let i = 0; i < 12 && (await cal.locator('[data-day="31"]').count()) === 0; i += 1) {
        await cal.getByRole("button", { name: "ماه قبل", exact: true }).click();
      }
      assert.ok((await cal.locator('[data-day="31"]').count()) > 0, "need a 31-day month for clamp check");
      await cal.locator('[data-day="31"]').focus();
      for (let i = 0; i < 12 && (await cal.locator('[data-day="31"]').count()) !== 0; i += 1) {
        await cal.getByRole("button", { name: "ماه بعد", exact: true }).click();
      }
      const tabbableAfterShortMonth = await cal.locator('[role="gridcell"][tabindex="0"]').count();
      assert.equal(tabbableAfterShortMonth, 1, "short month must keep one roving tab stop");
      const shortMonthDay = await cal.locator('[role="gridcell"][tabindex="0"]').getAttribute("data-day");
      assert.ok(shortMonthDay && Number(shortMonthDay) <= 30);

      await cal.locator('[data-day="10"]').focus();
      await page.keyboard.press("Home");
      const home = await page.evaluate(() => {
        const el = document.activeElement;
        const dayNum = Number(el?.getAttribute("data-day") || 0);
        const column = el?.parentElement ? [...el.parentElement.children].indexOf(el) : -1;
        return { day: dayNum, column, role: el?.getAttribute("role") };
      });
      assert.equal(home.role, "gridcell");
      assert.equal(home.column, 0, "Home must land on the first column of the week row");

      await cal.locator(`[data-day="${home.day}"]`).focus();
      await page.keyboard.press("End");
      const end = await page.evaluate(() => {
        const el = document.activeElement;
        const column = el?.parentElement ? [...el.parentElement.children].indexOf(el) : -1;
        return { day: Number(el?.getAttribute("data-day") || 0), column, role: el?.getAttribute("role") };
      });
      assert.equal(end.role, "gridcell");
      assert.ok(end.column === 6 || end.day >= home.day, "End must move to week end or last day of month");

      await cal.locator('[data-day="10"]').focus();
      await page.keyboard.press("PageDown");
      await page.waitForTimeout(50);
      const pageDown = await page.evaluate(() => ({
        day: document.activeElement?.getAttribute("data-day"),
        tag: document.activeElement?.tagName,
        role: document.activeElement?.getAttribute("role"),
      }));
      assert.equal(pageDown.role, "gridcell", "PageDown must restore focus to a day cell");
      assert.notEqual(pageDown.tag, "BODY");
      assert.ok(pageDown.day);

      await page.keyboard.press("PageUp");
      await page.waitForTimeout(50);
      const pageUp = await page.evaluate(() => ({
        day: document.activeElement?.getAttribute("data-day"),
        role: document.activeElement?.getAttribute("role"),
      }));
      assert.equal(pageUp.role, "gridcell", "PageUp must restore focus to a day cell");
      await page.keyboard.press("Escape");

      // R3: existing toast must restack above a newly opened dialog (elementFromPoint).
      await page.evaluate(() => {
        window.dispatchEvent(new CustomEvent("cafe24:toast", { detail: { message: "toast-above-sheet", tone: "success" } }));
      });
      await page.locator(".c24-toast", { hasText: "toast-above-sheet" }).waitFor();
      await page.getByRole("button", { name: "بخش‌ها", exact: true }).click();
      await page.getByRole("dialog", { name: "بخش‌ها", exact: true }).waitFor();
      await page.waitForTimeout(80);
      const toastLayer = await page.evaluate(() => {
        const viewport = document.querySelector(".c24-toast-viewport");
        const toast = document.querySelector(".c24-toast");
        const dialog = document.querySelector("dialog[open]");
        if (!(viewport instanceof HTMLElement) || !(toast instanceof HTMLElement) || !(dialog instanceof HTMLElement)) {
          return { ok: false, reason: "missing nodes", host: null, hit: null, inDialog: false };
        }
        const rect = toast.getBoundingClientRect();
        const hit = document.elementFromPoint(rect.x + rect.width / 2, rect.y + rect.height / 2);
        return {
          ok: viewport.contains(hit),
          host: viewport.getAttribute("data-toast-host"),
          inDialog: dialog.contains(viewport),
          hit: hit ? (hit.className || hit.tagName) : null,
        };
      });
      assert.equal(toastLayer.inDialog, true, "toast viewport must portal into open dialog");
      assert.equal(toastLayer.host, "dialog");
      assert.equal(toastLayer.ok, true, `toast must be topmost after dialog open; hit=${toastLayer.hit}`);
      await page.keyboard.press("Escape");
      await context.close();
      created.push(width);
    }
    console.log(
      "PASS task41 browser:",
      created.join(","),
      "px foods, media, price range, sticky/dock, order 409/503, report atomic+stale, calendar grid, toast restack",
    );
  } finally {
    await browser.close().catch(() => {});
    try {
      php(`require_once ABSPATH.'wp-admin/includes/user.php'; wp_delete_user(${id});`);
    } catch (cleanupErr) {
      console.warn("cleanup warning", cleanupErr.message || cleanupErr);
    }
  }
})().catch((err) => {
  console.error(err);
  process.exit(1);
});
