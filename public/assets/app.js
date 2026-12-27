'use strict';
document.querySelectorAll('[data-confirm-delete]').forEach(form => {
    form.addEventListener('submit', event => {
        if (!window.confirm('Delete this pickup address?')) event.preventDefault();
    });
});

const invoicePrefixInput=document.querySelector('#invoice_prefix');
const invoicePrefixExample=document.querySelector('[data-invoice-prefix-example]');
if(invoicePrefixInput&&invoicePrefixExample){
    invoicePrefixInput.addEventListener('input',()=>{
        const prefix=invoicePrefixInput.value.trim().toUpperCase().replace(/-$/,'');
        invoicePrefixExample.textContent=prefix.length<=24&&/^[A-Z0-9]+(?:-[A-Z0-9]+)*$/.test(prefix)?prefix+'-000001':'Enter a valid prefix';
    });
}
