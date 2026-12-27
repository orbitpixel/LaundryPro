'use strict';
document.querySelectorAll('[data-billing-print]').forEach(button => {
    button.hidden = false;
    button.addEventListener('click', () => window.print());
});
