<script>
(() => {
    const token = document.querySelector('meta[name="csrf-token"]')?.content;
    const tones = { active: 'is-active', payment_issue: 'is-risk', at_risk: 'is-risk', cancellation_requested: 'is-risk', trial: 'is-new', onboarding: 'is-new' };

    document.querySelectorAll('[data-cu-open]').forEach(b => b.addEventListener('click', () => document.getElementById(b.dataset.cuOpen)?.showModal()));
    document.querySelectorAll('[data-cu-close]').forEach(b => b.addEventListener('click', () => b.closest('dialog')?.close()));

    const pay = document.getElementById('cu-pay-dialog');
    document.querySelectorAll('[data-cu-pay]').forEach(b => b.addEventListener('click', () => {
        if (! pay) return;
        const form = pay.querySelector('form');
        form.action = b.dataset.cuPay;
        pay.querySelector('[data-cu-pay-name]').textContent = b.dataset.cuName || '';
        form.amount.value = b.dataset.cuAmount || '';
        pay.showModal();
        form.amount.focus();
        form.amount.select();
    }));

    const save = async (el) => {
        const row = el.closest('[data-cu-row]');
        if (! row || el.dataset.cuLast === el.value) return;
        el.classList.remove('cu-saved', 'cu-error');
        try {
            const res = await fetch(row.dataset.cuUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({ [el.name]: el.value === '' ? null : el.value }),
            });
            const body = await res.json().catch(() => ({}));
            if (! res.ok) throw new Error(body.message || 'Could not save');
            el.dataset.cuLast = el.value;
            el.classList.add('cu-saved');
            el.title = 'Saved';
            setTimeout(() => el.classList.remove('cu-saved'), 1200);
            if (el.name === 'mrr') {
                const btn = row.querySelector('[data-cu-pay]');
                const n = parseFloat(el.value.replace(/[^0-9.]/g, ''));
                if (btn) btn.dataset.cuAmount = Number.isFinite(n) && n > 0 ? n.toFixed(2) : '';
            }
            if (el.name === 'lifecycle') {
                el.classList.remove('is-active', 'is-risk', 'is-new', 'is-muted');
                el.classList.add(tones[el.value] || 'is-muted');
            }
        } catch (e) {
            el.classList.add('cu-error');
            el.title = e.message;
        }
    };

    document.querySelectorAll('[data-cu-field]').forEach(el => {
        el.dataset.cuLast = el.value;
        el.addEventListener('change', () => save(el));
        if (el.tagName === 'INPUT' && el.type !== 'date') {
            el.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); el.blur(); } if (e.key === 'Escape') { el.value = el.dataset.cuLast; el.blur(); } });
        }
    });
})();
</script>
