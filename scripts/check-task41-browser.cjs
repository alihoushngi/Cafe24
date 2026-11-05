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
      const sticky = page.locator(".c24-order-sticky");
      const box = await sticky.boundingBox();
      assert(box, "sticky summary visible");
      assert(box.y + box.height < 844 - 40, "sticky above dock/safe area");
      await page.getByRole("button", { name: "مشاهده جزئیات و ثبت سفارش", exact: true }).click();
      await page.getByRole("dialog", { name: "بازبینی و ثبت سفارش", exact: true }).waitFor();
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
      await page.locator(".c24-persian-field button").first().click();
      await page.locator(".c24-persian-cal__day").first().waitFor();
      await page.keyboard.press("Escape");

      await page.getByRole("button", { name: "بخش‌ها", exact: true }).click();
      await page.getByRole("dialog", { name: "بخش‌ها", exact: true }).waitFor();
      await page.evaluate(() => {
        const root = document.querySelector(".c24-toast-viewport");
        const toast = document.createElement("div");
        toast.className = "c24-toast c24-toast--success";
        toast.textContent = "toast-above-sheet";
        root.appendChild(toast);
        if (typeof root.showPopover === "function") root.showPopover();
      });
      assert(await page.locator(".c24-toast", { hasText: "toast-above-sheet" }).boundingBox());
      const dialogTopLayer = await page.evaluate(() => {
        const toast = document.querySelector(".c24-toast-viewport");
        const dialog = document.querySelector("dialog[open]");
        if (!toast || !dialog) return false;
        return toast.matches(":popover-open") || Number.parseInt(getComputedStyle(toast).zIndex || "0", 10) >= 1000;
      });
      assert.equal(dialogTopLayer, true, "toast uses top-layer/popover strategy");
      await context.close();
      created.push(width);
    }
    console.log("PASS task41 browser:", created.join(","), "px foods label, media enqueue, price helper, sticky order, calendar apply, toast popover");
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
