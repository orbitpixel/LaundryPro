'use strict';
// Scope-specific public cache: never store navigation HTML, API responses, login,
// order data, addresses, receipts or any POST. No offline background submission.
const scope=new URL(self.registration.scope);
const prefix='laundrypro-offline:'+scope.pathname+':';
const cacheName=prefix+'v1';
const offline=new URL('offline.html',scope).href;
self.addEventListener('install',event=>{
    event.waitUntil((async()=>{
        const cache=await caches.open(cacheName);
        await cache.addAll([new Request(offline,{credentials:'omit',cache:'reload'})]);
        await self.skipWaiting();
    })());
});
self.addEventListener('activate',event=>{
    event.waitUntil((async()=>{
        const keys=await caches.keys();
        await Promise.all(keys.filter(key=>key.startsWith(prefix)&&key!==cacheName).map(key=>caches.delete(key)));
        await self.clients.claim();
    })());
});
self.addEventListener('fetch',event=>{
    const request=event.request;
    if(request.method!=='GET'||request.mode!=='navigate') return;
    const url=new URL(request.url);
    if(url.origin!==scope.origin||!url.pathname.startsWith(scope.pathname))return;
    event.respondWith((async()=>{
        try { return await fetch(request,{cache:'no-store'}); }
        catch (_) {
            const cache=await caches.open(cacheName);
            return (await cache.match(offline))||new Response('LaundryPro is offline. Reconnect and retry.',{status:503,headers:{'Content-Type':'text/plain; charset=UTF-8','Cache-Control':'no-store'}});
        }
    })());
});
self.addEventListener('notificationclick',event=>{
    event.notification.close();
    // Never open arbitrary URLs or reuse any customer/order information from an alert.
    const target=new URL('index.php?r=notifications',scope).href;
    event.waitUntil((async()=>{
        const clients=await self.clients.matchAll({type:'window',includeUncontrolled:true});
        const existing=clients.find(client=>client.url===target);
        if(existing)return existing.focus();
        return self.clients.openWindow(target);
    })());
});
