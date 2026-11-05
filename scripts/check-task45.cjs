const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || '/Users/ali/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
(async () => {
  const browser = await chromium.launch({channel:'chrome',headless:true});
  try {
    for (const width of [320,390]) {
      const page = await browser.newPage({viewport:{width,height:844}});
      for (const root of ['cafe24-root','cafe24-admin-root','media-modal']) {
        await page.setContent(`<style>input:focus{outline:1px auto blue;box-shadow:0 0 0 1px blue;border-color:blue}</style><div id="${root}" class="${root}"><section tabindex="-1">Section</section><button>Action</button><input aria-label="Name"></div><dialog class="c24-dialog" tabindex="-1"><button>Close</button><input aria-label="Sheet name"></dialog>`);
        await page.addStyleTag({content:readFileSync('frontend/src/styles/tokens.css','utf8')+readFileSync('frontend/src/styles/focus.css','utf8')});
        const style=selector=>page.locator(selector).first().evaluate(e=>{const s=getComputedStyle(e);return {outline:s.outlineStyle,color:s.outlineColor,shadow:s.boxShadow,border:s.borderColor,tap:s.webkitTapHighlightColor};});
        await page.locator('button').first().click();
        assert.equal((await style('button')).outline,'none');
        await page.locator('section').focus();assert.equal((await style('section')).outline,'none');
        await page.keyboard.press('Tab');
        assert.equal((await style('button')).outline,'solid');assert.equal((await style('button')).color,'rgb(129, 88, 62)');
        await page.locator('input').first().click();assert.equal((await style('input')).shadow,'none');assert.equal((await style('input')).border,'rgb(142, 131, 124)');
        await page.evaluate(()=>document.querySelector('dialog').showModal());
        await page.locator('dialog').focus();assert.equal((await style('dialog')).outline,'none');
        await page.keyboard.press('Tab');assert.equal((await style('dialog button')).outline,'solid');
        await page.evaluate(()=>document.documentElement.dataset.theme='dark');
        assert.equal((await style('dialog button')).color,'rgb(240, 201, 168)');
        assert.equal((await style('dialog button')).tap,'rgba(0, 0, 0, 0)');
      }
      await page.close();
    }
    console.log('PASS focus: 320/390 customer/admin, pointer, keyboard, section, modal, WordPress shadow/border, dark contrast, tap highlight');
  } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
