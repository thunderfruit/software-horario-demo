// Admin dashboard: course cards on the left, the weekly calendar in the middle. Hours are placed only after choosing a part of a course
// (the calendar then shows a preview); every change is saved at once through admin/api.php, and a refusal puts the block back and says why.
// Secondary things (view by room or teacher, proposals, help, Saturdays) live in side drawers.
(() => {
    'use strict';
    const D = JSON.parse(document.getElementById('dash-data').textContent);
    const H0 = D.firstHour, H1 = D.lastHour, HH = 46; // calendar hours and pixels per hour
    const ROMAN = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];
    const TYPES = ['Teoría', 'Práctica', 'Laboratorio'];
    const CLS = { 'Teoría': 'T', 'Práctica': 'P', 'Laboratorio': 'L' };
    const REPEAT_LETTERS = ['R', 'U']; // repetition sections cut across cycles
    const S = { sections: D.sections, plan: D.plan, blocks: D.blocks, rooms: D.rooms, teachers: D.teachers, loads: D.loads, proposals: D.proposals };
    const ui = { mode: 'cycle', cycle: 1, letter: 'A', picked: null, open: null, armed: null, selected: null, drawer: null, status: ['Guardado', false],
        sat: (() => { try { return localStorage.getItem('dash-sat') === '1'; } catch (e) { return false; } })() };
    let by = {};

    const $ = (sel) => document.querySelector(sel);
    function el(tag, attrs = {}, ...kids) {
        const n = document.createElement(tag);
        for (const [k, v] of Object.entries(attrs)) {
            if (k === 'class') n.className = v;
            else if (k.startsWith('on')) n.addEventListener(k.slice(2), v);
            else if (k.startsWith('aria-')) n.setAttribute(k, String(v));
            else if (v === true) n.setAttribute(k, '');
            else if (v !== false && v != null) n.setAttribute(k, v);
        }
        for (const c of kids.flat()) if (c != null && c !== false) n.append(c); // strings become text nodes, never HTML
        return n;
    }
    // replaceChildren that accepts nested arrays and skips empty values
    const put = (node, ...kids) => node.replaceChildren(...kids.flat().filter((c) => c != null && c !== false));
    const svg = (path) => { const s = document.createElementNS('http://www.w3.org/2000/svg', 'svg'); s.setAttribute('viewBox', '0 0 24 24'); s.innerHTML = path; return s; };
    const fmt = (h) => String(Math.floor(h)).padStart(2, '0') + ':' + String(Math.round((h % 1) * 60)).padStart(2, '0');
    const roman = (n) => ROMAN[n - 1] || String(n);
    const hoursOf = (b) => b.b - b.a;
    const surname = (id) => (by.teacher[id]?.label || '').split(',')[0];
    const labelOfDay = (key) => D.days.find((d) => d.key === key)?.label || key;
    // Saturday has no classes normally: it shows only when asked for, or when the campus already has something on that day
    const days = () => D.days.filter((d) => d.key !== 'Sabado' || ui.sat || S.blocks.some((b) => b.day === 'Sabado'));

    function index() {
        by = {
            sec: Object.fromEntries(S.sections.map((s) => [s.id, s])),
            room: Object.fromEntries(S.rooms.map((r) => [r.id, r])),
            teacher: Object.fromEntries(S.teachers.map((t) => [t.id, t])),
        };
    }

    // ---- messages and saving -----------------------------------------------------------------------------------
    let toastTimer;
    function toast(text, kind = 'err') {
        const t = $('#toast');
        t.textContent = text;
        t.className = 'toast ' + kind;
        t.style.display = 'block';
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => { t.style.display = 'none'; }, kind === 'ok' ? 2500 : 8000);
    }
    const warned = [];
    const saved = (j, message) => {
        if (!j.warnings?.length) { toast(message, 'ok'); return; }
        warned.push(...j.warnings.filter((w) => !warned.includes(w)));
        toast('Guardado, pero: ' + j.warnings.join(' '), 'warn');
        if (ui.drawer === 'more') renderMore();
    };
    window.addEventListener('offline', () => { status('Sin conexión', true); toast('Se perdió la conexión. Tus últimos cambios pueden no haberse guardado: vuelve a intentarlo cuando regrese.'); });
    window.addEventListener('online', () => { status('Conectado'); reload().catch(() => {}); });
    function status(text, bad = false) {
        ui.status = [text, bad];
        const s = $('#status');
        if (s) { s.textContent = text; s.classList.toggle('bad', bad); }
    }
    async function api(action, payload = {}) {
        status('Guardando…');
        let json;
        // a lost connection is retried twice for calls that are safe to repeat; creating a block is not repeated on its own
        const attempts = ['create_block', 'confirm_proposal', 'create_section'].includes(action) ? 1 : 3;
        for (let i = 1; ; i++) {
            try {
                const res = await fetch('api.php', {
                    method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': D.csrf },
                    body: JSON.stringify({ action, ...payload }),
                });
                json = await res.json();
                break;
            } catch (e) {
                if (i < attempts) { status(`Reintentando (${i})…`, true); await new Promise((r) => setTimeout(r, 800 * i)); continue; }
                status('Sin guardar', true);
                throw new Error('No se pudo conectar con el servidor. Revisa tu conexión e inténtalo de nuevo.');
            }
        }
        if (!json.ok) {
            status('Sin guardar', true);
            throw Object.assign(new Error(json.error || 'No se pudo guardar.'), { reload: json.reload });
        }
        status('Guardado');
        return json;
    }
    async function reload() {
        const j = await api('data', { period: D.period, campus: D.campus });
        Object.assign(S, j.data);
        index();
        renderAll();
    }

    // ---- derived data ----------------------------------------------------------------------------------------------
    const isRepeat = () => REPEAT_LETTERS.includes(ui.letter);
    function visibleSections() {
        return S.sections.filter((s) => s.letra === ui.letter && (isRepeat() || s.ciclo === ui.cycle));
    }
    function visibleBlocks() {
        if (ui.mode === 'room') return S.blocks.filter((b) => !ui.picked || b.r === ui.picked);
        if (ui.mode === 'teacher') return S.blocks.filter((b) => !ui.picked || b.d === ui.picked);
        const ids = new Set(visibleSections().map((s) => s.id));
        return S.blocks.filter((b) => ids.has(b.s));
    }
    const doneHours = (secId, type) => S.blocks.filter((b) => b.s === secId && b.t === type).reduce((sum, b) => sum + hoursOf(b), 0);
    const loadOf = (secId, type) => S.loads.find((l) => l.s === secId && l.t === type);
    // hours of this part the course has left once block `b` is left out; the server enforces the same cap
    const exceeds = (b, day, start, end) => doneHours(b.s, b.t) - hoursOf(b) + (end - start) > (by.sec[b.s]?.need[b.t] ?? 0);
    const inRecess = (day, start, end) => day !== 'Sabado' && start < 14 && 13 < end; // the server enforces the same rule
    const overlaps = (a, day, start, end) => a.day === day && a.a < end && start < a.b;
    // first other block that uses the same room or teacher at that time (the server decides; this only gives instant feedback)
    const localClash = (b, day, start, end) => S.blocks.find((o) => o.id !== b.id && overlaps(o, day, start, end) && (o.r === b.r || o.d === b.d));
    const pendingProposals = () => S.proposals.length;

    // ---- toolbar ---------------------------------------------------------------------------------------------------
    function renderBar() {
        const onChange = () => { ui.cycle = +$('#pick-cycle').value; ui.letter = $('#pick-letter').value; ui.open = null; ui.armed = null; ui.selected = null; renderAll(); };
        const letters = [...new Set(['A', 'B', ...S.sections.map((s) => s.letra), ui.letter])].sort();
        const inCycle = ui.mode === 'cycle';
        put($('#bar-js'),
            inCycle ? el('div', { class: 'dash-sep' }) : null,
            inCycle ? el('label', {}, 'Ciclo', el('select', { id: 'pick-cycle', onchange: onChange, disabled: isRepeat() },
                Array.from({ length: 10 }, (_, i) => el('option', { value: i + 1, selected: i + 1 === ui.cycle }, roman(i + 1))))) : null,
            inCycle ? el('label', {}, 'Sección', el('select', { id: 'pick-letter', onchange: onChange },
                letters.map((l) => el('option', { value: l, selected: l === ui.letter }, REPEAT_LETTERS.includes(l) ? l + ' (repetición)' : l)))) : null,
            !inCycle ? el('strong', {}, ui.mode === 'room' ? 'Vista por salón' : 'Vista por docente') : null,
            el('span', { class: 'dash-grow' }),
            el('span', { class: 'status' + (ui.status[1] ? ' bad' : ''), id: 'status' }, ui.status[0]),
            el('button', { type: 'button', class: 'tbtn', onclick: () => openDrawer('props') }, 'Propuestas', pendingProposals() ? el('span', { class: 'n' }, pendingProposals()) : null),
            el('button', { type: 'button', class: 'tbtn', id: 'undo', title: 'Ctrl + Z', onclick: undo }, svg('<path d="M9 14 4 9l5-5"/><path d="M4 9h10a6 6 0 0 1 0 12h-3"/>'), el('span', { id: 'undo-text' }, 'Deshacer')),
            el('button', { type: 'button', class: 'tbtn', onclick: () => openDrawer('more') }, svg('<circle cx="5" cy="12" r="1.2"/><circle cx="12" cy="12" r="1.2"/><circle cx="19" cy="12" r="1.2"/>'), 'Más'));
        updateUndo();
    }

    // ---- left panel: course cards (or the list of rooms or teachers) ------------------------------------------------
    function partRow(sec, t) {
        const need = sec.need[t], done = doneHours(sec.id, t), ld = loadOf(sec.id, t);
        const armed = ui.armed && ui.armed.s === sec.id && ui.armed.t === t;
        return el('button', { type: 'button', class: `part ${CLS[t]}${armed ? ' armed' : ''}`, disabled: ui.open !== sec.id || !ld || done >= need,
            title: !ld ? 'Asigna un docente en Carga horaria' : done >= need ? 'Parte completa' : `Colocar ${t.toLowerCase()}`,
            onclick: (e) => { e.stopPropagation(); ui.armed = armed ? null : { s: sec.id, t }; ui.selected = null; renderAll(); } },
            el('span', { class: 'tag' }, CLS[t]),
            el('span', { class: 'segs' }, Array.from({ length: need }, (_, i) => el('i', { class: i < done ? 'on' : '' }))),
            el('span', { class: 'hrs' }, `${done}/${need} h`),
            el('span', { class: 'who' + (ld ? '' : ' none') }, `${t}: ${ld ? by.teacher[ld.d]?.label : 'sin docente'}`));
    }
    function courseCard(sec) {
        const parts = TYPES.filter((t) => sec.need[t] > 0);
        const pending = parts.some((t) => !loadOf(sec.id, t) || doneHours(sec.id, t) < sec.need[t]);
        const open = ui.open === sec.id;
        return el('div', { class: 'card2' + (open ? ' open' : ''), onclick: () => { if (!open) { ui.open = sec.id; ui.armed = null; ui.selected = null; renderAll(); } } },
            el('div', { class: 'top' }, el('span', { class: 'code' }, isRepeat() ? `${sec.codigo} · ciclo ${roman(sec.ciclo)}` : sec.codigo),
                el('span', { class: 'state ' + (pending ? 'todo' : 'done') }, pending ? 'Faltan horas' : 'Completo')),
            el('div', { class: 'name' }, sec.nombre),
            el('div', { class: 'parts' }, parts.map((t) => partRow(sec, t))),
            el('p', { class: 'hint' }, 'El docente de cada parte se cambia en ', el('a', { href: `sections.php?period=${D.period}&campus=${D.campus}&open=${sec.curso}` }, 'Carga horaria'), '.'));
    }
    function entityList() {
        const isRoom = ui.mode === 'room';
        const rows = isRoom ? S.rooms.map((r) => ({ id: r.id, name: r.nombre, sub: r.categoria })) : S.teachers.map((t) => ({ id: t.id, name: t.label, sub: '', of: t.assigned }));
        const hours = (id) => S.blocks.filter((b) => (isRoom ? b.r : b.d) === id).reduce((s, b) => s + hoursOf(b), 0);
        const shown = rows.map((r) => ({ ...r, h: hours(r.id) })).filter((r) => isRoom || r.h > 0);
        return el('div', { class: 'elist' }, el('h2', {}, isRoom ? 'Salones' : 'Docentes con clases'),
            el('button', { type: 'button', class: 'item', 'aria-pressed': ui.picked === null, onclick: () => { ui.picked = null; renderAll(); } }, el('strong', {}, 'Todos')),
            shown.map((r) => el('button', { type: 'button', class: 'item', 'aria-pressed': ui.picked === r.id, onclick: () => { ui.picked = r.id; renderAll(); } },
                el('strong', {}, r.name), r.sub ? el('small', {}, r.sub) : null, el('small', {}, r.of ? `${r.h} de ${r.of} h por semana` : `${r.h} h por semana`))));
    }
    function renderLeft() {
        const box = $('.dash-left');
        const top = box.scrollTop;
        if (ui.mode !== 'cycle') { put(box, entityList()); box.scrollTop = top; return; }
        const secs = visibleSections();
        const cards = secs.map(courseCard);
        if (!isRepeat()) {
            for (const c of S.plan.filter((p) => p.ciclo === ui.cycle && !secs.some((s) => s.curso === p.curso))) {
                cards.push(el('div', { class: 'card2 missing' }, el('div', { class: 'code' }, c.codigo), el('div', { class: 'name' }, c.nombre),
                    el('button', { type: 'button', class: 'button secondary', onclick: () => createSection(c.curso) }, `Crear sección ${ui.letter}`)));
            }
        }
        put(box, el('h2', {}, isRepeat() ? `Repetición, sección ${ui.letter}` : `Cursos del ciclo ${roman(ui.cycle)}`),
            cards.length ? cards : el('p', { class: 'muted' }, 'No hay secciones con esta letra.'));
        box.scrollTop = top;
    }

    // ---- calendar ------------------------------------------------------------------------------------------------------
    // blocks that overlap in time share the width of the day column, side by side
    function lanes(items) {
        const out = new Map();
        const sorted = [...items].sort((x, y) => x.a - y.a || x.b - y.b);
        let cluster = [], clusterEnd = -1;
        const flush = () => {
            const ends = [];
            for (const it of cluster) {
                let c = ends.findIndex((end) => end <= it.a);
                if (c < 0) { c = ends.length; ends.push(0); }
                ends[c] = it.b;
                out.set(it.id, { col: c });
            }
            for (const it of cluster) out.get(it.id).cols = ends.length;
            cluster = [];
        };
        for (const it of sorted) {
            if (it.a >= clusterEnd) { flush(); clusterEnd = it.b; } else clusterEnd = Math.max(clusterEnd, it.b);
            cluster.push(it);
        }
        flush();
        return out;
    }
    function blockLabel(b) {
        const s = by.sec[b.s];
        return ui.mode === 'cycle' ? s.nombre : `${roman(s.ciclo)}-${s.letra} ${s.nombre}`;
    }
    function blockEl(b, lane) {
        const dim = ui.mode === 'cycle' && ui.open && b.s !== ui.open;
        const node = el('div', {
            class: `cb ${CLS[b.t]}${b.id === ui.selected ? ' selected' : ''}${dim ? ' dim' : ''}`, tabindex: 0, 'data-id': b.id,
            title: `${blockLabel(b)}\n${b.t} · ${by.room[b.r]?.nombre} · ${fmt(b.a)}–${fmt(b.b)}\n${by.teacher[b.d]?.label}`,
        }, el('b', {}, blockLabel(b)), el('span', {}, `${b.t} · ${by.room[b.r]?.nombre || ''}`), el('span', {}, surname(b.d)), el('div', { class: 'grip' }));
        place(node, b.a, b.b, lane);
        return node;
    }
    function place(node, a, b, lane) {
        node.style.top = (a - H0) * HH + 1 + 'px';
        node.style.height = (b - a) * HH - 2 + 'px';
        if (lane) {
            node.style.left = `calc(${(lane.col / lane.cols) * 100}% + 2px)`;
            node.style.width = `calc(${100 / lane.cols}% - 4px)`;
        }
    }
    function stripText() {
        const strip = el('div', { class: 'strip' + (ui.armed ? ' on' : ''), id: 'strip' });
        if (ui.armed) {
            const sec = by.sec[ui.armed.s];
            strip.append(el('span', {}, 'Colocando ', el('b', {}, ui.armed.t.toLowerCase()), ' de ', el('b', {}, sec.nombre), `: faltan ${sec.need[ui.armed.t] - doneHours(sec.id, ui.armed.t)} h`),
                el('button', { type: 'button', onclick: () => { ui.armed = null; renderAll(); } }, 'Dejar de colocar'));
        } else {
            strip.append(ui.mode !== 'cycle' ? 'Para colocar horas, vuelve a la vista por ciclo (Más).'
                : ui.open ? 'Toca una parte del curso para empezar a colocar sus horas.' : 'Elige un curso y una parte para colocar sus horas.');
        }
        return strip;
    }
    function renderCenter() {
        const box = $('.dash-center');
        const oldTop = box.querySelector('.cal-scroll')?.scrollTop ?? 0;
        const shown = days();
        const blocks = visibleBlocks();
        const cal = el('div', { class: 'cal' + (ui.armed ? ' armed' : ''), id: 'cal', style: `--hh:${HH}px;--days:${shown.length}` });
        cal.append(el('div', { class: 'cal-head' }), ...shown.map((d) => el('div', { class: 'cal-head' }, d.label)),
            el('div', { class: 'cal-hours' }, Array.from({ length: H1 - H0 }, (_, i) => el('div', {}, fmt(H0 + i)))));
        shown.forEach((d) => {
            const col = el('div', { class: 'cal-day', 'data-day': d.key, style: `height:${(H1 - H0) * HH}px` });
            if (d.key !== 'Sabado' && H0 <= 13 && H1 > 14) col.append(el('div', { class: 'cal-recess', style: `top:${(13 - H0) * HH}px;height:${HH}px` }, 'Receso'));
            col.append(el('div', { class: 'ghost' }));
            const dayBlocks = blocks.filter((b) => b.day === d.key);
            const lane = lanes(dayBlocks);
            dayBlocks.forEach((b) => col.append(blockEl(b, lane.get(b.id))));
            cal.append(col);
        });
        const empty = ui.mode === 'cycle' && !visibleSections().length
            ? el('div', { class: 'notice' }, 'No hay secciones con esta letra en este ciclo. Créalas con el botón de la lista de la izquierda.') : null;
        const noRooms = !S.rooms.length
            ? el('div', { class: 'notice' }, `La sede ${D.campusName} todavía no tiene salones. `, el('a', { href: 'rooms.php' }, 'Registra sus salones'), ' antes de armar horarios.') : null;
        const scroller = el('div', { class: 'cal-scroll' }, noRooms, empty, cal);
        put(box, stripText(), scroller);
        scroller.scrollTop = oldTop;
        cal.addEventListener('pointerdown', onPointerDown);
        cal.addEventListener('pointermove', onPointerMove);
        cal.addEventListener('pointerup', onPointerUp);
        cal.addEventListener('pointercancel', () => { drag = null; renderCenter(); });
        cal.addEventListener('pointerleave', hideGhost);
        cal.addEventListener('keydown', onKey);
    }

    // ---- the selected block: a floating card, only while there is a selection ----------------------------------------------
    function renderInspector() {
        const box = $('#insp');
        const b = S.blocks.find((x) => x.id === ui.selected);
        box.classList.toggle('show', !!b);
        if (!b) { put(box); return; }
        const sec = by.sec[b.s];
        const select = (field, options, current) => el('select', { onchange: (e) => patch(b, field, field === 'tipo_sesion' ? e.target.value : +e.target.value) },
            options.map(([value, text]) => el('option', { value, selected: String(value) === String(current) }, text)));
        put(box,
            el('h3', {}, sec.nombre),
            el('div', { class: 'sub' }, `${sec.codigo} · Ciclo ${roman(sec.ciclo)}, sección ${sec.letra}${sec.rep ? ' (repetición)' : ''}`),
            el('dl', {},
                el('dt', {}, 'Parte'), el('dd', {}, select('tipo_sesion', TYPES.filter((t) => t === b.t || loadOf(b.s, t)).map((t) => [t, t]), b.t)),
                el('dt', {}, 'Docente'), el('dd', {}, by.teacher[b.d]?.label),
                el('dt', {}, 'Cuándo'), el('dd', {}, `${labelOfDay(b.day)} ${fmt(b.a)} a ${fmt(b.b)} (${hoursOf(b)} h)`),
                el('dt', {}, 'Salón'), el('dd', {}, select('salon_id', S.rooms.map((r) => [r.id, `${r.nombre} (${r.categoria})`]), b.r))),
            el('div', { class: 'row' },
                el('button', { type: 'button', class: 'qlink', onclick: () => removeBlock(b) }, 'Quitar bloque'),
                el('button', { type: 'button', class: 'qlink quiet', onclick: () => { ui.selected = null; renderAll(); } }, 'Cerrar')));
    }
    function selectBlock(id) {
        ui.selected = id;
        document.querySelectorAll('.cb.selected').forEach((n) => n.classList.remove('selected'));
        document.querySelector(`.cb[data-id="${id}"]`)?.classList.add('selected');
        renderInspector();
    }

    // ---- drawers: view by, proposals, help --------------------------------------------------------------------------------
    function openDrawer(name) { ui.drawer = name; renderDrawers(); }
    function closeDrawer() { ui.drawer = null; renderDrawers(); }
    function renderDrawers() {
        $('#scrim').classList.toggle('show', !!ui.drawer);
        $('#d-more').classList.toggle('show', ui.drawer === 'more');
        $('#d-props').classList.toggle('show', ui.drawer === 'props');
        if (ui.drawer === 'more') renderMore();
        if (ui.drawer === 'props') renderProps();
    }
    function renderMore() {
        const modes = { cycle: 'Ciclo', room: 'Salón', teacher: 'Docente' };
        const hasSat = S.blocks.some((b) => b.day === 'Sabado');
        put($('#d-more .body'),
            el('section', { class: 'group' }, el('h3', {}, 'Ver el horario por'),
                el('div', { class: 'seg', role: 'group' }, Object.entries(modes).map(([m, label]) =>
                    el('button', { type: 'button', 'aria-pressed': ui.mode === m, onclick: () => { ui.mode = m; ui.picked = null; ui.open = null; ui.armed = null; ui.selected = null; renderAll(); renderMore(); } }, label)))),
            el('section', { class: 'group' }, el('h3', {}, 'Días'),
                el('label', { class: 'switch' }, el('input', { type: 'checkbox', checked: ui.sat || hasSat, disabled: hasSat, onchange: (e) => {
                    ui.sat = e.target.checked;
                    try { localStorage.setItem('dash-sat', ui.sat ? '1' : '0'); } catch (err) { /* private mode: the choice just is not remembered */ }
                    renderAll();
                } }), 'Agregar sábados'),
                hasSat ? el('p', { class: 'muted' }, 'Hay clases el sábado en esta sede, por eso se muestra.') : null),
            warned.length ? el('section', { class: 'group' }, el('h3', {}, `Avisos de esta sesión (${warned.length})`),
                el('ul', { class: 'howto' }, warned.map((w) => el('li', {}, w))), el('button', { type: 'button', class: 'qlink quiet', onclick: () => { warned.length = 0; renderMore(); } }, 'Borrar avisos')) : null,
            el('section', { class: 'group' }, el('h3', {}, 'Colores'),
                el('div', { class: 'dlegend' }, el('span', {}, el('i', { style: 'background:var(--unt-blue)' }), 'Teoría'), el('span', {}, el('i', { style: 'background:var(--unt-green)' }), 'Práctica'),
                    el('span', {}, el('i', { style: 'background:var(--unt-gold)' }), 'Laboratorio'))),
            el('section', { class: 'group' }, el('h3', {}, 'Cómo se usa'),
                el('ol', { class: 'howto' },
                    el('li', {}, 'Asigna el docente de cada parte en Carga horaria.'),
                    el('li', {}, 'Elige un curso y toca la parte que quieres colocar.'),
                    el('li', {}, 'Haz clic en el calendario: el bloque queda donde marca la vista previa.'),
                    el('li', {}, 'Arrastra un bloque para moverlo y estira su borde de abajo para alargarlo.'),
                    el('li', {}, 'Con un bloque elegido: flechas para moverlo, Mayús y flechas para alargarlo, Supr para quitarlo.'),
                    el('li', {}, 'De 13:00 a 14:00 es el receso. Si te equivocas, usa Deshacer o Ctrl + Z.'))),
            el('section', { class: 'group' }, el('h3', {}, 'Acciones'),
                el('button', { type: 'button', class: 'button secondary', onclick: () => window.print() }, 'Imprimir esta vista')));
    }
    function renderProps() {
        const list = S.proposals;
        put($('#d-props .body'), (list.length ? list.map((p) => {
            const sel = el('select', { 'aria-label': 'Salón para la propuesta' }, el('option', { value: '' }, 'Salón…'), S.rooms.map((r) => el('option', { value: r.id }, r.nombre)));
            return el('div', { class: 'prop' },
                el('div', { class: 't' }, `${by.sec[p.s].nombre}, ${p.t}`),
                el('div', { class: 'm' }, `${surname(p.d)} propone ${labelOfDay(p.day)} ${fmt(p.a)} a ${fmt(p.b)}`),
                el('div', { class: 'acts' }, sel, el('button', { type: 'button', onclick: () => proposal('confirm_proposal', p, sel.value) }, 'Confirmar'),
                    el('button', { type: 'button', class: 'secondary', onclick: () => proposal('discard_proposal', p) }, 'Descartar')));
        }) : [el('p', { class: 'muted' }, 'No hay propuestas pendientes. Cuando un docente proponga un horario, aparecerá aquí.')]));
    }
    function renderAll() { renderBar(); renderLeft(); renderCenter(); renderInspector(); renderDrawers(); }

    // ---- undo: every saved change pushes how to reverse it; ids of recreated blocks are remapped in the stack ----------------------
    const undoStack = [];
    const pushUndo = (entry) => { undoStack.push(entry); updateUndo(); };
    function updateUndo() {
        const btn = $('#undo');
        if (btn) { btn.disabled = !undoStack.length; $('#undo-text').textContent = undoStack.length ? `Deshacer (${undoStack.length})` : 'Deshacer'; }
    }
    const snapshot = (b) => ({ day: b.day, start: b.a, end: b.b, tipo_sesion: b.t, docente_id: b.d, salon_id: b.r });
    async function undo() {
        const e = undoStack[undoStack.length - 1];
        if (!e) return;
        try {
            if (e.k === 'create') {
                await api('delete_block', { id: e.id });
                S.blocks = S.blocks.filter((x) => x.id !== e.id);
            } else if (e.k === 'update') {
                const j = await api('update_block', { id: e.id, dia_semana: e.prev.day, ...e.prev });
                Object.assign(S.blocks.find((x) => x.id === e.id) || {}, j.block);
            } else {
                const j = await api('create_block', { seccion_id: e.block.s, dia_semana: e.block.day, ...e.prev });
                for (const o of undoStack) if (o.id === e.block.id) o.id = j.block.id;
                S.blocks.push(j.block);
            }
            undoStack.pop();
            ui.selected = null;
            toast('Cambio deshecho.', 'ok');
        } catch (err) { toast(err.message); }
        renderAll();
    }

    // ---- changes: the screen updates first, the server confirms, and a refusal puts everything back -----------------------
    async function save(b, changes, message = 'Cambio guardado.') {
        const before = { ...b };
        Object.assign(b, changes);
        renderCenter();
        try {
            const j = await api('update_block', { id: b.id, dia_semana: b.day, start: b.a, end: b.b, tipo_sesion: b.t, docente_id: b.d, salon_id: b.r });
            Object.assign(b, j.block);
            pushUndo({ k: 'update', id: b.id, prev: snapshot(before) });
            saved(j, message);
        } catch (e) {
            Object.assign(b, before);
            toast(e.message);
        }
        renderAll();
    }
    function patch(b, field, value) {
        const map = { tipo_sesion: 't', docente_id: 'd', salon_id: 'r' };
        save(b, { [map[field]]: value });
    }
    async function removeBlock(b) { // no confirmation: Deshacer brings it back
        try {
            await api('delete_block', { id: b.id });
            pushUndo({ k: 'delete', id: b.id, block: { ...b }, prev: snapshot(b) });
            S.blocks = S.blocks.filter((x) => x.id !== b.id);
            ui.selected = null;
            toast('Bloque quitado. Puedes deshacerlo.', 'ok');
        } catch (e) { toast(e.message); }
        renderAll();
    }
    async function createSection(curso) {
        try {
            await api('create_section', { curso, letra: ui.letter, period: D.period, campus: D.campus });
            await reload();
            ui.open = visibleSections().find((s) => s.curso === curso)?.id ?? ui.open;
            renderAll();
            toast('Sección creada.', 'ok');
        } catch (e) { toast(e.message); }
    }
    async function proposal(action, p, roomId) {
        if (action === 'confirm_proposal' && !roomId) { toast('Elige el salón de la propuesta.'); return; }
        try {
            await api(action, { id: p.id, seccion_id: p.s, salon_id: +roomId || 0 });
            await reload();
            toast(action === 'confirm_proposal' ? 'Propuesta confirmada como bloque del horario.' : 'Propuesta descartada.', 'ok');
        } catch (e) {
            toast(e.message);
            if (e.reload) await reload();
        }
    }

    // ---- placing hours: only with a part chosen; the preview and the click use the same rules --------------------------------
    const hourAt = (col, e) => Math.min(H1 - 1, H0 + Math.floor((e.clientY - col.getBoundingClientRect().top) / HH));
    // the slot the armed part would take at the pointer, with the reason if it cannot go there
    function slotAt(col, e) {
        const sec = by.sec[ui.armed.s], t = ui.armed.t, day = col.dataset.day;
        const start = hourAt(col, e);
        const left = sec.need[t] - doneHours(sec.id, t);
        const end = Math.min(start + 2, H1, start + left, day !== 'Sabado' && start < 13 ? 13 : H1);
        const teacher = loadOf(sec.id, t)?.d;
        let why = null;
        if (inRecess(day, start, start + 1)) why = 'De 13:00 a 14:00 es el receso.';
        else if (end <= start) why = 'Ya no caben más horas en este tramo.';
        else if (S.blocks.some((o) => o.d === teacher && overlaps(o, day, start, end))) why = 'El docente ya dicta a esa hora.';
        else {
            const wanted = t === 'Laboratorio' ? ['Laboratorio'] : ['Aula', 'Auditorio'];
            const free = (r) => !S.blocks.some((o) => o.r === r.id && overlaps(o, day, start, end));
            // a class goes to an aula before an auditorio; a laboratorio only to a laboratorio unless none is free
            var room = S.rooms.find((r) => wanted[0] === r.categoria && free(r)) || S.rooms.find((r) => wanted.includes(r.categoria) && free(r)) || S.rooms.find(free);
            if (!room) why = 'No hay un salón libre a esa hora.';
        }
        return { sec, t, day, start, end, teacher, room, why };
    }
    function hideGhost() { document.querySelectorAll('.ghost').forEach((g) => { g.style.display = 'none'; }); }
    function showGhost(col, e) {
        hideGhost();
        const g = col.querySelector('.ghost');
        const slot = slotAt(col, e);
        g.style.display = 'block';
        g.style.top = (slot.start - H0) * HH + 1 + 'px';
        g.style.height = Math.max(slot.end - slot.start, 1) * HH - 2 + 'px';
        g.classList.toggle('bad', !!slot.why);
        g.textContent = slot.why ? slot.why : `${fmt(slot.start)} a ${fmt(slot.end)}`;
    }
    async function createAt(col, e) {
        const slot = slotAt(col, e);
        if (slot.why) { toast(slot.why); return; }
        try {
            const j = await api('create_block', { seccion_id: slot.sec.id, tipo_sesion: slot.t, dia_semana: slot.day, start: slot.start, end: slot.end, docente_id: slot.teacher, salon_id: slot.room.id });
            S.blocks.push(j.block);
            pushUndo({ k: 'create', id: j.block.id });
            ui.selected = null;
            if (slot.sec.need[slot.t] - doneHours(slot.sec.id, slot.t) <= 0) { ui.armed = null; saved(j, `${slot.t} completa.`); } else saved(j, 'Bloque colocado.');
        } catch (err) { toast(err.message); }
        renderAll();
    }

    // ---- dragging and stretching -----------------------------------------------------------------------------------------
    let drag = null;
    const dayRects = () => [...document.querySelectorAll('.cal-day')].map((d) => d.getBoundingClientRect());
    function onPointerDown(e) {
        if (e.button !== 0) return;
        const node = e.target.closest('.cb');
        if (!node) {
            const col = e.target.closest('.cal-day');
            if (!col) return;
            if (ui.armed) createAt(col, e); // with no part chosen, a click on an empty cell never creates anything
            else if (ui.selected) { ui.selected = null; renderAll(); }
            return;
        }
        const b = S.blocks.find((x) => x.id === +node.dataset.id);
        selectBlock(b.id);
        const rects = dayRects();
        const shown = days();
        drag = { b, node, resize: !!e.target.closest('.grip'), x0: e.clientX, y0: e.clientY, rects, shown, from: shown.findIndex((d) => d.key === b.day),
            day: b.day, a: b.a, end: b.b, moved: false };
        node.setPointerCapture(e.pointerId);
    }
    function onPointerMove(e) {
        if (!drag) {
            const col = ui.armed && !e.target.closest('.cb') ? e.target.closest('.cal-day') : null;
            if (col) showGhost(col, e); else hideGhost();
            return;
        }
        const { b, node, rects, shown } = drag;
        const dh = Math.round((e.clientY - drag.y0) / HH);
        let idx = rects.findIndex((r) => e.clientX >= r.left && e.clientX < r.right);
        if (idx < 0) idx = e.clientX < rects[0].left ? 0 : rects.length - 1;
        if (drag.resize) {
            drag.end = Math.max(b.a + 1, Math.min(H1, b.b + dh));
            drag.a = b.a;
            drag.day = b.day;
            node.style.height = (drag.end - b.a) * HH - 2 + 'px';
        } else {
            drag.a = Math.max(H0, Math.min(H1 - hoursOf(b), b.a + dh));
            drag.end = drag.a + hoursOf(b);
            drag.day = shown[idx].key;
            node.style.transform = `translate(${rects[idx].left - rects[drag.from].left}px, ${(drag.a - b.a) * HH}px)`;
        }
        drag.moved = drag.day !== b.day || drag.a !== b.a || drag.end !== b.b;
        node.dataset.time = `${labelOfDay(drag.day)} ${fmt(drag.a)} a ${fmt(drag.end)}`;
        node.classList.add('moving');
        node.classList.toggle('bad', drag.moved && (!!localClash(b, drag.day, drag.a, drag.end) || exceeds(b, drag.day, drag.a, drag.end) || inRecess(drag.day, drag.a, drag.end)));
    }
    function onPointerUp() {
        if (!drag) return;
        const { b, node, day, a, end, moved } = drag;
        drag = null;
        if (!moved) { // a plain click: just put the block back as it was
            node.classList.remove('moving', 'bad');
            node.style.transform = '';
            return;
        }
        save(b, { day, a, b: end });
    }
    function onKey(e) {
        const node = e.target.closest('.cb');
        if (!node) return;
        const b = S.blocks.find((x) => x.id === +node.dataset.id);
        const shown = days();
        const dayIdx = shown.findIndex((d) => d.key === b.day);
        let next = null;
        if (e.key === 'Delete' || e.key === 'Backspace') { e.preventDefault(); removeBlock(b); return; }
        if (e.key === 'Escape') { ui.selected = null; renderAll(); return; }
        if (e.key === 'ArrowUp' && e.shiftKey && hoursOf(b) > 1) next = { b: b.b - 1 };
        else if (e.key === 'ArrowDown' && e.shiftKey && b.b < H1) next = { b: b.b + 1 };
        else if (e.key === 'ArrowUp' && !e.shiftKey && b.a > H0) next = { a: b.a - 1, b: b.b - 1 };
        else if (e.key === 'ArrowDown' && !e.shiftKey && b.b < H1) next = { a: b.a + 1, b: b.b + 1 };
        else if (e.key === 'ArrowLeft' && dayIdx > 0) next = { day: shown[dayIdx - 1].key };
        else if (e.key === 'ArrowRight' && dayIdx < shown.length - 1) next = { day: shown[dayIdx + 1].key };
        if (next) {
            e.preventDefault();
            ui.selected = b.id;
            save(b, next).then(() => document.querySelector(`.cb[data-id="${b.id}"]`)?.focus());
        }
    }
    document.addEventListener('keydown', (e) => {
        const typing = /^(INPUT|SELECT|TEXTAREA)$/.test(e.target.tagName);
        if ((e.ctrlKey || e.metaKey) && !e.shiftKey && e.key.toLowerCase() === 'z' && !typing) { e.preventDefault(); undo(); }
        else if (e.key === 'Escape' && !typing) {
            if (ui.drawer) closeDrawer(); else if (ui.armed || ui.selected) { ui.armed = null; ui.selected = null; renderAll(); }
        }
    });

    // ---- start -------------------------------------------------------------------------------------------------------
    function start() {
        index();
        // open on the cycle and section letter with the most sections, so the first screen is not empty; no course is chosen yet
        const counts = {};
        for (const s of S.sections) if (!REPEAT_LETTERS.includes(s.letra)) counts[`${s.ciclo}|${s.letra}`] = (counts[`${s.ciclo}|${s.letra}`] || 0) + 1;
        const best = Object.entries(counts).sort((x, y) => y[1] - x[1] || +y[0].split('|')[0] - +x[0].split('|')[0])[0];
        if (best) [ui.cycle, ui.letter] = [+best[0].split('|')[0], best[0].split('|')[1]];
        if (D.cycle >= 1 && D.cycle <= 10) ui.cycle = D.cycle;
        const drawer = (id, title) => el('aside', { class: 'drawer', id, 'aria-label': title }, el('header', {}, el('h2', {}, title),
            el('button', { type: 'button', class: 'x', 'aria-label': 'Cerrar', onclick: closeDrawer }, '×')), el('div', { class: 'body' }));
        const app = $('#app');
        put(app, el('aside', { class: 'dash-left' }), el('main', { class: 'dash-center' }), el('div', { class: 'inspector', id: 'insp' }));
        document.body.append(el('div', { class: 'scrim', id: 'scrim', onclick: closeDrawer }), drawer('d-more', 'Más opciones'), drawer('d-props', 'Propuestas de docentes'));
        renderAll();
    }
    start();
})();
