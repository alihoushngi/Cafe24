import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";

const root = new URL("..", import.meta.url);

async function read(rel) {
  return readFile(new URL(rel, root), "utf8");
}

const menu = await read("frontend/src/menu/MenuApp.tsx");
assert.match(menu, /hasValidTable/);
assert.match(menu, /showScannerEntry/);
assert.match(menu, /tableBadge/);
assert.match(menu, /showScannerEntry \?/);
assert.match(menu, /showScannerEntry &&/);

const chrome = await read("frontend/src/app/AppChrome.tsx");
assert.match(chrome, /tableBadge/);
assert.match(chrome, /c24-table-chip/);

const food = await read("frontend/src/ui/FoodImage.tsx");
assert.match(food, /phase === "loading"/);
assert.match(food, /onError/);
assert.match(food, /c24-food-placeholder/);

const productCard = await read("frontend/src/menu/ProductCard.tsx");
assert.match(productCard, /FoodImage/);

const theme = await read("frontend/src/theme/theme.ts");
assert.match(theme, /cafe24\.panelTheme\./);
assert.match(theme, /isPanelEntry/);
assert.doesNotMatch(theme, /THEME_STORAGE_KEY = "cafe24\.theme"/);

const themeCtx = await read("frontend/src/theme/ThemeContext.tsx");
assert.match(themeCtx, /staff\/preferences/);
assert.match(themeCtx, /panelTheming/);

const prefsPhp = await read("wordpress/cafe24-core/includes/class-user-preferences.php");
assert.match(prefsPhp, /cafe24_panel_theme/);
assert.match(prefsPhp, /THEME_DARK/);

const restOps = await read("wordpress/cafe24-core/includes/class-rest-ops.php");
assert.match(restOps, /staff\/preferences/);
assert.match(restOps, /patch_preferences/);

const tokens = await read("frontend/src/styles/tokens.css");
assert.match(tokens, /html\[data-theme="dark"\]/);

const manage = await read("android/manage/src/ir/menucafe24/manage/MainActivity.java");
assert.match(manage, /cafe24_orders_v2/);
assert.match(manage, /Cafe24Native/);
assert.match(manage, /POST_NOTIFICATIONS/);
assert.match(manage, /FCM/);

const sw = await read("wordpress/cafe24-core/includes/class-rest-pwa.php");
assert.match(sw, /silent: false/);

console.log("PASS task42 source checks (table chip, scanner gate, theme prefs, FoodImage, native channel stub)");
