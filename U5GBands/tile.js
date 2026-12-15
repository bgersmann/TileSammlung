    // Entwurf der Auswahl; null = noch nichts verändert, dann gilt der Stand des Moduls.
    let draft = null;
    const saved = () => {
        const live = state.live || {};
        const useTarget = state.active && state.targetLTE.length;
        return {
            lte: state.lte.filter((b) => (useTarget ? state.targetLTE : live.lte || []).includes(b)),
            nr: state.nr.filter((b) => (useTarget ? state.targetNR : live.nr || []).includes(b))
        };
    };
    const send = (ident, value) => { if (typeof requestAction === 'function') { requestAction(ident, value); } };

    function render() {
        const sel = draft || saved();
        const live = state.live || {};
        const busy = /…$/.test(state.text);
        const bad = /nicht|Keine Netz|startet/.test(state.text);
        const dot = bad ? 'err' : busy ? 'warn' : state.active ? 'ok' : '';
        const chips = (kind, prefix, used) => `<div class="chips">${state[kind].map((b) =>
            `<button class="chip ${sel[kind].includes(b) ? 'on' : ''} ${(used || []).includes(b) ? 'live' : ''}" data-kind="${kind}" data-band="${b}">${prefix}${b}</button>`).join('')}</div>`;
        const changed = draft !== null && JSON.stringify(draft) !== JSON.stringify(saved());
        let note = '<div class="note" data-p="8">Grüner Punkt: Band wird gerade benutzt</div>';
        if (!sel.lte.length) {
            note = '<div class="note err">Mindestens ein LTE-Band auswählen</div>';
        } else if (state.noNet) {
            note = '<div class="note err">Kein Netz mit dieser Auswahl. Weitere Bänder zulassen oder alle freigeben.</div>';
        } else if (changed) {
            note = '<div class="note warn">Auswahl geändert, noch nicht übernommen</div>';
        } else if (!sel.nr.length) {
            note = '<div class="note">Kein 5G-Band gewählt: nur LTE</div>';
        }
        box.innerHTML = head('sliders', state.name, state.text, dot,
                `<button class="tag ${state.active ? 'on' : ''}" data-do="active" ${busy ? 'disabled' : ''}>Überwachung ${state.active ? 'an' : 'aus'}</button>`)
            + `<div class="grp">LTE</div>${chips('lte', 'B', live.useL)}<div class="grp">5G</div>${chips('nr', 'n', live.useN)}${note}`
            + `<div class="btns"><button class="btn main" data-do="apply" ${busy || !sel.lte.length || (state.active && !changed) ? 'disabled' : ''}>Übernehmen</button>`
            + (changed ? '<button class="btn" data-do="discard">Verwerfen</button>' : '')
            + `<button class="btn" data-do="release" ${busy ? 'disabled' : ''}>Alle freigeben</button><button class="btn" data-do="check" data-p="5" ${busy ? 'disabled' : ''}>Prüfen</button></div>`
            + (state.resets ? `<div class="note" data-p="9">${Number(state.resets)}× automatisch neu gesetzt, zuletzt ${E(state.last)}</div>` : '');
    }

    box.addEventListener('click', (ev) => {
        const button = ev.target.closest('button');
        if (!button || button.disabled) { return; }
        if (button.dataset.band) {
            const band = Number(button.dataset.band), kind = button.dataset.kind;
            draft = draft || saved();
            draft[kind] = state[kind].filter((b) => b === band ? !draft[kind].includes(b) : draft[kind].includes(b));
        } else if (button.dataset.do === 'apply') {
            send('Apply', JSON.stringify(draft || saved()));
            draft = null;
            return;
        } else if (button.dataset.do === 'discard') {
            draft = null;
        } else if (button.dataset.do === 'release') {
            draft = null;
            send('Release', true);
        } else if (button.dataset.do === 'active') {
            send('Active', !state.active);
        } else if (button.dataset.do === 'check') {
            send('CheckNow', true);
        }
        draw();
    });
