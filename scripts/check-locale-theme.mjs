import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import ts from "../frontend/node_modules/typescript/lib/typescript.js";

// Execute the actual modules, not a second implementation of their logic.
async function moduleAt(path) {
  const source = await readFile(new URL(path, import.meta.url), "utf8");
  const { outputText } = ts.transpileModule(source, { compilerOptions: { module: ts.ModuleKind.ESNext, target: ts.ScriptTarget.ES2022 } });
  return import(`data:text/javascript;base64,${Buffer.from(outputText).toString("base64")}`);
}
const locale = await moduleAt("../frontend/src/locale/resolve.ts");
const theme = await moduleAt("../frontend/src/theme/theme.ts");
for (const options of [{}, {search:"?lang=en",stored:"en",bootstrapLocale:"en"}]) assert.equal(locale.resolveInitialLocale(options), "fa");
for (const preference of ["light", "dark", "system"]) {
  assert.equal(theme.resolveTheme(preference), preference === "dark" ? "dark" : "light");
  assert.equal(theme.resolveInitialTheme(preference), "light");
}
for (const entry of ["staff", "admin"]) {
  assert.equal(theme.resolveInitialTheme("dark", entry, 7), "dark");
  assert.equal(theme.resolveInitialTheme("light", entry, 7), "light");
}
const { addLine, setProductQuantity, cartTotal } = await moduleAt("../frontend/src/menu/cartStore.ts");
const product = { id:1, name_fa:"قهوه", name_en:null, price_toman:110000, available:true, image:null };
const original = addLine(addLine([], product, 2, "بدون شکر"), product, 1, "");
const snapshot = JSON.stringify(original);
const reduced = setProductQuantity(original, product, 1);
assert.deepEqual(reduced.map(l => [l.quantity,l.note]), [[1,"بدون شکر"]]);
assert.equal(JSON.stringify(original), snapshot);
assert.equal(cartTotal(reduced),110000);
assert.deepEqual(setProductQuantity(original,product,0),[]);
assert.equal(setProductQuantity(original,product,999).reduce((n,l)=>n+l.quantity,0),5);
const large = addLine(addLine([],product,99,"اول"),product,51,"دوم");
assert.equal(setProductQuantity(large,product,149).reduce((n,l)=>n+l.quantity,0),5);
assert.equal(setProductQuantity(original,product,NaN),original);
assert.equal(setProductQuantity([], {...product,available:false},1).length,0);
assert.equal(setProductQuantity([],product,1)[0].quantity,1);
console.log("PASS: actual Persian/customer-light and panel-theme resolvers and product stepper (notes, immutability, zero, cap, unavailable)");
