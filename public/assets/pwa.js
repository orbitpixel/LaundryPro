'use strict';
(() => {
    const worker=document.body.dataset.pwaWorker;
    if(!worker)return;
    const card=document.querySelector('[data-install-card]');
    const button=card?.querySelector('[data-install-button]');
    const help=card?.querySelector('[data-install-help]');
    let promptEvent=null;
    const standalone=()=>matchMedia('(display-mode: standalone)').matches||navigator.standalone===true;
    function render(){
        if(!card)return;
        card.hidden=standalone();
        button.textContent=promptEvent?'Install app':'How to install';
        if(!window.isSecureContext){button.disabled=true;button.textContent='HTTPS required';help.hidden=false;help.textContent='Use HTTPS on your phone, or localhost on your development computer.';}
    }
    window.addEventListener('beforeinstallprompt',event=>{
        event.preventDefault();promptEvent=event;render();
    });
    window.addEventListener('appinstalled',()=>{promptEvent=null;if(card)card.hidden=true;});
    if(button)button.addEventListener('click',async()=>{
        if(promptEvent){
            const pending=promptEvent;promptEvent=null;
            try{await pending.prompt();const choice=await pending.userChoice;if(choice.outcome==='accepted'){card.hidden=true;return;}}catch(_){}
            render();
        }
        help.hidden=false;
        help.textContent=/iPad|iPhone|iPod/.test(navigator.userAgent)||(navigator.platform==='MacIntel'&&navigator.maxTouchPoints>1)
            ?'Open LaundryPro in Safari. Tap Share, then Add to Home Screen.'
            :'Open your browser menu and choose Install app or Add to Home screen if available.';
    });
    render();
    if(window.isSecureContext&&'serviceWorker' in navigator){
        navigator.serviceWorker.register(worker).catch(()=>{/* The regular website remains available. */});
    }
})();
