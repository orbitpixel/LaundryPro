'use strict';
const assert=require('node:assert/strict');
const path=require('node:path');
const android='Mozilla/5.0 (Linux; Android 14; Pixel 7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/125.0.0.0 Mobile Safari/537.36';
const iphone='Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1';
const ipad='Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Safari/605.1.15';

async function checkLoginInstallBanner(browser,base,signedInStorage,out){
    async function mobileContext(userAgent=android,storageState,standalone=false,desktopIPad=false){
        const context=await browser.newContext({userAgent,isMobile:true,hasTouch:true,viewport:{width:390,height:844},storageState});
        await context.addInitScript(({standalone,desktopIPad})=>{
            // Use controlled prompt events rather than Chromium's own native UI.
            window.addEventListener('beforeinstallprompt',event=>{
                if(event.isTrusted){event.preventDefault();event.stopImmediatePropagation();}
            },true);
            if(standalone)Object.defineProperty(navigator,'standalone',{value:true});
            if(desktopIPad){
                Object.defineProperty(navigator,'platform',{value:'MacIntel'});
                Object.defineProperty(navigator,'maxTouchPoints',{value:5});
            }
        },{standalone,desktopIPad});
        return context;
    }
    async function status(page){
        return page.evaluate(async()=>{
            const {pwaStateUrl,pwaCsrf}=document.body.dataset;
            const response=await fetch(pwaStateUrl,{method:'POST',body:new URLSearchParams({csrf:pwaCsrf,action:'status'})});
            return response.json();
        });
    }
    async function waitForStatus(page,predicate){
        for(let attempt=0;attempt<30;attempt++){
            const state=await status(page);
            if(predicate(state))return state;
            await page.waitForTimeout(100);
        }
        assert.fail('Expected persisted PWA device state');
    }
    const chrome=await mobileContext();
    try{
        const page=await chrome.newPage();
        await page.goto(base+'login',{waitUntil:'domcontentloaded'});
        const bar=page.locator('[data-install-card]');
        await bar.waitFor({state:'visible'});
        assert.equal(await page.getByRole('dialog').isVisible(),false,'No automatic popup');
        assert.equal(await bar.evaluate(el=>getComputedStyle(el).position),'fixed');
        assert.equal(await bar.evaluate(el=>Math.round(el.getBoundingClientRect().bottom)),844);
        await page.setViewportSize({width:320,height:700});
        assert.ok(await bar.evaluate(el=>el.scrollWidth<=el.clientWidth));
        await page.setViewportSize({width:390,height:844});
        if(out)await page.screenshot({path:path.join(out,'customer-login-install-sticky.png')});
        await bar.getByRole('button',{name:'Not now',exact:true}).click();
        await bar.waitFor({state:'hidden'});
        const dismissed=await waitForStatus(page,s=>s.dismissed_until>Date.now()/1000);
        assert.equal(dismissed.installed,false);
        assert.ok(dismissed.dismissed_until-Date.now()/1000>86380);
        await page.evaluate(()=>localStorage.clear());
        await page.reload({waitUntil:'domcontentloaded'});
        await waitForStatus(page,s=>s.dismissed_until===dismissed.dismissed_until);
        await page.waitForTimeout(300);
        assert.equal(await bar.isVisible(),false,'DB snooze survives local storage clearing');
        // Expiry simulation: advance the browser clock beyond the persisted deadline.
        await page.clock.setFixedTime(new Date((dismissed.dismissed_until+1)*1000));
        await page.reload({waitUntil:'domcontentloaded'});
        await bar.waitFor({state:'visible'});
    }finally{await chrome.close();}

    const native=await mobileContext();
    try{
        const page=await native.newPage();
        await page.goto(base+'login',{waitUntil:'domcontentloaded'});
        const bar=page.locator('[data-install-card]');
        await bar.waitFor({state:'visible'});
        await page.evaluate(()=>{
            window.installPromptCalls=0;
            const event=new Event('beforeinstallprompt',{cancelable:true});
            event.prompt=async()=>{window.installPromptCalls++;};
            event.userChoice=Promise.resolve({outcome:'accepted'});
            window.dispatchEvent(event);
        });
        assert.equal(await page.evaluate(()=>window.installPromptCalls),0,'No browser prompt before a click');
        await bar.getByRole('button',{name:'Add to Home Screen',exact:true}).click();
        await bar.waitFor({state:'hidden'});
        assert.equal(await page.evaluate(()=>window.installPromptCalls),1);
        const clicked=await waitForStatus(page,s=>s.dismissed_until>Date.now()/1000);
        assert.equal(clicked.installed,false,'Click and acceptance are not installation confirmation');
        await page.evaluate(()=>window.dispatchEvent(new Event('appinstalled')));
        await waitForStatus(page,s=>s.installed===true);
        await page.evaluate(()=>localStorage.clear());
        await page.reload({waitUntil:'domcontentloaded'});
        await page.clock.setFixedTime(new Date((clicked.dismissed_until+2)*1000));
        await waitForStatus(page,s=>s.installed===true);
        assert.equal(await bar.isVisible(),false,'Actual installation stays hidden beyond 24 hours');
    }finally{await native.close();}

    const safari=await mobileContext(iphone);
    try{
        const page=await safari.newPage();
        await page.goto(base+'login',{waitUntil:'domcontentloaded'});
        const bar=page.locator('[data-install-card]');
        await bar.waitFor({state:'visible'});
        await page.evaluate(()=>{
            window.safariPromptCalls=0;
            const event=new Event('beforeinstallprompt',{cancelable:true});
            event.prompt=async()=>{window.safariPromptCalls++;};
            window.dispatchEvent(event);
        });
        await bar.getByRole('button',{name:'Add to Home Screen',exact:true}).click();
        await bar.waitFor({state:'hidden'});
        assert.equal(await page.evaluate(()=>window.safariPromptCalls),0,'Safari uses manual steps, not Android native prompt');
        const dialog=page.getByRole('dialog');
        await dialog.waitFor({state:'visible'});
        assert.match(await dialog.textContent(),/In Safari, tap Share.*Add to Home Screen/);
        await dialog.getByRole('button',{name:'Got it'}).click();
        await dialog.waitFor({state:'hidden'});
        assert.equal((await waitForStatus(page,s=>s.dismissed_until>Date.now()/1000)).installed,false);
    }finally{await safari.close();}

    const tablet=await mobileContext(ipad,undefined,false,true);
    try{
        const page=await tablet.newPage();
        await page.goto(base+'login',{waitUntil:'domcontentloaded'});
        await page.locator('[data-install-card]').waitFor({state:'visible'});
    }finally{await tablet.close();}

    // Mobile browsers other than the two supported targets must not show
    // the custom banner, even at exactly the same mobile viewport width.
    for(const agent of [android+' SamsungBrowser/27.0',iphone.replace('Version/18.0','CriOS/130.0'),android.replace('Chrome/125.0.0.0','Firefox/130.0')]){
        const other=await mobileContext(agent);
        try{
            const page=await other.newPage();
            await page.goto(base+'login',{waitUntil:'domcontentloaded'});
            await page.waitForFunction(()=>document.readyState==='complete');
            assert.equal(await page.locator('[data-install-card]').isVisible(),false,'Unsupported browser: '+agent);
        }finally{await other.close();}
    }

    const standalone=await mobileContext(iphone,undefined,true);
    try{
        const page=await standalone.newPage();
        const installedResponse=page.waitForResponse(r=>r.url().includes('r=pwa-install-state')&&r.request().postData()?.includes('action=installed'));
        await page.goto(base+'login',{waitUntil:'domcontentloaded'});
        await installedResponse;
        await waitForStatus(page,s=>s.installed===true);
        assert.equal(await page.locator('[data-install-card]').isVisible(),false);
    }finally{await standalone.close();}

    const signedIn=await mobileContext(android,signedInStorage);
    try{
        const page=await signedIn.newPage();
        await page.goto(base+'login',{waitUntil:'domcontentloaded'});
        assert.match(page.url(),/r=dashboard/);
        assert.equal(await page.locator('[data-install-card]').count(),0);
        assert.equal(await page.locator('[data-install-dialog]').count(),0);
    }finally{await signedIn.close();}

    const guest=await mobileContext();
    try{
        const page=await guest.newPage();
        for(const route of ['owner-login','register']){
            await page.goto(base+route,{waitUntil:'domcontentloaded'});
            assert.equal(await page.locator('[data-install-card]').count(),0);
        }
    }finally{await guest.close();}
    console.log('PWA browser targeting: Android Chrome native click, iOS/iPadOS Safari manual steps, unsupported browser suppression, database snooze/expiry and active session checks passed.');
}
module.exports={checkLoginInstallBanner};
