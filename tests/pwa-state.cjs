'use strict';
// Fast isolated regression tests for the browser controller; HTTP/DB and layout
// are exercised separately by integration.py and the Playwright smoke suite.
const assert=require('node:assert/strict');
const vm=require('node:vm');
const fs=require('node:fs');
const path=require('node:path');
const source=fs.readFileSync(path.join(__dirname,'../public/assets/pwa.js'),'utf8');
function element(){
    const listeners={};
    return {hidden:true,open:false,addEventListener:(name,fn)=>listeners[name]=fn,
        click:()=>listeners.click?.(),showModal(){this.open=true;},close(){this.open=false;}};
}
function browser({mobile=true,active=false,standalone=false,dbReady=true,state,storage=new Map()}={}){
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
        window,document,navigator:{userAgent:mobile?'Android':'desktop'},location:{href:'https://example.test/'},matchMedia:()=>({matches:standalone}),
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
    const desktop=browser({mobile:false});await desktop.flush();assert.equal(desktop.card.hidden,true);
    console.log('PWA controller checks passed: sticky banner, both actions, expiry, DB/local fallback, native event, manual instructions, installed and active modes.');
})().catch(error=>{console.error(error);process.exitCode=1;});
