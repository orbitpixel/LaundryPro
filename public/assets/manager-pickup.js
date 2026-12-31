'use strict';
const managerForm = document.querySelector('[data-manager-form]');
if (managerForm) {
    const address = managerForm.querySelector('[data-manager-address]');
    const newAddress = managerForm.querySelector('[data-manager-new-address]');
    if (address && newAddress) {
        function updateAddress() {
            const show = address.value === 'new';
            newAddress.hidden = !show;
            for (const input of newAddress.querySelectorAll('input')) {
                input.disabled = !show;
                input.required = show && input.name !== 'landmark';
            }
        }
        address.addEventListener('change',updateAddress);updateAddress();
    }
    const service = managerForm.querySelector('[data-manager-service]');
    if (service) {
        service.addEventListener('change',()=>{
            for (const category of managerForm.querySelectorAll('[data-manager-category]')) {
                let visible = false;
                for (const rate of category.querySelectorAll('[data-manager-rate]')) {
                    rate.hidden = Boolean(service.value) && rate.dataset.service !== service.value;
                    visible ||= !rate.hidden;
                }
                category.hidden = !visible;
            }
        });
    }
    managerForm.addEventListener('submit',()=>{
        for (const rate of managerForm.querySelectorAll('[data-manager-rate]')) {
            const input = rate.querySelector('[data-booking-quantity]');
            rate.querySelector('[data-manager-line-note]').disabled = Number(input.value) === 0;
        }
    });
    window.addEventListener('pageshow',()=>{
        for (const note of managerForm.querySelectorAll('[data-manager-line-note]')) note.disabled=false;
    });
}
