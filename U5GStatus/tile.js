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

    // Verlauf: ein Messwert zur Zeit (eine Achse), LTE und 5G als Linien.
    let metric = 'RSRP', hover = null;
    const num = (v) => has(v) ? Number(v).toLocaleString('de-DE', { maximumFractionDigits: 1 }) : '–';
    function history() {
        const keys = Object.keys(UNITS).filter((k) => state.hist && state.hist.s[k]);
        if (!keys.length) { return ''; }
        if (!keys.includes(metric)) { metric = keys[0]; }
        return `<div class="hist" data-p="40"><div class="hh">${keys.map((k) => `<button class="${k === metric ? 'on' : ''}" data-metric="${k}">${k}</button>`).join('')}<span class="leg"></span></div><div class="plot"></div></div>`;
    }
    function afterFit() {
        const plot = box.querySelector('.plot');
        if (!plot || !plot.clientWidth || !plot.clientHeight) { return; }
        const h = state.hist, series = Object.entries(h.s[metric]);
        const W = plot.clientWidth, H = plot.clientHeight, L = 30, R = 4, T = 6, B = 16;
        const all = series.flatMap(([, p]) => p).filter(has);
        const n = series[0][1].length;
        // Runde Skala mit mindestens 10 Einheiten, damit Rauschen nicht dramatisch wirkt.
        let lo = Math.floor(Math.min(...all) / 5) * 5, hi = Math.ceil(Math.max(...all) / 5) * 5;
        if (!all.length) { lo = 0; hi = 10; }
        while (hi - lo < 10) { hi += 5; if (hi - lo < 10) { lo -= 5; } }
        const x = (i) => L + (W - L - R) * i / (n - 1), y = (v) => T + (H - T - B) * (hi - v) / (hi - lo);
        const step = [5, 10, 20, 50].find((s) => (hi - lo) / s <= Math.max(2, (H - T - B) / 26)) || 50;
        let svg = '';
        for (let v = Math.ceil(lo / step) * step; v <= hi; v += step) {
            svg += `<line x1="${L}" y1="${y(v)}" x2="${W - R}" y2="${y(v)}"></line><text x="${L - 5}" y="${y(v) + 3.5}" text-anchor="end">${v}</text>`;
        }
        const time = (i, long) => new Date((h.t0 + (h.t1 - h.t0) * i / (n - 1)) * 1000).toLocaleString('de-DE',
            long && h.t1 - h.t0 > 43200 ? { weekday: 'short', hour: '2-digit', minute: '2-digit' } : { hour: '2-digit', minute: '2-digit' });
        const marks = W > 420 ? 4 : 2;
        for (let k = 0; k <= marks; k++) {
            const i = (n - 1) * k / marks;
            svg += `<text x="${x(i)}" y="${H - 3}" text-anchor="${k === 0 ? 'start' : k === marks ? 'end' : 'middle'}">${time(i)}</text>`;
        }
        for (const [net, points] of series) {
            let path = '', pen = false;
            points.forEach((v, i) => {
                if (has(v)) { path += `${pen ? 'L' : 'M'}${x(i).toFixed(1)},${y(v).toFixed(1)}`; if (!pen) { path += 'h.01'; } }
                pen = has(v);
            });
            svg += `<path class="s-${net}" d="${path}" style="background:none"></path>`;
        }
        if (hover !== null) {
            svg += `<line class="cross" x1="${x(hover)}" y1="${T}" x2="${x(hover)}" y2="${H - B}"></line>`;
        }
        plot.innerHTML = `<svg>${svg}</svg>`;
        const at = hover === null ? n - 1 : hover;
        box.querySelector('.leg').innerHTML = (hover === null ? '' : `${E(time(at, true))} `)
            + series.map(([net, p]) => `<i class="s-${net}"></i>${net} ${num(p[at])}`).join('') + ` ${UNITS[metric]}`;
        plot.onpointermove = plot.onpointerdown = (ev) => {
            hover = Math.max(0, Math.min(n - 1, Math.round((ev.clientX - plot.getBoundingClientRect().left - L) / (W - L - R) * (n - 1))));
            afterFit();
        };
        plot.onpointerleave = () => { hover = null; afterFit(); };
    }
    box.addEventListener('click', (ev) => {
        const button = ev.target.closest('[data-metric]');
        if (button) { metric = button.dataset.metric; draw(); }
    });

    function render() {
        const v = state.v;
        const active = (bands) => has(bands) && bands !== 'Keine';
        const lte = active(v.LTE_Bands), nr = active(v['5G_Bands']);
        const dot = state.stale ? 'err' : (lte || nr) && v.SIM_Active !== false ? 'ok' : 'warn';
        const sub = state.stale ? `Keine aktuellen Daten · Stand ${state.updated || 'unbekannt'}`
            : [v.SIM_Provider, v.SIM_PLMN, v.SIM_Active === false ? 'SIM inaktiv' : ''].filter(has).join(' · ');
        const tags = `<span class="tag ${lte ? 'on' : ''}" ${open(state.ids.LTE_Bands)}>LTE ${E(lte ? v.LTE_Bands : 'aus')}</span><span class="tag ${nr ? 'on' : ''}" ${open(state.ids['5G_Bands'])}>5G ${E(nr ? v['5G_Bands'] : 'aus')}</span>`;
        const row = (label, value, id, p = 20) => has(value) ? `<div class="row" data-p="${p}" ${open(id)}><span>${label}</span><span>${E(value)}</span></div>` : '';
        box.innerHTML = head('tower-cell', state.name, sub, dot, '') + `<div class="btns">${tags}</div>`
            + `<div class="cols"><div>${lte ? section('LTE-Signal', 'LTE', 2) : '<div class="note" data-p="15">Derzeit keine LTE-Verbindung</div>'}</div><div>`
            // Ohne 5G-Verbindung stehen in den Variablen noch die letzten Werte: nicht anzeigen.
            + (nr ? section('5G-Signal', '5G', 4) : '<div class="note" data-p="15">Derzeit keine 5G-Verbindung</div>') + '</div></div>'
            + `<div class="grp" data-p="21">Funkzelle</div><div class="rows">`
            // Die Cell ID bleibt bei wenig Platz am längsten stehen.
            + row('Cell ID', v.LTE_Cell_ID, state.ids.LTE_Cell_ID, 1)
            + row('Mast / Sektor', has(v.LTE_eNB_ID) ? `${v.LTE_eNB_ID} / ${v.LTE_Sector_ID ?? '–'}` : '', state.ids.LTE_eNB_ID)
            + row('PCI / TAC', has(v.LTE_PCI) ? `${v.LTE_PCI} / ${v.LTE_TAC ?? '–'}` : '', state.ids.LTE_PCI)
            + `</div>` + history()
            + (state.stale ? '' : `<div class="note" data-p="45">Stand ${E(state.updated)}</div>`);
    }
