'use strict';
(() => {
    const {pwaWorker:worker,pwaStateUrl:stateUrl,pwaCsrf:csrf,pwaCustomer:customer}=document.body.dataset;
    if(!worker)return;
    if(window.isSecureContext&&'serviceWorker' in navigator){
        navigator.serviceWorker.register(worker).catch(()=>{/* The regular website remains available. */});
    }

    const card=document.querySelector('[data-install-card]');
    const dialog=document.querySelector('[data-install-dialog]');
    // Target the supported mobile browsers, not the viewport width. iPadOS
    // Safari may request the desktop site and identify itself as a Mac.
    const agent=navigator.userAgent||'';
    const ios=/iPad|iPhone|iPod/i.test(agent)||(navigator.platform==='MacIntel'&&navigator.maxTouchPoints>1);
    const embedded=/wv|Version\/4\.0|Instagram|FBAN|FBAV|FB_IAB|Line\/|MicroMessenger|GSA\/|Snapchat|TikTok/i.test(agent);
    const otherIOS=/CriOS|FxiOS|EdgiOS|OPiOS|DuckDuckGo|YaBrowser|AlohaBrowser|Brave/i.test(agent);
    const iosSafari=ios&&/Version\/[\d.]+/i.test(agent)&&/Safari\/[\d.]+/i.test(agent)&&!otherIOS&&!embedded;
    const otherAndroid=/SamsungBrowser|EdgA|Edg\/|OPR\/|Opera|Firefox|Fennec|UCBrowser|YaBrowser|Vivaldi|DuckDuckGo|HuaweiBrowser|MiuiBrowser|Whale|Brave|HeadlessChrome/i.test(agent);
    const androidChrome=/Android/i.test(agent)&&/Chrome\/[\d.]+/i.test(agent)&&!otherAndroid&&!embedded;
    const supported=iosSafari||androidChrome;
    const standalone=()=>matchMedia('(display-mode: standalone)').matches||navigator.standalone===true;
    const key='laundrypro-install-banner-v2:'+new URL(worker,location.href).pathname;
    const delay=24*60*60*1000;
    const message=()=>!window.isSecureContext
        ?'Open the HTTPS version of this website on your phone to install the app.'
        :iosSafari
            ?'In Safari, tap Share (or open the Page Menu and tap Share). Scroll down and choose Add to Home Screen. If it is missing, tap Edit Actions to add it. Turn on Open as Web App if shown, then tap Add.'
            :'In Chrome, open the browser menu (⋮), choose Install app or Add to Home screen, then confirm.';
    let promptEvent=null,loaded=false,active=customer==='1',installed=false,until=0,timer=null;
    let queue=Promise.resolve();

    function localState(){
        try{return JSON.parse(localStorage.getItem(key)||'{}')||{};}
        catch(_){return {};}
    }
    function saveLocal(){
        try{localStorage.setItem(key,JSON.stringify({installed,until}));}catch(_){}
    }
    function render(){
        if(!card)return;
        clearTimeout(timer);
        const visible=loaded&&supported&&!active&&!installed&&!standalone()&&until<=Date.now();
        card.hidden=!visible;
        document.body.classList.toggle('lp-install-visible',visible);
        if(!active&&!installed&&!standalone()&&until>Date.now()){
            timer=setTimeout(render,Math.max(0,until-Date.now()));
        }
    }
    function report(action){
        // Serialize status/choice/confirmation so an initial cookie or an older
        // response cannot race a later installation event.
        queue=queue.then(async()=>{
            if(!stateUrl||!csrf)return;
            const controller=new AbortController();
            const timeout=setTimeout(()=>controller.abort(),5000);
            try{
                const response=await fetch(stateUrl,{
                    method:'POST',credentials:'same-origin',cache:'no-store',keepalive:true,signal:controller.signal,
                    headers:{'Content-Type':'application/x-www-form-urlencoded'},
                    body:new URLSearchParams({csrf,action})
                });
                if(response.status===403||response.status===409){active=true;return;}
                if(!response.ok)return;
                const state=await response.json();
                active=Boolean(state.active_session);
                if(state.ready){
                    // Merge the immediate device-local dismissal with the authoritative
                    // database deadline without letting stale responses shorten it.
                    until=Math.max(until,Number(state.dismissed_until||0)*1000);
                    if(action==='installed'||state.installed)installed=true;
                    else if(action==='available')installed=false;
                    saveLocal();
                }
            }catch(_){/* Local reminder remains usable if tracking is unavailable. */}
            finally{clearTimeout(timeout);loaded=true;render();}
        });
        return queue;
    }
    const initial=localState();
    installed=initial.installed===true;
    until=Number(initial.until)||0;
    function markInstalled(){
        installed=true;promptEvent=null;saveLocal();render();
        if(dialog?.open)dialog.close();
        report('installed');
    }
    function showHelp(){
        if(!dialog)return;
        dialog.querySelector('[data-install-instructions]').textContent=message();
        if(typeof dialog.showModal==='function')dialog.showModal();
        else dialog.setAttribute('open','');
    }
    function snooze(action){
        until=Date.now()+delay;
        saveLocal();render();report(action);
    }
    window.addEventListener('appinstalled',markInstalled);
    window.addEventListener('beforeinstallprompt',event=>{
        // Only the Android Chrome path uses the native installation event.
        // Other browsers retain their own built-in browser UI.
        if(!androidChrome)return;
        event.preventDefault();
        if(!card||active||standalone())return;
        promptEvent=event;
        if(installed){installed=false;saveLocal();}
        // A fresh native eligibility event means a previously installed app may
        // have been removed. Preserve the 24-hour dismissal even in that case.
        report('available');
    });
    if(standalone()){markInstalled();return;}
    if(active){report('status');return;}
    if(!card||!supported)return;

    card.querySelector('[data-install-not-now]').addEventListener('click',()=>snooze('not_now'));
    card.querySelector('[data-install-button]').addEventListener('click',()=>{
        snooze('add');
        const pending=promptEvent;
        promptEvent=null;
        if(!pending){showHelp();return;}
        // Call during the click itself. Acceptance is not proof of installation.
        (async()=>{
            try{await pending.prompt();await pending.userChoice;}
            catch(_){if(!installed)showHelp();}
        })();
    });
    dialog?.querySelector('[data-install-dismiss]').addEventListener('click',()=>{
        if(typeof dialog.close==='function')dialog.close();
        else dialog.removeAttribute('open');
    });
    window.addEventListener('storage',event=>{
        if(event.key!==key)return;
        const latest=localState();
        until=Math.max(until,Number(latest.until)||0);
        if(latest.installed===true)installed=true;
        render();
    });
    // Refresh after returning to a cached login page or switching back from a
    // signed-in tab. A rotated CSRF token also hides the stale login banner.
    window.addEventListener('pageshow',event=>{if(event.persisted){loaded=false;render();report('status');}});
    window.addEventListener('focus',()=>{loaded=false;render();report('status');});
    report('status');
})();
