import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import ts from "../frontend/node_modules/typescript/lib/typescript.js";
async function module(path) {
  const source = await readFile(new URL(path, import.meta.url), "utf8");
  const { outputText } = ts.transpileModule(source, { compilerOptions: { module: ts.ModuleKind.ESNext, target: ts.ScriptTarget.ES2022 } });
  return import(`data:text/javascript;base64,${Buffer.from(outputText).toString("base64")}`);
}
const cart = await module("../frontend/src/menu/cartStore.ts");
const dates = await module("../frontend/src/locale/persianDate.ts");
const p = { id: 1, name_fa: "چای", name_en: null, price_toman: 100, available: true, quantity_limit: 5 };
let lines = cart.addLine([], p, 4, "");
lines = cart.addLine(lines, p, 4, "کم‌شیرین");
assert.deepEqual(lines.map(l => l.quantity), [4,1]);
assert.equal(cart.addLine(lines,p,1,"سوم").length,2);
assert.deepEqual(cart.setLineQuantity(lines,1,"",99).map(l => l.quantity),[4,1]);
assert.deepEqual(cart.setProductQuantity(lines,p,99).map(l => l.quantity),[4,1]);
assert.deepEqual(cart.setProductQuantity(lines,p,2).map(l => l.quantity),[2]);
assert.equal(cart.addLine([], { ...p, quantity_limit: 8 },99,"")[0].quantity,8);
assert.equal(cart.addLine([], { ...p, quantity_limit: undefined },99,"")[0].quantity,5);
assert.deepEqual(cart.addLine([],p,NaN,""),[]);
assert.deepEqual(cart.setLineQuantity(lines,1,"",NaN),lines);
assert.equal(dates.persianToTehranInput("۱۴۰۵/۰۸/۱۳ ۱۲:۳۰"),"2026-11-04T12:30");
assert.equal(dates.tehranInputToPersian("2026-11-04T12:30"),"1405/08/13 12:30");
assert.equal(dates.persianToTehranInput("۱۴۰۳/۱۲/۳۰ ۰۰:۰۰"),"2025-03-20T00:00");
assert.equal(dates.persianToTehranInput("۱۴۰۴/۱۲/۳۰ ۰۰:۰۰"),"");
for (const input of ["1405/13/1 12:00","1405/07/31 12:00","1405/1/1 24:00","2026-11-04","bad"]) assert.equal(dates.persianToTehranInput(input),"");
for (let year = 2020; year <= 2030; year++) for (let month = 1; month <= 12; month++) {
  const value = `${year}-${String(month).padStart(2,"0")}-20T23:59`;
  assert.equal(dates.persianToTehranInput(dates.tehranInputToPersian(value)), value);
}
console.log("task38: actual cart limits and Persian date round trips PASS");
