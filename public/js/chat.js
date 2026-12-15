(function () {
    const qsa = (s, r = document) => Array.from(r.querySelectorAll(s));

    // Chat / Files tabs
    qsa('.tab[data-tab]').forEach(btn => btn.addEventListener('click', () => {
        qsa('.tab[data-tab]').forEach(b => b.classList.toggle('on', b === btn));
        qsa('.tabpane').forEach(p => p.hidden = p.id !== 'tab-' + btn.dataset.tab);
    }));

    // Composer kind tabs
    qsa('.ctab').forEach(btn => btn.addEventListener('click', () => {
        qsa('.ctab').forEach(b => b.classList.toggle('on', b === btn));
        qsa('.composer .kind').forEach(f => f.hidden = !f.classList.contains('kind-' + btn.dataset.kind));
    }));

    // Template placeholders
    const sel = document.getElementById('tpl-select');
    if (sel) sel.addEventListener('change', () => {
        const o = sel.selectedOptions[0];
        document.getElementById('tpl-body').textContent = o.dataset.body || '';
        const box = document.getElementById('tpl-params');
        box.innerHTML = '';
        for (let i = 1; i <= Number(o.dataset.params || 0); i++) {
            const input = document.createElement('input');
            input.name = 'params[]'; input.required = true; input.placeholder = '{{' + i + '}}';
            box.appendChild(input);
        }
        const header = document.getElementById('tpl-header');
        header.hidden = !o.dataset.header;
        header.querySelector('input').required = !!o.dataset.header;
    });

    // Poll for new messages and delivery status every 5s
    const chat = document.getElementById('chat');
    if (!chat) return;
    const bottom = document.getElementById('bottom');
    bottom.scrollIntoView();
    let last = chat.dataset.last;
    setInterval(async () => {
        try {
            const r = await fetch(chat.dataset.poll + '?after=' + last, { headers: { Accept: 'application/json' } });
            if (!r.ok) return;
            const data = await r.json();
            if (data.html) {
                bottom.insertAdjacentHTML('beforebegin', data.html);
                bottom.scrollIntoView({ behavior: 'smooth' });
            }
            last = data.last_id;
            data.statuses.forEach(s => {
                const el = document.querySelector('[data-status-for="' + s.id + '"]');
                if (el && el.textContent !== s.status) { el.textContent = s.status; el.className = 'status s-' + s.status; }
            });
        } catch (e) { /* offline; try again next tick */ }
    }, 5000);
})();
