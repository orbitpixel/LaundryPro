'use strict';
// Fast isolated regression tests for the browser controller; HTTP/DB and layout
// are exercised separately by integration.py and the Playwright smoke suite.
const assert=require('node:assert/strict');
const vm=require('node:vm');
const fs=require('node:fs');
const path=require('node:path');
const source=fs.readFileSync(path.join(__dirname,'../public/assets/pwa.js'),'utf8');
const chromeAndroid='Mozilla/5.0 (Linux; Android 14; Pixel 7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Mobile Safari/537.36';
const safariIOS='Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1';
const safariMac='Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Safari/605.1.15';
function element(){
    const listeners={};
    return {hidden:true,open:false,addEventListener:(name,fn)=>listeners[name]=fn,
        click:()=>listeners.click?.(),showModal(){this.open=true;},close(){this.open=false;}};
}
function browser({userAgent=chromeAndroid,platform='',maxTouchPoints=0,active=false,standalone=false,dbReady=true,state,storage=new Map()}={}){
    const now=1700000000000;
    const events={};
    const card=element(),dialog=element(),add=element(),later=element(),gotIt=element(),instructions=element();
    const calls=[];
    state=state||{installed:false,dismissed_until:0};
    card.querySelector=s=>s==='[data-install-button]'?add:later;
    dialog.querySelector=s=>s==='[data-install-dismiss]'?gotIt:instructions;
    const window={isSecureContext:true,addEventListener:(name,fn)=>events[name]=fn};
    const document={
        body:{dataset:{pwaWorker:'/sw.js',pwaStateUrl:'/state',pwaCsrf:'fake',pwaCustomer:active?'1':'0'},classList:{toggle(){}}},
        querySelector:s=>!active?(s==='[data-install-card]'?card:dialog):null
    };
    const context={
        window,document,navigator:{userAgent,platform,maxTouchPoints},location:{href:'https://example.test/'},matchMedia:()=>({matches:standalone}),
        URL,URLSearchParams,AbortController,Date:{now:()=>now},
        localStorage:{getItem:k=>storage.get(k),setItem:(k,v)=>storage.set(k,v)},
        setTimeout:()=>1,clearTimeout(){},
        fetch:async(_url,request)=>{
            const action=request.body.get('action');calls.push(action);
            if(dbReady){
                if(['add','not_now'].includes(action))state.dismissed_until=now/1000+86400;
                if(action==='installed')state.installed=true;
                if(action==='available')state.installed=false;
            }
            return {ok:true,status:200,json:async()=>({ready:dbReady,active_session:active,...state})};
        }
    };
    vm.runInNewContext(source,context);
    return {card,dialog,add,later,gotIt,instructions,events,calls,state,storage,flush:()=>new Promise(resolve=>setImmediate(resolve))};
}
(async()=>{
    const first=browser();await first.flush();
    assert.equal(first.card.hidden,false);
    assert.equal(first.dialog.open,false);
    first.later.click();assert.equal(first.card.hidden,true);await first.flush();
    assert.deepEqual(first.calls,['status','not_now']);assert.equal(first.state.dismissed_until,1700086400);
    const reload=browser({state:first.state});await reload.flush();assert.equal(reload.card.hidden,true);
    const expired=browser({state:{installed:false,dismissed_until:1699999999}});await expired.flush();
    assert.equal(expired.card.hidden,false);
    let prompts=0;
    expired.events.beforeinstallprompt({preventDefault(){},prompt:async()=>{prompts++;},userChoice:Promise.resolve({outcome:'accepted'})});
    expired.add.click();assert.equal(expired.card.hidden,true);await expired.flush();
    assert.equal(prompts,1);assert.equal(expired.state.installed,false);
    expired.events.appinstalled();await expired.flush();assert.equal(expired.state.installed,true);
    const installed=browser({state:{installed:true,dismissed_until:0}});await installed.flush();assert.equal(installed.card.hidden,true);
    installed.events.beforeinstallprompt({preventDefault(){}});await installed.flush();assert.equal(installed.card.hidden,false);
    const manual=browser({dbReady:false});await manual.flush();manual.add.click();await manual.flush();
    assert.equal(manual.card.hidden,true);assert.equal(manual.dialog.open,true);assert.match(manual.instructions.textContent,/browser menu/);
    manual.gotIt.click();assert.equal(manual.dialog.open,false);
    const fallback=browser({dbReady:false,storage:manual.storage});await fallback.flush();assert.equal(fallback.card.hidden,true);
    const signed=browser({active:true});await signed.flush();assert.equal(signed.card.hidden,true);
    const opened=browser({standalone:true});await opened.flush();assert.equal(opened.card.hidden,true);assert.equal(opened.state.installed,true);
    // Safari takes the manual Share-menu route, even if a native prompt event
    // is simulated by the testing engine. Both choices still snooze the banner.
    const safari=browser({userAgent:safariIOS});await safari.flush();
    assert.equal(safari.card.hidden,false);
    let safariPrompts=0;
    safari.events.beforeinstallprompt({preventDefault(){},prompt:async()=>{safariPrompts++;}});
    safari.add.click();await safari.flush();
    assert.equal(safariPrompts,0);
    assert.equal(safari.card.hidden,true);
    assert.match(safari.instructions.textContent,/In Safari, tap Share.*Add to Home Screen/);
    assert.match(safari.instructions.textContent,/Edit Actions/);
    assert.equal(safari.state.installed,false);
    assert.equal(safari.state.dismissed_until,1700086400);
    const safariDismiss=browser({userAgent:safariIOS});await safariDismiss.flush();
    safariDismiss.later.click();await safariDismiss.flush();
    assert.deepEqual(safariDismiss.calls,['status','not_now']);
    const ipad=browser({userAgent:safariMac,platform:'MacIntel',maxTouchPoints:5});await ipad.flush();
    assert.equal(ipad.card.hidden,false,'iPadOS Safari with desktop UA');
    const standaloneIOS=browser({userAgent:safariIOS.replace(/Safari\/[\d.]+/,''),standalone:true});
    await standaloneIOS.flush();
    assert.equal(standaloneIOS.card.hidden,true);
    assert.equal(standaloneIOS.state.installed,true);
    const unsupported=[
        {userAgent:safariMac,platform:'MacIntel',maxTouchPoints:0},
        {userAgent:chromeAndroid.replace('Android 14; Pixel 7','X11; Linux x86_64').replace(' Mobile','')},
        {userAgent:chromeAndroid+' SamsungBrowser/27.0'},
        {userAgent:chromeAndroid+' EdgA/130.0'},
        {userAgent:chromeAndroid+' OPR/84.0'},
        {userAgent:chromeAndroid.replace('Chrome/130.0.0.0','Firefox/130.0')},
        {userAgent:chromeAndroid.replace('Pixel 7)','Pixel 7; wv)').replace('Chrome/','Version/4.0 Chrome/')},
        {userAgent:chromeAndroid+' Instagram 350.0'},
        {userAgent:safariIOS.replace('Version/18.0','CriOS/130.0')},
        {userAgent:safariIOS.replace('Version/18.0','FxiOS/130.0')},
        {userAgent:safariIOS.replace('Version/18.0','EdgiOS/130.0')},
        {userAgent:safariIOS+' FBAN/FBIOS;FBAV/400.0'}
    ];
    for(const options of unsupported){
        const other=browser(options);await other.flush();
        assert.equal(other.card.hidden,true,options.userAgent+' must not show a custom install section');
        assert.deepEqual(other.calls,[],'No guest reminder tracking for unsupported browser');
        let prevented=false;
        other.events.beforeinstallprompt({preventDefault(){prevented=true;}});
        assert.equal(prevented,false,'Leave unsupported browsers native controls untouched');
    }
    console.log('PWA controller checks passed: Android Chrome, iOS/iPadOS Safari, unsupported browsers, native/manual install, expiry, DB fallback, installed and active modes.');
})().catch(error=>{console.error(error);process.exitCode=1;});
