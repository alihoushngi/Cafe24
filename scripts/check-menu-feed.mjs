import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import ts from "../frontend/node_modules/typescript/lib/typescript.js";
const source = await readFile(new URL("../frontend/src/menu/menuFeed.ts", import.meta.url), "utf8");
const { outputText } = ts.transpileModule(source, { compilerOptions: { module: ts.ModuleKind.ESNext, target: ts.ScriptTarget.ES2022 } });
const { menuCategories, nextMenuPage } = await import(`data:text/javascript;base64,${Buffer.from(outputText).toString("base64")}`);
const category = (id, parent_id = null, sort_order = id) => ({ id, parent_id, sort_order });
const categories = [category(3), category(2, 1), category(1), category(4)];
const ordered = menuCategories(categories, null);
assert.deepEqual(ordered.map(c => c.id), [1, 2, 3, 4]);
assert.deepEqual(menuCategories(categories, 1).map(c => c.id), [1, 2]);
assert.deepEqual(menuCategories(categories, 99), []);
assert.deepEqual(menuCategories([category(1, 2), category(2, 1)], 1).map(c => c.id), [1, 2]);
const p = (id, primary_category_id, categories) => ({ id, primary_category_id, categories });
const requests = [];
const fetchPage = async params => {
  const key = `${params.get("category_id")}/${params.get("page")}`;
  requests.push(key);
  assert.equal(params.get("search"), "چای");
  return {
    data: ({ "1/1": [p(10, 1, [1]), p(20, 2, [2])], "1/2": [p(11, 1, [1])], "2/1": [p(20, 2, [2])], "3/1": [p(10, 1, [1, 3]), p(30, 999, [3])], "4/1": [] })[key],
    meta: { total_pages: key.startsWith("1/") ? 2 : 1 },
  };
};
let cursor = { category: 0, page: 1 };
const groups = [];
while (cursor.category < ordered.length) {
  const result = await nextMenuPage(ordered, cursor, "چای", fetchPage);
  if (result.group) groups.push([result.group.category.id, result.group.products.map(p => p.id)]);
  cursor = result.next;
}
assert.deepEqual(groups, [[1, [10]], [1, [11]], [2, [20]], [3, [30]]]);
assert.deepEqual(requests, ["1/1", "1/2", "2/1", "3/1", "4/1"]);
// Failure leaves the caller's cursor intact, so retry cannot skip an API page.
const retryCursor = { category: 0, page: 2 };
await assert.rejects(nextMenuPage(ordered, retryCursor, "چای", async () => { throw new Error("offline"); }));
assert.deepEqual(retryCursor, { category: 0, page: 2 });
const retry = await nextMenuPage(ordered, retryCursor, "چای", fetchPage);
assert.deepEqual(retry.group.products.map(p => p.id), [11]);
// A product whose primary is outside the selected subtree stays discoverable there.
const filtered = await nextMenuPage(menuCategories(categories, 3), { category: 0, page: 1 }, "چای", fetchPage);
assert.deepEqual(filtered.group.products.map(p => p.id), [10, 30]);
console.log("PASS: hierarchy/order, page boundary, primary ownership, fallback, selected category, empty/end, retry and search propagation");
