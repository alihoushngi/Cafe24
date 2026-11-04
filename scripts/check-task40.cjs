/* Local-only regression: PLAYWRIGHT_MODULE=/path/to/playwright node scripts/check-task40.cjs */
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const { randomBytes } = require('node:crypto');
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || '/Users/ali/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
function php(code) {
  return execFileSync('docker', ['compose', 'exec', '-T', 'wordpress', 'php', '-r', `require '/var/www/html/wp-load.php'; if(wp_parse_url(home_url(),PHP_URL_HOST)!=='localhost')exit(1); ${code}`], {encoding:'utf8'});
}
(async () => {
 const password=randomBytes(24).toString('hex'), login='task40_'+randomBytes(5).toString('hex');
 const id=Number(php(`$id=wp_insert_user(['user_login'=>'${login}','user_pass'=>'${password}','role'=>'administrator']); if(is_wp_error($id))exit(1); echo $id;`));
 const ownerCreated=Number(php(`if(!get_user_by('login','blumy')){echo wp_insert_user(['user_login'=>'blumy','user_pass'=>wp_generate_password(32),'role'=>'administrator']);}`)) || 0;
 const browser=await chromium.launch({channel:'chrome',headless:true});
 try {
  const context=await browser.newContext({viewport:{width:320,height:844},serviceWorkers:'block'});
  const page=await context.newPage();
  await page.goto('http://localhost:8080/login?redirect_to='+encodeURIComponent('http://localhost:8080/staff/'));
  await assert.equal(await page.title(),'ورود | کافه ۲۴');
  assert.match(await page.locator('#loginform').getAttribute('action'),/\/login$/);
  assert.match(await page.locator('h1 a').evaluate(e=>getComputedStyle(e).backgroundImage),/brand\/logo.webp/);
  assert.match(await page.locator('body').evaluate(e=>getComputedStyle(e).fontFamily),/Yekan Bakh/);
  await page.waitForTimeout(350); // Core login's delayed focus clears the username field.
  await page.locator('#user_login').fill(login); await page.locator('#user_pass').fill('wrong-password'); await page.locator('#wp-submit').click();
  await page.locator('#login_error').waitFor();
  await page.waitForTimeout(350); // Core login's delayed focus clears the username field.
  await page.locator('#user_login').fill(login); await page.locator('#user_pass').fill(password); await page.locator('#wp-submit').click();
  await page.waitForURL(/\/(staff\/|wp-admin\/admin.php)/);
  assert.equal(await page.locator('#wpadminbar').count(),0);
  await page.goto('http://localhost:8080/wp-admin/profile.php');
  assert.equal(await page.locator('#wpadminbar').count(),0);
  assert.equal(await page.locator('html').evaluate(e=>getComputedStyle(e).paddingTop),'0px');
  const legacy=await page.request.get('http://localhost:8080/wp-login.php?action=lostpassword',{maxRedirects:0});
  assert.equal(legacy.status(),302); assert.match(legacy.headers().location,/\/login\?action=lostpassword$/);
  await page.goto('http://localhost:8080/login?action=lostpassword'); await page.locator('#lostpasswordform').waitFor();
  assert.match(await page.locator('#lostpasswordform').getAttribute('action'),/\/login\?action=lostpassword$/);
  await page.goto('http://localhost:8080/login?action=rp&key=invalid&login='+login); assert.match(page.url(),/\/login/);
  const cats=[{id:1,name_fa:'دسته موجود',name_en:null,parent_id:null,image:null,image_id:null,active:true,path_active:true,sort_order:0}];
  const products=Array.from({length:125},(_,i)=>({id:i+1,name_fa:'محصول '+(i+1),name_en:null,price_toman:100,status:'publish',available:true,categories:[1],primary_category_id:1,image:null,image_id:null,gallery:[],gallery_ids:[],sort_order:i}));
  await page.route('**/cafe24/v1/admin/products?*',r=>{const p=Number(new URL(r.request().url()).searchParams.get('page'));return r.fulfill({json:{data:products.slice((p-1)*100,p*100),meta:{total_pages:2}}})});
  await page.route('**/cafe24/v1/admin/categories**',r=>{
   if(r.request().method()==='POST'){const cat={...cats[0],...r.request().postDataJSON(),id:2};cats.push(cat);return r.fulfill({status:201,json:{data:cat}})}
   return r.fulfill({json:{data:cats,meta:{total_pages:1}}});
  });
  await page.goto('http://localhost:8080/staff/');
  await page.getByRole('button',{name:'کاتالوگ',exact:true}).click();
  await page.getByRole('button',{name:'افزودن محصول جدید',exact:true}).waitFor();
  assert.equal(await page.locator('.c24-table tbody tr').count(),125);
  assert(await page.locator('.c24-table-scroll').evaluate(e=>{e.scrollLeft=-10000;return e.scrollWidth>e.clientWidth && Math.abs(e.scrollLeft)>0 && document.documentElement.scrollWidth<=innerWidth}));
  await page.locator('.c24-table tbody tr').last().getByRole('button',{name:'ویرایش',exact:true}).click();
  await page.getByRole('dialog',{name:'ویرایش محصول',exact:true}).waitFor();
  assert.equal(await page.getByLabel('نام فارسی',{exact:true}).first().inputValue(),'محصول 125');
  await page.locator('dialog[open]').getByRole('button',{name:'بستن',exact:true}).click();
  const add=page.getByRole('button',{name:'افزودن محصول جدید',exact:true});
  assert.deepEqual(await add.evaluate(e=>({bg:getComputedStyle(e).backgroundColor,color:getComputedStyle(e).color})),{bg:'rgb(35, 35, 35)',color:'rgb(255, 255, 255)'});
  await add.click();
  await page.locator('dialog[open]').getByLabel('نام فارسی',{exact:true}).fill('پیش‌نویس حفظ شود');
  await page.locator('dialog[open]').getByRole('button',{name:'افزودن دسته‌بندی',exact:true}).click();
  const category=page.getByRole('dialog',{name:'افزودن دسته‌بندی',exact:true});
  await category.getByLabel('نام فارسی',{exact:true}).fill('دسته جدید');
  await category.getByRole('button',{name:'ایجاد دسته',exact:true}).click();
  const product=page.getByRole('dialog',{name:'محصول جدید',exact:true});
  await product.waitFor(); assert.equal(await product.getByLabel('نام فارسی',{exact:true}).inputValue(),'پیش‌نویس حفظ شود');
  await product.getByText('دسته جدید',{exact:true}).first().waitFor();
  assert(await product.getByRole('checkbox',{name:'دسته جدید',exact:true}).isChecked());
  await product.getByRole('button',{name:'بستن',exact:true}).click();
  await page.getByRole('button',{name:'بخش‌ها',exact:true}).click();
  await page.getByRole('menuitem',{name:'دسته‌بندی‌ها',exact:true}).click();
  assert.equal(await page.locator('.c24-table').count(),0);
  await page.getByRole('button',{name:'افزودن دسته‌بندی',exact:true}).click(); await category.waitFor();
  await category.getByRole('button',{name:'بستن',exact:true}).click();
  await page.goto('http://localhost:8080/staff/');
  const logout=await page.evaluate(()=>window.cafe24Bootstrap.logoutUrl);
  assert.match(logout,/\/login\?action=logout/);
  await page.goto(logout);
  await page.goto('http://localhost:8080/staff/');
  assert.match(page.url(),/\/login/);
  // Check blumy with signed local cookies, without changing that account.
  const owner=JSON.parse(php(`$u=get_user_by('login','blumy'); echo json_encode($u ? ['name'=>LOGGED_IN_COOKIE,'value'=>wp_generate_auth_cookie($u->ID,time()+600,'logged_in'),'url'=>'http://localhost:8080'] : null);`));
  assert(owner); await context.addCookies([owner]);await page.goto('http://localhost:8080/');assert.equal(await page.locator('#wpadminbar').count(),1);
  console.log('PASS task40: login/auth/reset routes; toolbar; 125-product paging and RTL scrolling; last edit; nested category draft retention; black actions; categories section');
 } finally { await browser.close(); php(`require_once ABSPATH.'wp-admin/includes/user.php'; wp_delete_user(${id}); ${ownerCreated ? `wp_delete_user(${ownerCreated});` : ''}`); }
})().catch(e=>{console.error(e);process.exitCode=1});
