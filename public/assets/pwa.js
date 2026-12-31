'use strict';
(() => {
    const worker=document.body.dataset.pwaWorker;
    if(!worker)return;
    if(window.isSecureContext&&'serviceWorker' in navigator){
        navigator.serviceWorker.register(worker).catch(()=>{/* The regular website remains available. */});
    }

    // Customer sign-in and dashboard contain the shared install UI. Registration,
    // booking/payment pages, and the owner portal never display the automatic prompt.
    const card=document.querySelector('[data-install-card]');
    if(!card)return;
    const button=card.querySelector('[data-install-button]');
    const help=card.querySelector('[data-install-help]');
    const dialog=document.querySelector('[data-install-dialog]');
    const confirm=dialog?.querySelector('[data-install-confirm]');
    const dismiss=dialog?.querySelector('[data-install-dismiss]');
    const instructions=dialog?.querySelector('[data-install-instructions]');
    const supportsDialog=typeof dialog?.showModal==='function';
    const ios=/iPad|iPhone|iPod/.test(navigator.userAgent)||(navigator.platform==='MacIntel'&&navigator.maxTouchPoints>1);
    const mobile=ios||/Android/i.test(navigator.userAgent);
    const standalone=()=>matchMedia('(display-mode: standalone)').matches||navigator.standalone===true;
    const key='laundrypro-install-reminder:'+new URL(worker,location.href).pathname;
    const reminderDelay=7*24*60*60*1000;
    const message=ios
        ?'In Safari, tap Share, choose Add to Home Screen, turn on Open as Web App if shown, then tap Add.'
        :'Open your browser menu (⋮), choose Install app or Add to Home screen, then confirm.';
    let promptEvent=null;
    let shown=false;
    let timer=null;

    function readReminder(){
        try{return localStorage.getItem(key)||'';}catch(_){return null;}
    }
    function writeReminder(value){
        try{localStorage.setItem(key,String(value));return true;}catch(_){return false;}
    }
    let installed=readReminder()==='installed';
    const snooze=()=>writeReminder(Date.now()+reminderDelay);
    function render(){
        card.hidden=installed||standalone();
        if(card.hidden&&dialog?.open)dialog.close();
        button.textContent=promptEvent?'Install app':'How to install';
        if(!window.isSecureContext){
            button.disabled=true;button.textContent='HTTPS required';
            help.hidden=false;help.textContent='Use HTTPS on your phone, or localhost on your development computer.';
        }
        if(supportsDialog){
            instructions.hidden=Boolean(promptEvent);
            instructions.textContent=promptEvent?'':message;
            confirm.textContent=promptEvent?'Add to Home Screen':'Got it';
        }
    }
    function showHelp(){
        help.hidden=false;help.textContent=message;
    }
    function markInstalled(){
        installed=true;promptEvent=null;writeReminder('installed');
        render();
    }
    function openDialog(){
        if(!supportsDialog||card.hidden||dialog.open||!window.isSecureContext)return;
        shown=true;snooze();render();
        dialog.showModal();
    }
    function closeDialog(){
        if(!installed)snooze();
        if(dialog?.open)dialog.close();
    }
    function schedulePopup(){
        if(!mobile||!supportsDialog||!window.isSecureContext||installed||standalone()||shown||document.hidden||timer!==null)return;
        const next=readReminder();
        if(next===null||next==='installed'||Number(next)>Date.now())return;
        timer=setTimeout(()=>{
            timer=null;
            if(shown||installed||standalone()||document.hidden||dialog.open)return;
            const latest=readReminder();
            // If storage is disabled or another tab has shown the reminder,
            // keep the manual install card instead of nagging the customer.
            if(latest===null||latest==='installed'||Number(latest)>Date.now()||!snooze())return;
            openDialog();
        },1200);
    }
    async function requestInstall(){
        if(!promptEvent){closeDialog();return;}
        const pending=promptEvent;
        promptEvent=null;
        closeDialog();
        try{
            // Must be invoked directly from a user's click; one use per event.
            await pending.prompt();
            const choice=await pending.userChoice;
            if(choice.outcome==='accepted'){markInstalled();return;}
        }catch(_){}
        if(!installed){render();showHelp();}
    }

    window.addEventListener('beforeinstallprompt',event=>{
        event.preventDefault();
        // A fresh native event means the app is eligible to install again.
        if(installed){installed=false;writeReminder('0');}
        promptEvent=event;render();schedulePopup();
    });
    window.addEventListener('appinstalled',markInstalled);
    document.addEventListener('visibilitychange',schedulePopup);
    if(supportsDialog){
        confirm.addEventListener('click',requestInstall);
        dismiss.addEventListener('click',closeDialog);
        dialog.addEventListener('cancel',snooze);
    }
    button.addEventListener('click',()=>{
        if(supportsDialog)openDialog();
        else if(promptEvent)requestInstall();
        else showHelp();
    });
    render();
    schedulePopup();
})();
