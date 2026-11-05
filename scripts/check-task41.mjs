import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import ts from "../frontend/node_modules/typescript/lib/typescript.js";

async function moduleAt(path) {
  const source = await readFile(new URL(path, import.meta.url), "utf8");
  const { outputText } = ts.transpileModule(source, {
    compilerOptions: { module: ts.ModuleKind.ESNext, target: ts.ScriptTarget.ES2022 },
  });
  return import(`data:text/javascript;base64,${Buffer.from(outputText).toString("base64")}`);
}

const price = await moduleAt("../frontend/src/locale/priceWords.ts");
const persian = await moduleAt("../frontend/src/locale/persianDate.ts");
const format = await moduleAt("../frontend/src/locale/format.ts");

assert.equal(price.normalizeDigits("۱۲٣"), "123");
assert.deepEqual(price.parsePriceInput(""), { status: "empty" });
assert.deepEqual(price.parsePriceInput("12a"), { status: "invalid" });
assert.deepEqual(price.parsePriceInput("۱۲۳۴۵۶۷"), { status: "ok", value: 1234567 });
assert.deepEqual(price.parsePriceInput("100000000"), { status: "ok", value: 100_000_000 });
assert.deepEqual(price.parsePriceInput("100000001"), { status: "range" });
assert.deepEqual(price.parsePriceInput("1000000000"), { status: "range" });
assert.deepEqual(price.parsePriceInput(String(Number.MAX_SAFE_INTEGER)), { status: "range" });
assert.equal(price.MAX_PRICE_TOMAN, 100_000_000);
assert.equal(
  price.tomanInWords(1234567),
  "یک میلیون و دویست و سی و چهار هزار و پانصد و شصت و هفت تومان",
);
assert.match(price.priceHelperText("1234567"), /۱٬۲۳۴٬۵۶۷ تومان/);
assert.match(price.priceHelperText("abc"), /فقط رقم/);
assert.match(price.priceHelperText("100000001"), /خارج از محدوده/);
assert.equal(price.tomanInWords(0), "صفر تومان");

const sample = persian.persianYmdToGregorian(1404, 8, 14);
assert.ok(sample);
assert.deepEqual(persian.gregorianDateToPersian(sample), { year: 1404, month: 8, day: 14 });
assert.ok(persian.daysInPersianMonth(1403, 12) >= 29);
const tehran = persian.persianToTehranInput("۱۴۰۴/۰۸/۱۴ 09:30");
assert.equal(tehran.slice(11), "09:30");
const utc = format.tehranInputToUtc(tehran);
assert.ok(utc.endsWith("Z"));
assert.equal(format.utcToTehranInput(utc), tehran);
assert.equal(persian.joinTehranInput(sample, "00:00"), `${sample}T00:00`);
assert.equal(persian.persianToTehranInput("۱۴۰۴/۱۳/۰۱ 00:00"), "");

const admin = await readFile(new URL("../frontend/src/admin/AdminApp.tsx", import.meta.url), "utf8");
assert.match(admin, /fa: "غذاها"/);
assert.doesNotMatch(admin, /fa: "کاتالوگ"/);
const catalog = await readFile(new URL("../frontend/src/admin/CatalogPanel.tsx", import.meta.url), "utf8");
assert.match(catalog, /انتخاب تصویر اصلی/);
assert.match(catalog, /ایجاد گالری محصول/);
assert.match(catalog, /priceHelperText/);
const tableOrder = await readFile(new URL("../frontend/src/staff/TableOrder.tsx", import.meta.url), "utf8");
assert.match(tableOrder, /مشاهده جزئیات و ثبت سفارش/);
assert.match(tableOrder, /QuantityControl/);
assert.match(tableOrder, /c24-order-sticky/);
assert.match(tableOrder, /resetDraft/);
assert.match(tableOrder, /isDefinitiveRejection/);
assert.match(tableOrder, /price_conflict/);
assert.match(tableOrder, /--c24-dock-clearance/);
assert.match(tableOrder, /submitting\.current/);
const toast = await readFile(new URL("../frontend/src/ui/Toast.tsx", import.meta.url), "utf8");
assert.match(toast, /popover:\s*"manual"/);
assert.match(toast, /showPopover/);
assert.match(toast, /onDialogLayerChange/);
assert.match(toast, /createPortal/);
assert.match(toast, /dialog\[open\]/);
const dialog = await readFile(new URL("../frontend/src/ui/Dialog.tsx", import.meta.url), "utf8");
assert.match(dialog, /export function onDialogLayerChange/);
assert.match(dialog, /notifyDialogLayerChange/);
const calendar = await readFile(new URL("../frontend/src/ui/PersianCalendarField.tsx", import.meta.url), "utf8");
assert.match(calendar, /role="grid"/);
assert.match(calendar, /role="row"/);
assert.match(calendar, /role="gridcell"/);
assert.match(calendar, /ArrowLeft/);
assert.match(calendar, /ArrowRight/);
assert.match(calendar, /PageUp/);
assert.match(calendar, /homeDayOfWeek|weekStartIndex/);
assert.match(calendar, /clampDay/);
assert.match(calendar, /pendingFocusDay/);
const panels = await readFile(new URL("../frontend/src/styles/panels.css", import.meta.url), "utf8");
assert.match(panels, /--c24-dock-clearance/);
assert.doesNotMatch(panels, /bottom:\s*76px/);
const push = await readFile(new URL("../frontend/src/pwa/register.ts", import.meta.url), "utf8");
assert.match(push, /restoreStaffPushState/);
assert.match(push, /isAndroidWebView/);
assert.match(push, /getSubscription/);
assert.doesNotMatch(push, /localStorage\.(get|set)Item/);
const caps = await readFile(new URL("../wordpress/cafe24-core/includes/class-capabilities.php", import.meta.url), "utf8");
assert.match(caps, /media_library_query/);
assert.match(caps, /MANAGE_CATALOG/);
const themeAssets = await readFile(new URL("../wordpress/cafe24-theme/inc/assets.php", import.meta.url), "utf8");
assert.match(themeAssets, /wp_enqueue_media/);
assert.match(themeAssets, /staff' === \$entry/);
const reports = await readFile(new URL("../frontend/src/admin/ReportsPanel.tsx", import.meta.url), "utf8");
assert.match(reports, /نمایش آمار در این تاریخ/);
assert.match(reports, /PersianCalendarField/);
assert.match(reports, /draftDirty/);
assert.match(reports, /requestSeq/);
assert.match(reports, /seq !== requestSeq\.current/);
assert.match(reports, /setAppliedFrom\(fromInput\)/);
assert.match(reports, /setAppliedTableId\(tableInput\)/);
assert.match(reports, /appliedTableId/);
assert.match(reports, /draftTableId/);
assert.match(reports, /if \(appliedTableId\) q\.set\("table_id", appliedTableId\)/);
assert.match(reports, /load\(appliedFrom, appliedTo, next\)/);
assert.doesNotMatch(reports, /load\(draftFrom, draftTo, next\)/);
assert.doesNotMatch(reports, /setAppliedFrom\(draftFrom\)/);
assert.doesNotMatch(reports, /if \(tableId\) q\.set\("table_id", tableId\)/);

console.log("PASS task41 unit checks (price words/range, persian calendar a11y, labels, toast restack, report sequencing, order rejection, dock clearance, push restore, media caps)");
