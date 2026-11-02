import { cpSync, existsSync, mkdirSync, readFileSync, rmSync, writeFileSync } from "node:fs";
import { dirname, join, resolve } from "node:path";
import { fileURLToPath } from "node:url";

const root = resolve(dirname(fileURLToPath(import.meta.url)), "..");
const frontendDist = join(root, "frontend", "dist");
const themeAssets = join(root, "wordpress", "cafe24-theme", "assets", "dist");
const pluginAssets = join(root, "wordpress", "cafe24-core", "assets", "dist");
const fontSource = join(root, "assets", "fonts", "yekan-bakh");
const fontLicense = join(fontSource, "FontLicense.txt");

const fontFiles = [
  "YekanBakh-Regular.woff2",
  "YekanBakh-SemiBold.woff2",
  "YekanBakh-Bold.woff2",
  "YekanBakh-ExtraBold.woff2",
];

function resetDir(path) {
  rmSync(path, { recursive: true, force: true });
  mkdirSync(path, { recursive: true });
}

function readManifest() {
  const manifestPath = join(frontendDist, "manifest.json");
  if (!existsSync(manifestPath)) {
    throw new Error(`Missing Vite manifest at ${manifestPath}`);
  }
  return JSON.parse(readFileSync(manifestPath, "utf8"));
}

function copyBuiltTree(targetDir) {
  resetDir(targetDir);
  cpSync(frontendDist, targetDir, { recursive: true });
}

function copyFonts(targetDir) {
  const fontsDir = join(targetDir, "fonts");
  mkdirSync(fontsDir, { recursive: true });
  for (const file of fontFiles) {
    const from = join(fontSource, file);
    if (!existsSync(from)) {
      throw new Error(`Missing required font file: ${file}`);
    }
    cpSync(from, join(fontsDir, file));
  }
  if (existsSync(fontLicense)) {
    cpSync(fontLicense, join(fontsDir, "FontLicense.txt"));
  }
}

function writeFilteredManifest(targetDir, entries) {
  const full = readManifest();
  const filtered = {};
  for (const entry of entries) {
    const key = `src/entries/${entry}.tsx`;
    const item = full[key];
    if (!item) {
      throw new Error(`Manifest missing entry: ${key}`);
    }
    filtered[key] = item;
    if (Array.isArray(item.css)) {
      for (const cssFile of item.css) {
        const cssKey = Object.keys(full).find((candidate) => full[candidate]?.file === cssFile);
        if (cssKey && full[cssKey]) {
          filtered[cssKey] = full[cssKey];
        }
      }
    }
  }
  writeFileSync(join(targetDir, "manifest.json"), `${JSON.stringify(filtered, null, 2)}\n`);
}

if (!existsSync(frontendDist)) {
  throw new Error("frontend/dist missing. Run vite build first.");
}

copyBuiltTree(themeAssets);
copyBuiltTree(pluginAssets);
copyFonts(themeAssets);
copyFonts(pluginAssets);
writeFilteredManifest(themeAssets, ["menu", "staff", "ui-lab"]);
writeFilteredManifest(pluginAssets, ["admin"]);

console.log("Synced assets to theme and plugin dist folders.");
