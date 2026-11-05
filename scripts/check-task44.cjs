const assert = require('node:assert/strict');
const vm = require('node:vm');
const { buildSync } = require('../frontend/node_modules/esbuild');
const code = buildSync({entryPoints:['frontend/src/pwa/register.ts'],bundle:true,write:false,format:'iife',globalName:'Push',tsconfig:'frontend/tsconfig.json'}).outputFiles[0].text;
(async () => {
  let permission='default',token='test-token-A',previous='',prompts=0,status=200;
  const calls=[];
  const window={cafe24Bootstrap:{userId:44,restUrl:'https://example.test/wp-json/cafe24/v1/',nonce:'fixture'},Cafe24Native:{
    isNativeManageApp:()=>true,getPushPlatform:()=>'android-fcm',getPushToken:()=>token,
    getInstallationSecret:()=> 'a'.repeat(64),getPreviousPushToken:()=>previous,markPushTokenRegistered:t=>{previous=t;},
    getNotificationPermission:()=>permission,requestNotificationPermission:()=>{prompts++;permission='granted';},
  }};
  const context=vm.createContext({window,navigator:{userAgent:'wv'},URL,URLSearchParams,Headers,Response,CustomEvent:class {},setTimeout,clearTimeout,
    location:new URL('https://example.test/staff/'),
    fetch:async(url,opts)=>{calls.push({url,body:JSON.parse(opts.body)});return new Response(JSON.stringify(status===200?{data:{id:1}}:{code:'auth_required',message:'expired',data:{status}}),{status,headers:{'Content-Type':'application/json'}});},
  });
  vm.runInContext(code,context);
  const push=context.Push;
  assert.equal(await push.restoreStaffPushState(),'default');assert.equal(prompts,0);
  assert.equal(await push.subscribeStaffPush(),'subscribed');assert.equal(prompts,1);
  assert.equal(calls.at(-1).body.installation_secret,'a'.repeat(64));assert.equal(calls.at(-1).body.platform,'android');assert.equal(calls.at(-1).body.token,token);
  assert.equal(await push.restoreStaffPushState(),'subscribed');assert.equal(prompts,1);
  token='test-token-B';assert.equal(await push.restoreStaffPushState(),'subscribed');assert.equal(calls.at(-1).body.previous_token,'test-token-A');
  status=401;assert.equal(await push.restoreStaffPushState(),'auth_expired');
  permission='denied';assert.equal(await push.subscribeStaffPush(),'denied');assert.equal(prompts,1);
  console.log('PASS native bridge: gesture permission once, authenticated restore, token rotation, expired auth, denied state');
})().catch(e=>{console.error(e);process.exitCode=1;});
