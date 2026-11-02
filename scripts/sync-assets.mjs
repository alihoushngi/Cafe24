import { cpSync, existsSync, mkdirSync, rmSync } from "node:fs";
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

if (!existsSync(frontendDist)) {
  throw new Error("frontend/dist missing. Run vite build first.");
}

copyBuiltTree(themeAssets);
copyBuiltTree(pluginAssets);
copyFonts(themeAssets);
copyFonts(pluginAssets);
// Preserve imported chunk metadata: PHP resolves shared CSS recursively.

console.log("Synced assets to theme and plugin dist folders.");
