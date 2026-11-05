const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const {chromium} = require(process.env.PLAYWRIGHT_MODULE || '/Users/ali/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
(async()=>{
 const browser=await chromium.launch({channel:'chrome',headless:true});
 try {
  for(const width of [320,390]) for(const inset of [0,21,34]) {
   const page=await browser.newPage({viewport:{width,height:844}});
   await page.setContent('<style>*{box-sizing:border-box}body{margin:0}</style><div class="c24-bottom-wrap"><button class="c24-cart-float">Cart</button><nav class="c24-bottom-nav"><button>Menu</button><button>Order</button></nav></div>');
   // Explicit safe-area simulation: desktop automation has no physical iPhone home indicator.
   await page.addStyleTag({content:readFileSync('frontend/src/menu/menu.css','utf8').replaceAll('env(safe-area-inset-bottom)',`${inset}px`)});
   const geometry=await page.evaluate(()=>{
    const nav=document.querySelector('nav'),button=nav.querySelector('button');
    return {bottom:nav.getBoundingClientRect().bottom,buttonBottom:button.getBoundingClientRect().bottom,padding:getComputedStyle(nav).paddingBottom};
   });
   assert.equal(geometry.bottom,844,'nav background must reach viewport bottom');
   assert.equal(geometry.padding,`${10+inset}px`);
   assert.equal(geometry.buttonBottom,844-10-inset,'home indicator clearance occurs once inside nav');
   await page.close();
  }
  console.log('PASS dock 320/390; simulated safe areas 0/21/34px; flush background, protected controls');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1});
