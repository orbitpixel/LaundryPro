'use strict';
const assert=require('node:assert/strict');
const path=require('node:path');

const iphone='Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1';
const android='Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Mobile Safari/537.36';

async function checkInstallPopup(browser,dashboardUrl,storageState,out){
    async function mobileContext(userAgent,standalone=false){
        const context=await browser.newContext({userAgent,isMobile:true,hasTouch:true,viewport:{width:320,height:700},storageState});
        await context.addInitScript(standalone=>{
            // Browser installation is not available consistently in headless CI.
            // Simulate the documented native event below; leave actual UI logic intact.
            window.addEventListener('beforeinstallprompt',event=>{
                if(event.isTrusted){event.preventDefault();event.stopImmediatePropagation();}
            },true);
            if(standalone)Object.defineProperty(navigator,'standalone',{value:true});
        },standalone);
        return context;
    }
    const ios=await mobileContext(iphone);
    try{
        const page=await ios.newPage();
        await page.goto(dashboardUrl,{waitUntil:'domcontentloaded'});
        const popup=page.getByRole('dialog');
        await popup.waitFor({state:'visible'});
        assert.match(await popup.locator('[data-install-instructions]').textContent(),/Share.*Add to Home Screen.*Open as Web App/);
        assert.ok(await popup.getByRole('button',{name:'Got it',exact:true}).isVisible());
        assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),true,'Install sheet does not overflow 320px');
        if(out)await page.screenshot({path:path.join(out,'customer-install-ios.png')});
        await popup.getByRole('button',{name:'Not now',exact:true}).click();
        await popup.waitFor({state:'hidden'});
        await page.reload({waitUntil:'domcontentloaded'});
        await page.waitForTimeout(1600);
        assert.equal(await popup.isVisible(),false,'Dismissed popup is snoozed after refresh');
        await page.locator('[data-install-button]').click();
        await popup.waitFor({state:'visible'});
        await page.keyboard.press('Escape');
        await popup.waitFor({state:'hidden'});
        assert.equal(await page.locator('[data-install-card]').isVisible(),true,'Manual install card remains available');
    }finally{await ios.close();}

    const chrome=await mobileContext(android);
    try{
        const page=await chrome.newPage();
        await page.goto(dashboardUrl,{waitUntil:'domcontentloaded'});
        await page.locator('[data-install-card]').waitFor({state:'visible'});
        await page.evaluate(()=>{
            window.installPromptCalls=0;
            const event=new Event('beforeinstallprompt',{cancelable:true});
            event.prompt=async()=>{window.installPromptCalls++;};
            event.userChoice=Promise.resolve({outcome:'accepted'});
            window.dispatchEvent(event);
        });
        const popup=page.getByRole('dialog');
        await popup.waitFor({state:'visible'});
        assert.equal(await page.evaluate(()=>window.installPromptCalls),0,'No native prompt without customer interaction');
        assert.equal(await popup.locator('[data-install-instructions]').isVisible(),false,'Manual steps are hidden when native install is available');
        if(out)await page.screenshot({path:path.join(out,'customer-install-android.png')});
        await popup.getByRole('button',{name:'Add to Home Screen',exact:true}).click();
        await page.locator('[data-install-card]').waitFor({state:'hidden'});
        assert.equal(await page.evaluate(()=>window.installPromptCalls),1,'Native install runs once on explicit action');
        await page.reload({waitUntil:'domcontentloaded'});
        await page.waitForTimeout(1600);
        assert.equal(await page.locator('[data-install-card]').isVisible(),false,'Accepted installation suppresses reminders');
        assert.equal(await popup.isVisible(),false);
    }finally{await chrome.close();}

    const installed=await mobileContext(iphone,true);
    try{
        const page=await installed.newPage();
        await page.goto(dashboardUrl,{waitUntil:'domcontentloaded'});
        await page.waitForTimeout(1600);
        assert.equal(await page.locator('[data-install-card]').isVisible(),false,'Standalone mode hides the install card');
        assert.equal(await page.getByRole('dialog').isVisible(),false,'No popup in already-installed mode');
    }finally{await installed.close();}
    console.log('PWA mobile popup: iOS instructions, Android native prompt, snooze, manual reopening, Escape and installed-mode checks passed.');
}
// Regression: the install sheet must work before login and share its dismissal
// state with the authenticated dashboard in the same mobile browser.
async function checkLoginInstallPopup(browser,base,phone,password,out){
    const context=await browser.newContext({userAgent:android,isMobile:true,hasTouch:true,viewport:{width:390,height:844}});
    await context.addInitScript(()=>{
        // Force the manual fallback initially, then simulate native eligibility.
        window.addEventListener('beforeinstallprompt',event=>{
            if(event.isTrusted){event.preventDefault();event.stopImmediatePropagation();}
        },true);
    });
    try{
        const page=await context.newPage();
        await page.bringToFront();
        await page.goto(base+'owner-login',{waitUntil:'domcontentloaded'});
        assert.equal(await page.locator('[data-install-dialog]').count(),0,'Owner sign-in has no customer popup');
        await page.goto(base+'login',{waitUntil:'domcontentloaded'});
        const popup=page.getByRole('dialog');
        await popup.waitFor({state:'visible'});
        assert.match(await popup.locator('[data-install-instructions]').textContent(),/browser menu.*Add to Home screen/);
        assert.equal(await page.locator('[data-install-dialog]').count(),1);
        if(out)await page.screenshot({path:path.join(out,'customer-login-install-android.png')});
        await page.evaluate(()=>{
            window.installPromptCalls=0;
            const event=new Event('beforeinstallprompt',{cancelable:true});
            event.prompt=async()=>{window.installPromptCalls++;};
            event.userChoice=Promise.resolve({outcome:'accepted'});
            window.dispatchEvent(event);
        });
        await popup.getByRole('button',{name:'Add to Home Screen',exact:true}).waitFor({state:'visible'});
        assert.equal(await page.evaluate(()=>window.installPromptCalls),0,'Native prompt requires an explicit click');
        await popup.getByRole('button',{name:'Not now',exact:true}).click();
        await popup.waitFor({state:'hidden'});
        await page.locator('#phone').fill(phone);
        await page.locator('#password').fill(password);
        await page.locator('#remember').uncheck();
        await Promise.all([page.waitForURL(url=>url.searchParams.get('r')==='dashboard'),page.getByRole('button',{name:'Sign in',exact:true}).click()]);
        await page.locator('[data-install-card]').waitFor({state:'visible'});
        await page.waitForTimeout(1600);
        assert.equal(await popup.isVisible(),false,'Login dismissal is honored on the dashboard');
        await page.locator('[data-install-button]').click();
        await popup.waitFor({state:'visible'});
        await popup.getByRole('button',{name:'Not now',exact:true}).click();
        await popup.waitFor({state:'hidden'});
    }finally{await context.close();}
    console.log('PWA login regression: Android prompt before customer sign-in, native eligibility, owner exclusion and shared dismissal passed.');
}
module.exports={checkInstallPopup,checkLoginInstallPopup};
