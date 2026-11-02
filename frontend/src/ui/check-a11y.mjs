/** Run: node frontend/src/ui/check-a11y.mjs */
import { build } from 'esbuild';
import { mkdtempSync, writeFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { execFileSync } from 'node:child_process';
import process from 'node:process';

const frontend = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const folder = mkdtempSync(resolve(tmpdir(), 'cafe24-a11y-'));
try {
  const contents = `import React from 'react';
import {renderToStaticMarkup} from 'react-dom/server';
import assert from 'node:assert/strict';
import {Input} from './src/ui/Input';
import {Search} from './src/ui/Search';
import {QuantityControl} from './src/ui/QuantityControl';
const html=renderToStaticMarkup(<><Input label="First" hint="Hint" error="Error"/><Input label="Second"/><Search label="Search one" clearLabel="Clear"/><Search label="Search two" clearLabel="Clear"/></>);
const ids=[...html.matchAll(/<input[^>]* id="([^"]+)"/g)].map(x=>x[1]);
assert.equal(ids.length,4);assert.equal(new Set(ids).size,4);
const errorId=html.match(/aria-describedby="([^"]+)"/)[1];
assert.equal(errorId.includes('hint'),false);assert.ok(html.includes('id="'+errorId+'"'));
const qty=renderToStaticMarkup(<QuantityControl value={2} disabled label="Quantity" decreaseLabel="Less" increaseLabel="More" onChange={()=>{}}/>);
assert.equal([...qty.matchAll(/disabled=""/g)].length,2);
console.log('PASS unique field/search IDs, valid error description, disabled quantity controls');`;
  const result = await build({stdin:{contents,resolveDir:frontend,loader:'tsx'},bundle:true,platform:'node',format:'cjs',write:false,jsx:'automatic',tsconfig:resolve(frontend,'tsconfig.json')});
  const check = resolve(folder, 'check.cjs');
  writeFileSync(check, result.outputFiles[0].text);
  execFileSync(process.execPath, [check], {stdio:'inherit'});
} finally {
  rmSync(folder, {recursive:true,force:true});
}
