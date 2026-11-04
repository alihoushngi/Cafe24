/**
 * StrictMode regression for useMenuFeed soft refresh reconciliation.
 * Exercises the actual TypeScript hook + menuFeed under React 18 StrictMode.
 */
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { createRequire } from "node:module";
import { fileURLToPath } from "node:url";
import { dirname, join } from "node:path";

const root = join(dirname(fileURLToPath(import.meta.url)), "..");
const require = createRequire(join(root, "frontend/package.json"));
const ts = require(join(root, "frontend/node_modules/typescript"));
const { chromium } = require("/Users/ali/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright");

const compile = (rel) =>
  ts.transpileModule(readFileSync(join(root, rel), "utf8"), {
    compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2020 },
  }).outputText;

const browser = await chromium.launch({ channel: "chrome", headless: true });
try {
  const page = await browser.newPage();
  await page.setContent('<div id="root"></div>');
  await page.addScriptTag({ path: join(root, "frontend/node_modules/react/umd/react.development.js") });
  await page.addScriptTag({ path: join(root, "frontend/node_modules/react-dom/umd/react-dom.development.js") });
  await page.addScriptTag({
    content: `window.feedModule={exports:{}}; ((exports)=>{${compile("frontend/src/menu/menuFeed.ts")}})(feedModule.exports);`,
  });
  await page.addScriptTag({
    content: `
window.reviewGeneration=1; window.emptyFeed=false;
window.api={
  fetchCategories:async()=>({data:[{id:1,parent_id:null,sort_order:1},{id:2,parent_id:null,sort_order:2}]}),
  fetchProducts:async(params)=>{
    const id=Number(params.get('category_id'));
    return {data:window.emptyFeed?[]:[{id:id,primary_category_id:id,categories:[id],price_toman:window.reviewGeneration*100}],meta:{total_pages:1}};
  }
};
window.hookModule={exports:{}};
((exports,require)=>{${compile("frontend/src/menu/useMenuFeed.ts")}})(hookModule.exports,n=>n==='react'?React:n==='./menuFeed'?feedModule.exports:api);
window.refreshCount=0;
function Probe(){
  window.feed=hookModule.exports.useMenuFeed(null,'',window.refreshCount);
  return React.createElement('pre',null,JSON.stringify(window.feed.groups));
}
window.root=ReactDOM.createRoot(document.getElementById('root'));
window.renderProbe=()=>root.render(React.createElement(React.StrictMode,null,React.createElement(Probe)));
renderProbe();
`,
  });

  await page.waitForFunction(() => window.feed?.groups.length === 1);
  await page.evaluate(() => window.feed.loadMore());
  await page.waitForFunction(() => window.feed.groups.length === 2);
  const before = await page.evaluate(() =>
    window.feed.groups.map((g) => g.products.map((p) => ({ id: p.id, price: p.price_toman }))),
  );
  assert.deepEqual(before, [[{ id: 1, price: 100 }], [{ id: 2, price: 100 }]]);

  await page.evaluate(() => {
    window.emptyFeed = true;
    window.refreshCount += 1;
    window.renderProbe();
  });
  await page.waitForFunction(() => window.feed && !window.feed.loading && window.feed.groups.length === 0);
  const empty = await page.evaluate(() => ({
    groups: window.feed.groups.length,
    hasMore: window.feed.hasMore,
    error: window.feed.error,
  }));
  assert.deepEqual(empty, { groups: 0, hasMore: false, error: false });

  await page.evaluate(() => {
    window.emptyFeed = false;
    window.reviewGeneration = 2;
    window.refreshCount += 1;
    window.renderProbe();
  });
  await page.waitForFunction(() => window.feed?.groups[0]?.products[0]?.price_toman === 200);
  await page.evaluate(() => window.feed.loadMore());
  await page.waitForFunction(() => window.feed.groups.length === 2 && window.feed.groups[1]?.products[0]?.price_toman === 200);
  const priced = await page.evaluate(() =>
    window.feed.groups.map((g) => g.products.map((p) => ({ id: p.id, price: p.price_toman }))),
  );
  assert.deepEqual(priced, [[{ id: 1, price: 200 }], [{ id: 2, price: 200 }]]);
  console.log("PASS: useMenuFeed StrictMode soft refresh clears empty feeds and replaces updated prices");
} finally {
  await browser.close();
}
