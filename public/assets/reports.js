'use strict';
(() => {
    const grid = document.querySelector('[data-report-charts]');
    const detail = document.querySelector('[data-report-trend-details]');
    if (!grid || !detail) return;
    const points = Array.from(detail.querySelectorAll('[data-report-point]'), row => ({
        label: row.dataset.label,
        orders: Number(row.dataset.orders),
        collections: Number(row.dataset.collections)
    }));
    const canvases = Array.from(grid.querySelectorAll('canvas[data-report-chart]'));
    if (!points.length || points.some(p => !Number.isFinite(p.orders) || !Number.isFinite(p.collections)) ||
        canvases.some(c => !c.getContext('2d'))) return;
    grid.hidden = false;
    const number = new Intl.NumberFormat('en-IN', {maximumFractionDigits: 1, notation: 'compact'});
    const money = new Intl.NumberFormat('en-IN', {style: 'currency', currency: 'INR', notation: 'compact', maximumFractionDigits: 1});
    function niceLimit(max, integral) {
        if (!(max > 0)) return integral ? 4 : 1;
        const step = max / 4;
        const power = Math.pow(10, Math.floor(Math.log10(step)));
        const scaled = step / power;
        const rounded = [1, 2, 2.5, 5, 10].find(n => n >= scaled) * power;
        return 4 * (integral ? Math.max(1, Math.ceil(rounded)) : rounded);
    }
    function draw(canvas) {
        const type = canvas.dataset.reportChart;
        const integral = type === 'orders';
        const values = points.map(p => p[type]);
        const max = Math.max(0, ...values);
        const limit = niceLimit(max, integral);
        const rect = canvas.getBoundingClientRect();
        const w = Math.floor(rect.width), h = Math.floor(rect.height);
        if (w < 100 || h < 100) return;
        const dpr = Math.min(devicePixelRatio || 1, 2);
        canvas.width = Math.round(w * dpr);
        canvas.height = Math.round(h * dpr);
        const ctx = canvas.getContext('2d');
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        ctx.clearRect(0, 0, w, h);
        ctx.font = '11px "Plus Jakarta Sans", system-ui, sans-serif';
        const format = value => integral ? number.format(value) : money.format(value);
        const labels = [0, 1, 2, 3, 4].map(i => format(limit * i / 4));
        const left = Math.max(38, Math.ceil(Math.max(...labels.map(l => ctx.measureText(l).width))) + 9);
        const top = 12, right = 9, bottom = 35;
        const plotW = Math.max(1, w - left - right), plotH = Math.max(1, h - top - bottom);
        ctx.lineWidth = 1;
        ctx.textBaseline = 'middle';
        ctx.textAlign = 'right';
        for (let i = 0; i <= 4; i++) {
            const y = top + plotH - plotH * i / 4;
            ctx.strokeStyle = '#e4ebe4';
            ctx.beginPath(); ctx.moveTo(left, y); ctx.lineTo(w - right, y); ctx.stroke();
            ctx.fillStyle = '#596d60'; ctx.fillText(labels[i], left - 5, y);
        }
        const slot = plotW / points.length;
        const barW = Math.max(1, Math.min(34, slot * 0.62));
        const tickStep = Math.max(1, Math.ceil(points.length / Math.max(2, Math.floor(plotW / 66))));
        ctx.textAlign = 'center';
        points.forEach((point, i) => {
            const x = left + slot * (i + 0.5);
            const height = Math.max(0, values[i] / limit * plotH);
            ctx.fillStyle = integral ? '#143e2d' : '#94bc27';
            if (height > 0) ctx.fillRect(x - barW / 2, top + plotH - height, barW, height);
            if (i % tickStep === 0) {
                const label = point.label.length > 10 ? point.label.split('–')[0] : point.label;
                ctx.fillStyle = '#596d60';
                const labelX = Math.max(left + 12, Math.min(w - right - 12, x));
                ctx.fillText(label, labelX, h - 17, Math.max(32, Math.min(66, slot * tickStep)));
            }
        });
        if (max === 0) {
            ctx.fillStyle = '#53695b';
            ctx.font = '12px "Plus Jakarta Sans", system-ui, sans-serif';
            ctx.fillText('No activity in this period', left + plotW / 2, top + plotH / 2);
        }
        canvas.dataset.rendered = 'true';
    }
    try {
        canvases.forEach(draw);
        if (canvases.every(canvas => canvas.dataset.rendered === 'true')) detail.open = false;
        let frame = 0;
        function schedule() {
            cancelAnimationFrame(frame);
            frame = requestAnimationFrame(() => canvases.forEach(draw));
        }
        if (typeof ResizeObserver === 'function') {
            const observer = new ResizeObserver(schedule);
            canvases.forEach(c => observer.observe(c));
        } else window.addEventListener('resize', schedule);
        if (document.fonts) document.fonts.ready.then(schedule);
    } catch (error) {
        grid.hidden = true;
        detail.open = true;
    }
})();
