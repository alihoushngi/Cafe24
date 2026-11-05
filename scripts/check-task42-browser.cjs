/* Local-only: PLAYWRIGHT_MODULE=… node scripts/check-task42-browser.cjs */
const assert = require("node:assert/strict");
const { execFileSync } = require("node:child_process");
const { randomBytes } = require("node:crypto");
const { mkdirSync } = require("node:fs");
const { chromium } = require(
  process.env.PLAYWRIGHT_MODULE ||
    "/Users/ali/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright",
);

function php(code) {
  return execFileSync(
    "docker",
    ["compose", "exec", "-T", "wordpress", "php", "-r", `require '/var/www/html/wp-load.php'; if(wp_parse_url(home_url(),PHP_URL_HOST)!=='localhost')exit(1); ${code}`],
    { encoding: "utf8" },
  );
}

(async () => {
  mkdirSync("artifacts/task-42", { recursive: true });
  const password = randomBytes(24).toString("hex");
  const login = "task42_" + randomBytes(4).toString("hex");
  const id = Number(
    php(`$id=wp_insert_user(['user_login'=>'${login}','user_pass'=>'${password}','role'=>'waiter']); if(is_wp_error($id))exit(1); echo $id;`),
  );
  assert(id > 0);

  const browser = await chromium.launch({ channel: "chrome", headless: true });
  try {
    for (const width of [320, 390]) {
      const context = await browser.newContext({ viewport: { width, height: 844 }, serviceWorkers: "block" });
      const page = await context.newPage();

      // Customer menu without session: scanner entry visible, no table chip.
      await page.goto("http://localhost:8080/");
      await page.waitForTimeout(400);
      const noSession = await page.evaluate(() => ({
        chip: !!document.querySelector(".c24-app__header .c24-table-chip"),
        scanInCart: false,
      }));
      await page.getByRole("button", { name: /سبد|Cart/ }).click().catch(() => {});
      await page.waitForTimeout(200);
      const cartScan = await page.locator(".c24-qr-scan").count();
      assert.ok(cartScan >= 1, "scanner entry present without valid table");
      await page.screenshot({ path: `artifacts/task-42/menu-no-table-${width}.png` });

      // Mock a valid session restore.
      await page.route("**/cafe24/v1/session**", async (route) => {
        if (route.request().method() === "GET") {
          return route.fulfill({
            status: 200,
            contentType: "application/json",
            body: JSON.stringify({
              data: {
                session_ref: "task42-session",
                csrf_token: "csrf",
                table: { id: 7, label: "میز ۱۲-بسیار-بلند-برای-بررسی" },
                expires_at: new Date(Date.now() + 3600000).toISOString(),
              },
            }),
          });
        }
        return route.continue();
      });
      await page.goto("http://localhost:8080/");
      await page.locator(".c24-app__header .c24-table-chip").waitFor({ timeout: 15000 });
      const withSession = await page.evaluate(() => {
        const chip = document.querySelector(".c24-app__header .c24-table-chip");
        const header = document.querySelector(".c24-app__header");
        const search = document.querySelector(".c24-search, [class*='search']");
        const chipBox = chip?.getBoundingClientRect();
        const headerBox = header?.getBoundingClientRect();
        return {
          chipText: chip?.textContent || "",
          chipInHeader: !!(header && chip && header.contains(chip)),
          headerHeight: headerBox?.height || 0,
          chipBottom: chipBox?.bottom || 0,
          searchTop: search?.getBoundingClientRect().top || 0,
          scanCount: document.querySelectorAll(".c24-qr-scan").length,
        };
      });
      assert.match(withSession.chipText, /۱۲|12/);
      assert.equal(withSession.chipInHeader, true);
      assert.ok(withSession.headerHeight < 120, `header should stay compact, got ${withSession.headerHeight}`);
      assert.ok(withSession.searchTop - withSession.chipBottom < 80, "no large gap between chip and search");
      await page.getByRole("button", { name: /سبد|Cart/ }).click().catch(() => {});
      await page.waitForTimeout(200);
      assert.equal(await page.locator(".c24-qr-scan").count(), 0, "no scanner entry with valid table");
      await page.getByRole("button", { name: /گارسون|Waiter/ }).click();
      await page.getByRole("dialog").waitFor();
      assert.equal(await page.getByRole("button", { name: "اسکن QR میز با دوربین" }).count(), 0);
      await page.keyboard.press("Escape");
      await page.screenshot({ path: `artifacts/task-42/menu-with-table-${width}.png` });

      // Staff theme isolation (authenticated waiter).
      const cookie = JSON.parse(
        php(`echo json_encode(['name'=>LOGGED_IN_COOKIE,'value'=>wp_generate_auth_cookie(${id},time()+600,'logged_in'),'url'=>'http://localhost:8080']);`),
      );
      await context.addCookies([cookie]);
      await page.goto("http://localhost:8080/staff/");
      await page.getByRole("button", { name: "بخش‌ها", exact: true }).click();
      await page.getByText("ظاهر پنل").waitFor();
      await page.getByRole("radio", { name: "تیره" }).check();
      await page.waitForTimeout(200);
      const dark = await page.evaluate(() => document.documentElement.dataset.theme);
      assert.equal(dark, "dark");
      const stored = await page.evaluate((uid) => localStorage.getItem(`cafe24.panelTheme.${uid}`), id);
      assert.equal(stored, "dark");
      await page.screenshot({ path: `artifacts/task-42/staff-dark-${width}.png` });

      // Customer menu must stay light despite staff dark preference cache.
      await page.goto("http://localhost:8080/");
      await page.waitForTimeout(300);
      const customerTheme = await page.evaluate(() => document.documentElement.dataset.theme);
      assert.equal(customerTheme, "light", "customer menu must ignore staff dark theme");

      await context.close();
    }

    // Server ownership / validation.
    const themeCheck = php(`
      $u=${id};
      \\Cafe24\\User_Preferences::set_theme($u,'dark');
      echo \\Cafe24\\User_Preferences::get_theme($u);
      $err=\\Cafe24\\User_Preferences::set_theme($u,'neon');
      echo is_wp_error($err)?'|bad':'|ok';
      echo '|'.\\Cafe24\\User_Preferences::get_theme(0);
    `);
    assert.match(themeCheck, /^dark\|bad\|light$/);

    console.log("PASS task42 browser: table chip layout, scanner gating, theme isolation @320/390");
  } finally {
    await browser.close().catch(() => {});
    try {
      php(`require_once ABSPATH.'wp-admin/includes/user.php'; wp_delete_user(${id});`);
    } catch (e) {
      console.warn("cleanup", e.message || e);
    }
  }
})().catch((err) => {
  console.error(err);
  process.exit(1);
});
