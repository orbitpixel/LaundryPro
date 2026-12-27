'use strict';
const form = document.querySelector('[data-booking-form]');
if (form) {
    const rows = Array.from(form.querySelectorAll('[data-booking-row]'));
    const count = form.querySelector('[data-booking-count]');
    const total = form.querySelector('[data-booking-total]');
    const error = form.querySelector('[data-booking-error]');
    const submit = form.querySelector('[data-booking-submit]');
    const money = new Intl.NumberFormat('en-IN',{style:'currency',currency:'INR'});
    const quantity = input => /^(0|[1-9][0-9]?)$/.test(input.value) ? Number(input.value) : 0;
    function update() {
        let units = 0, paise = 0, lines = 0, invalid = false;
        for (const row of rows) {
            const input = row.querySelector('[data-booking-quantity]');
            const qty = quantity(input);
            if (input.value !== '' && !/^(0|[1-9][0-9]?)$/.test(input.value)) invalid = true;
            const line = qty * Number(row.dataset.paise);
            if (qty) lines++;
            units += qty; paise += line;
            row.querySelector('[data-booking-line-total]').textContent = money.format(line/100);
            row.querySelector('[data-step="-1"]').disabled = qty <= 0;
            row.querySelector('[data-step="1"]').disabled = qty >= 99;
        }
        count.textContent = String(units);
        total.textContent = money.format(paise/100);
        const issue = invalid ? 'Use whole quantities from 0 to 99.' :
            units>500 || lines>50 ? 'Maximum 500 garments and 50 different rates per booking.' : '';
        error.textContent = issue;
        error.classList.toggle('d-none',!issue);
        submit.disabled = Boolean(issue) || units === 0;
    }
    for (const row of rows) {
        const input = row.querySelector('[data-booking-quantity]');
        input.addEventListener('input',update);
        for (const button of row.querySelectorAll('[data-step]')) {
            button.hidden = false;
            button.addEventListener('click',()=>{
                input.value = String(Math.max(0,Math.min(99,quantity(input)+Number(button.dataset.step))));
                update();
            });
        }
    }
    form.addEventListener('submit', event => {
        update();
        if (submit.disabled) { event.preventDefault(); return; }
        // Keep large catalogues from sending hundreds of zero-valued inputs.
        // Do not remove anything from the server's price/availability validation.
        for (const row of rows) {
            const input = row.querySelector('[data-booking-quantity]');
            if (quantity(input)===0) input.disabled=true;
        }
        submit.disabled=true;
    });
    // Browsers may restore a form from their back-forward cache after submission.
    window.addEventListener('pageshow',()=> {
        for (const row of rows) row.querySelector('[data-booking-quantity]').disabled=false;
        update();
    });
    update();
}
