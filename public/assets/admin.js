'use strict';
const sidebar = document.getElementById('owner-sidebar');
const workspace = document.getElementById('owner-workspace');
const toggle = document.querySelector('[data-owner-toggle]');
const closeButton = sidebar?.querySelector('[data-owner-close]');
const overlay = document.querySelector('.owner-overlay');
if (sidebar && workspace && toggle && closeButton && overlay) {
    const mobile = window.matchMedia('(max-width: 991.98px)');
    document.body.classList.add('owner-enhanced');
    toggle.hidden = false;
    closeButton.hidden = false;
    let open = false;
    const focusables = () => Array.from(sidebar.querySelectorAll('a[href],button:not([disabled])')).filter(el=>el.getClientRects().length);
    function setOpen(next, restoreFocus = true) {
        open = mobile.matches && next;
        document.body.classList.toggle('owner-nav-open',open);
        toggle.setAttribute('aria-expanded',String(open));
        toggle.setAttribute('aria-label',open?'Close navigation':'Open navigation');
        sidebar.inert = mobile.matches && !open;
        workspace.inert = open;
        overlay.hidden = !open;
        if (open) closeButton.focus();
        else if (mobile.matches && restoreFocus) toggle.focus();
    }
    toggle.addEventListener('click',()=>setOpen(!open));
    closeButton.addEventListener('click',()=>setOpen(false));
    overlay.addEventListener('click',()=>setOpen(false));
    document.addEventListener('keydown',event=>{
        if (!open) return;
        if (event.key==='Escape') {event.preventDefault();setOpen(false);}
        if (event.key==='Tab') {
            const entries=focusables();const first=entries[0];const last=entries[entries.length-1];
            if (event.shiftKey&&document.activeElement===first) {event.preventDefault();last?.focus();}
            else if (!event.shiftKey&&document.activeElement===last) {event.preventDefault();first?.focus();}
        }
    });
    mobile.addEventListener('change',()=>setOpen(false,false));
    setOpen(false,false);
}
