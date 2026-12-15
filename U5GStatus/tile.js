    // Bereiche: [Minimum, Maximum, ab hier mittel, ab hier gut]
    const RANGES = { RSRP: [-125, -75, -105, -90], RSRQ: [-20, -5, -15, -11], SNR: [-5, 30, 3, 13] };
    const UNITS = { RSRP: 'dBm', RSRQ: 'dB', SNR: 'dB' };

    function signal(prefix, key, prio) {
        const value = state.v[`${prefix}_${key}`];
        if (!has(value)) { return ''; }
        const [min, max, mid, good] = RANGES[key];
        const percent = Math.max(3, Math.min(100, (value - min) / (max - min) * 100));
        const color = value >= good ? 'var(--ok)' : value >= mid ? 'var(--warn)' : 'var(--err)';
        const text = Number(value).toLocaleString('de-DE', { maximumFractionDigits: 1 });
        return `<div class="sig" data-p="${prio}" ${open(state.ids[`${prefix}_${key}`])}><span>${key}</span><div class="bar"><i style="width:${percent}%;background:${color}"></i></div><span>${text} ${UNITS[key]}</span></div>`;
    }
    const section = (title, prefix, p) => `<div class="grp" data-p="${p}">${E(title)}</div>` + signal(prefix, 'RSRP', p) + signal(prefix, 'RSRQ', p + 1) + signal(prefix, 'SNR', p);

    function render() {
        const v = state.v;
        const active = (bands) => has(bands) && bands !== 'Keine';
        const lte = active(v.LTE_Bands), nr = active(v['5G_Bands']);
        const dot = state.stale ? 'err' : (lte || nr) && v.SIM_Active !== false ? 'ok' : 'warn';
        const sub = state.stale ? `Keine aktuellen Daten · Stand ${state.updated || 'unbekannt'}`
            : [v.SIM_Provider, v.SIM_PLMN, v.SIM_Active === false ? 'SIM inaktiv' : ''].filter(has).join(' · ');
        const tags = `<span class="tag ${lte ? 'on' : ''}" ${open(state.ids.LTE_Bands)}>LTE ${E(lte ? v.LTE_Bands : 'aus')}</span><span class="tag ${nr ? 'on' : ''}" ${open(state.ids['5G_Bands'])}>5G ${E(nr ? v['5G_Bands'] : 'aus')}</span>`;
        const row = (label, value, id) => has(value) ? `<div class="row" data-p="20" ${open(id)}><span>${label}</span><span>${E(value)}</span></div>` : '';
        box.innerHTML = head('tower-cell', state.name, sub, dot, '') + `<div class="btns">${tags}</div>`
            + (lte ? section('LTE-Signal', 'LTE', 2) : '')
            // Ohne 5G-Verbindung stehen in den Variablen noch die letzten Werte: nicht anzeigen.
            + (nr ? section('5G-Signal', '5G', 4) : '<div class="note" data-p="15">Derzeit keine 5G-Verbindung</div>')
            + `<div class="grp" data-p="20">Funkzelle</div><div class="rows">`
            + row('Mast (eNB) / Sektor', has(v.LTE_eNB_ID) ? `${v.LTE_eNB_ID} / ${v.LTE_Sector_ID ?? '–'}` : '', state.ids.LTE_eNB_ID)
            + row('PCI / TAC', has(v.LTE_PCI) ? `${v.LTE_PCI} / ${v.LTE_TAC ?? '–'}` : '', state.ids.LTE_PCI)
            + `</div>` + (state.stale ? '' : `<div class="note" data-p="30">Stand ${E(state.updated)}</div>`);
    }
