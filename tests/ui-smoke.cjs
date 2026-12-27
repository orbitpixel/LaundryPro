'use strict';
// Browser smoke test against the freshly populated CI database only.
const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const base = 'http://127.0.0.1:8000/index.php?r=';
const out = path.join(__dirname,'..','ui-test-output');
fs.mkdirSync(out,{recursive:true});
const password = 'test-password-123';
async function checkTypography(page,selector='body') {
    assert.equal(await page.locator('link[href*="family=Plus+Jakarta+Sans"]').count(),1,'Shared font stylesheet loaded once');
    const family=await page.locator(selector).first().evaluate(node=>getComputedStyle(node).fontFamily);
    assert.match(family,/^"?Plus Jakarta Sans"?,/,'Shared typography: '+selector);
}
async function login(page,route,phone) {
    await page.goto(base+route,{waitUntil:'domcontentloaded'});
    await checkTypography(page);
    await checkTypography(page,'#phone');
    await page.locator('#phone').fill(phone);
    await page.locator('#password').fill(password);
    await Promise.all([page.waitForURL(url=>!url.searchParams.get('r')?.includes('login')),page.getByRole('button',{name:'Sign in',exact:true}).click()]);
}
async function bounds(page) {
    return await page.evaluate(()=>({viewport:innerWidth,scroll:document.documentElement.scrollWidth}));
}
async function checkOverflow(page,label) {
    const {viewport,scroll}=await bounds(page);
    assert.ok(scroll<=viewport+1,label+' overflows viewport: '+scroll+' > '+viewport);
}
(async()=>{
    const browser=await chromium.launch({headless:true});
    try {
        const owner=await browser.newPage({viewport:{width:1440,height:1000}});
        await login(owner,'owner-login','9876543212');
        await owner.locator('.owner-dashboard').waitFor();
        await owner.locator('.owner-overview-grid').waitFor();
        await owner.evaluate(()=>document.fonts.ready);
        await checkTypography(owner);
        assert.ok((await owner.locator('body').getAttribute('class')).split(' ').includes('owner-app'));
        assert.ok(await owner.locator('.owner-sidebar').boundingBox(),'Desktop sidebar visible');
        await checkOverflow(owner,'Owner dashboard desktop');
        await owner.screenshot({path:path.join(out,'admin-desktop.png'),fullPage:true});
        await owner.goto(base+'catalog&section=prices',{waitUntil:'domcontentloaded'});
        await owner.locator('.catalog-table').waitFor();
        await checkOverflow(owner,'Owner pricing desktop');
        await owner.screenshot({path:path.join(out,'admin-pricing.png'),fullPage:true});
        await owner.setViewportSize({width:390,height:844});
        await owner.locator('[data-owner-toggle]').waitFor({state:'visible'});
        const toggle=owner.locator('[data-owner-toggle]');
        await toggle.click();
        assert.equal(await toggle.getAttribute('aria-expanded'),'true');
        assert.equal(await owner.evaluate(()=>document.getElementById('owner-workspace').inert),true);
        await owner.keyboard.press('Escape');
        assert.equal(await toggle.getAttribute('aria-expanded'),'false');
        assert.equal(await owner.evaluate(()=>document.getElementById('owner-workspace').inert),false);
        await checkOverflow(owner,'Owner mobile');

        const customer=await browser.newPage({viewport:{width:1440,height:960}});
        await login(customer,'login','9876543210');
        const shell=customer.locator('.customer-shell');
        const nav=customer.locator('.customer-nav');
        await nav.waitFor();
        await checkTypography(customer);
        await checkTypography(customer,'.customer-nav-link');
        assert.equal(await customer.locator('link[href*="admin.css"]').count(),0,'Customer retains separate theme');
        assert.ok((await shell.boundingBox()).width<=481,'Customer remains phone width on desktop');
        assert.equal(await customer.locator('.owner-sidebar').count(),0);
        assert.ok((await nav.boundingBox()).width<=481);
        await checkOverflow(customer,'Customer desktop');
        await customer.screenshot({path:path.join(out,'customer-desktop-width.png'),fullPage:true});
        await customer.setViewportSize({width:390,height:844});
        assert.ok(Math.abs((await shell.boundingBox()).width-390)<=1,'Customer uses available phone width');
        await checkOverflow(customer,'Customer mobile');
        await customer.screenshot({path:path.join(out,'customer-mobile.png'),fullPage:true});
        await customer.goto(base+'address-edit',{waitUntil:'domcontentloaded'});
        await customer.locator('#label').fill('Browser test');
        await customer.locator('#address_line').fill('10 Preview Street');
        await customer.locator('#locality').fill('Preview Area');
        await customer.locator('#city').fill('Pune');
        await customer.locator('#state').fill('Maharashtra');
        await customer.locator('#postal_code').fill('411001');
        await Promise.all([customer.waitForURL(url=>url.searchParams.get('r')==='addresses'),customer.getByRole('button',{name:'Save address'}).click()]);
        await customer.goto(base+'book-pickup',{waitUntil:'domcontentloaded'});
        await customer.locator('[data-booking-row]').first().waitFor();
        await customer.locator('[data-step="1"]').first().click();
        assert.equal(await customer.locator('[data-booking-count]').textContent(),'1');
        assert.notEqual(await customer.locator('[data-booking-total]').textContent(),'₹0.00');
        await checkOverflow(customer,'Customer booking');
        const columns=await customer.locator('[data-booking-form] > .row > div').evaluateAll(nodes=>nodes.map(n=>({width:n.getBoundingClientRect().width,top:n.getBoundingClientRect().top})));
        assert.ok(columns.length===2&&Math.abs(columns[0].width-columns[1].width)<2&&columns[1].top>columns[0].top,'Booking is single column');
        await customer.screenshot({path:path.join(out,'customer-booking.png'),fullPage:true});
        await customer.locator('#address_id').selectOption({index:1});
        await customer.locator('#pickup_slot').selectOption('morning');
        await Promise.all([customer.waitForURL(url=>url.searchParams.get('r')==='order-detail'),customer.locator('[data-booking-submit]').click()]);
        const orderId=new URL(customer.url()).searchParams.get('id');
        await customer.locator('input[name="method"][value="upi"]').check();
        await Promise.all([customer.waitForNavigation(),customer.getByRole('button',{name:'Select payment method'}).click()]);
        assert.equal(await customer.locator('.payment-qr').count(),0,'No QR before confirmation');
        await owner.setViewportSize({width:1440,height:1000});
        await owner.goto(base+'order-detail&id='+orderId,{waitUntil:'domcontentloaded'});
        await Promise.all([owner.waitForNavigation(),owner.getByRole('button',{name:'Confirm pickup'}).click()]);
        await customer.reload({waitUntil:'domcontentloaded'});
        const qr=customer.locator('.payment-qr');
        await qr.waitFor({state:'visible'});
        await customer.waitForFunction(()=>document.querySelector('.payment-qr')?.naturalWidth>0);
        assert.ok((await qr.getAttribute('src')).startsWith('data:image/svg+xml;base64,'));
        assert.ok((await customer.getByRole('link',{name:'Open UPI app on this phone'}).getAttribute('href')).startsWith('upi://pay?'));
        await checkOverflow(customer,'Customer UPI QR');
        await customer.screenshot({path:path.join(out,'customer-upi-payment.png'),fullPage:true});
        await owner.screenshot({path:path.join(out,'admin-order-management.png'),fullPage:true});
        console.log('Browser checks: owner desktop, drawer, customer mobile shell, navigation, quantity calculation, order confirmation and local UPI QR passed.');
    } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exit(1)});
