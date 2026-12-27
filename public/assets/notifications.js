'use strict';
(() => {
    const bell=document.querySelector('[data-notice-bell]');
    if (!bell) return;
    let latest=bell.dataset.noticeLatest || '0';
    const session=bell.dataset.noticeSession;
    const count=bell.querySelector('[data-notice-count]');
    const label=bell.querySelector('[data-notice-label]');
    const prefs=document.querySelector('[data-notice-preferences]');
    const enable=prefs?.querySelector('[data-notice-enable]');
    const permission=prefs?.querySelector('[data-notice-permission]');
    const supported=window.isSecureContext && 'Notification' in window;
    let stopped=false, busy=false;
    const appName=document.body.dataset.appName||'LaundryPro';
    const alertText='You have a new update. Open '+appName+' to review it.';
    const newer=(a,b)=>a.length>b.length||(a.length===b.length&&a>b);
    const updateBadge=n=>{
        count.hidden=n===0;
        count.textContent=n>99?'99+':String(n);
        label.textContent=n+' unread';
        bell.setAttribute('aria-label',n?'Notifications, '+n+' unread':'Notifications');
    };
    function updatePreference(){
        if (!prefs || !supported) return;
        prefs.hidden=false;
        enable.disabled=Notification.permission!=='default';
        enable.textContent=Notification.permission==='granted'?'Alerts enabled':Notification.permission==='denied'?'Alerts blocked':'Enable browser alerts';
        permission.textContent=Notification.permission==='denied'?'You can change this in your browser site settings.':Notification.permission==='granted'?'Allowed by your browser.':'Your browser will ask for permission.';
    }
    if(supported&&enable){
        updatePreference();
        enable.addEventListener('click',async()=>{
            try{await Notification.requestPermission();}catch(_){}
            updatePreference();
        });
    }
    async function showAlert(){
        if(!supported||Notification.permission!=='granted')return;
        try{
            const registration='serviceWorker' in navigator?await navigator.serviceWorker.getRegistration():null;
            if(registration?.active){
                await registration.showNotification(appName,{body:alertText,tag:'laundrypro-update'});
            }else{
                const notice=new Notification(appName,{body:alertText,tag:'laundrypro-update'});
                notice.onclick=()=>{notice.close();window.focus();location.href=bell.href;};
            }
        }catch(_){/* Inbox remains the authoritative channel. */}
    }
    async function refresh(){
        if(stopped||busy||document.hidden||!navigator.onLine)return;
        busy=true;
        try{
            const response=await fetch(bell.dataset.noticeUrl,{credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'}});
            if(response.status===403){stopped=true;updateBadge(0);return;}
            if(!response.ok)return;
            const data=await response.json();
            if(data.session!==session){stopped=true;updateBadge(0);return;}
            if(!data.available||!Number.isSafeInteger(data.unread)||data.unread<0||!/^\d+$/.test(data.latest))return;
            const hasNew=newer(data.latest,latest)&&data.unread>0;
            latest=data.latest;updateBadge(data.unread);
            if(hasNew)await showAlert();
        }catch(_){/* A failed poll never clears or invents data. */}
        finally{busy=false;}
    }
    updateBadge(Number(bell.dataset.noticeUnread)||0);
    window.addEventListener('online',refresh);
    window.addEventListener('focus',()=>{updatePreference();refresh();});
    document.addEventListener('visibilitychange',()=>{if(!document.hidden)refresh();});
    setInterval(refresh,30000);
})();
