(function () {
    'use strict';

    const root = document.querySelector('.planner');
    if (!root || !window.L) {
        return;
    }

    const { $, $$, esc, icon, fmtKm, fmtTime, decodePolyline, api, stat } = window.MT;
    const LOGGED = document.body.dataset.user !== '';
    const BASE = root.dataset.base;
    const AVG_KMH = parseFloat(root.dataset.avgKmh) || 50;
    const POI_ICON = window.MT.POI_ICON;

    // ---------------------------------------------------------------- map

    const map = L.map('map', { zoomControl: false, attributionControl: true }).setView([49.8, 15.5], 7);
    L.control.zoom({ position: 'bottomright' }).addTo(map);

    window.MT.addBaseLayer(map, root.dataset.mapyKey);
    map.attributionControl.addAttribution('Silnice a místa &copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OSM</a>, trasy <a href="https://openrouteservice.org/" target="_blank" rel="noopener">openrouteservice</a>');

    // ---------------------------------------------------------------- fun roads layer

    const roadsLayer = L.layerGroup().addTo(map);
    const poisLayer = L.layerGroup();
    const shownRoads = new Map();
    const shownPois = new Map();
    let viewToken = 0;

    function funColor(score) {
        if (score >= 70) { return '#d7263d'; }
        if (score >= 50) { return '#f29b11'; }
        return '#3f8fd2';
    }

    function bboxParam() {
        const b = map.getBounds();
        return [b.getWest(), b.getSouth(), b.getEast(), b.getNorth()].map((v) => v.toFixed(5)).join(',');
    }

    async function refreshLayers() {
        const token = ++viewToken;
        const z = map.getZoom();
        if ($('#layer-roads').checked) {
            if (z < 9) {
                roadsLayer.clearLayers();
                shownRoads.clear();
            } else {
                const min = z < 10 ? 60 : z < 11 ? 45 : 30;
                try {
                    const data = await api('/segments?min=' + min + '&bbox=' + bboxParam());
                    if (token !== viewToken) { return; }
                    const keep = new Set();
                    data.segments.forEach((s) => {
                        keep.add(s.id);
                        if (shownRoads.has(s.id)) { return; }
                        const line = L.polyline(decodePolyline(s.geom), { color: funColor(s.score), weight: 4, opacity: 0.85 });
                        line.bindTooltip(`<b>${esc(s.name || 'Bez názvu')}</b><br>${fmtKm(s.km)} · zábava ${Math.round(s.score)}/100`, { sticky: true });
                        line.addTo(roadsLayer);
                        shownRoads.set(s.id, line);
                    });
                    shownRoads.forEach((line, id) => {
                        if (!keep.has(id)) { roadsLayer.removeLayer(line); shownRoads.delete(id); }
                    });
                } catch (e) { /* layer is optional */ }
            }
        }
        if ($('#layer-pois').checked) {
            if (z < 10) {
                poisLayer.clearLayers();
                shownPois.clear();
            } else {
                try {
                    const data = await api('/pois?bbox=' + bboxParam());
                    if (token !== viewToken) { return; }
                    data.pois.forEach((p) => {
                        if (!shownPois.has(p.id)) {
                            const m = poiMarker(p).addTo(poisLayer);
                            shownPois.set(p.id, m);
                        }
                    });
                } catch (e) { /* layer is optional */ }
            }
        }
    }

    function poiMarker(p, highlight) {
        const m = L.marker([p.lat, p.lng], {
            icon: L.divIcon({ className: '', html: `<span class="poi-marker${highlight ? ' poi-marker--highlight' : ''}">${icon(POI_ICON[p.type] || 'pin')}</span>`, iconSize: [26, 26], iconAnchor: [13, 13] }),
            keyboard: true,
            title: p.name || p.label,
        });
        m.bindPopup(() => poiPopup(p), popupOpts());
        return m;
    }

    // Keep popups clear of the planner panel, which covers the left of the map on desktop.
    function popupOpts() {
        const wide = window.matchMedia('(min-width: 900px)').matches;
        return { maxWidth: 280, autoPanPaddingTopLeft: wide ? [440, 150] : [10, 70], autoPanPaddingBottomRight: [20, 20] };
    }

    // Both search for the place's name around its position, so they open the place card (photos, reviews),
    // not a random namesake. Without a name they just show the spot.
    function gmapsPlace(p) {
        const ll = p.lat.toFixed(6) + ',' + p.lng.toFixed(6);
        return p.name
            ? 'https://www.google.com/maps/search/' + encodeURIComponent(p.name) + '/@' + ll + ',15z'
            : 'https://www.google.com/maps/search/?api=1&query=' + ll;
    }

    function mapyPlace(p) {
        const center = p.lng.toFixed(6) + ',' + p.lat.toFixed(6);
        return p.name
            ? 'https://mapy.com/fnc/v1/search?mapset=outdoor&zoom=15&center=' + center + '&query=' + encodeURIComponent(p.name)
            : 'https://mapy.com/fnc/v1/showmap?mapset=outdoor&zoom=16&marker=true&center=' + center;
    }

    let openPopup = null;
    map.on('popupopen', (e) => { openPopup = e.popup; });
    map.on('popupclose', () => { openPopup = null; });

    function poiPopup(p) {
        const r = state.routes[state.selected];
        const added = !!(r && (r.added || []).some((a) => a.id === p.id));
        const el = document.createElement('div');
        el.className = 'poi-popup';
        el.innerHTML = `${p.wikidata ? '<figure class="poi-popup__photo" hidden></figure>' : ''}
            <b class="poi-popup__name">${esc(p.name || p.label)}</b>
            <span class="poi-popup__meta">${esc(p.label)}${p.ele ? ', ' + p.ele + ' m n. m.' : ''}</span>
            ${r && p.offset_m != null ? `<span class="poi-popup__meta">${esc(poiHint(p))}</span>` : ''}
            <span class="poi-popup__actions">
                ${added ? '<span class="poi-popup__done">✓ Je v trase</span>' : ''}
                ${r && !added ? '<button class="btn btn--accent btn--small" type="button">Přidat do trasy</button>' : ''}
            </span>
            <span class="poi-popup__links">Detail místa:
                <a href="${esc(mapyPlace(p))}" target="_blank" rel="noopener">Mapy.com</a>
                <a href="${esc(gmapsPlace(p))}" target="_blank" rel="noopener">Google Maps</a>
            </span>
            ${p.osm_id ? '<div class="stars"></div>' : ''}`;
        const add = el.querySelector('.btn');
        if (add) { add.addEventListener('click', () => { map.closePopup(); addStop(p); }); }
        if (p.wikidata) { loadPhoto(p.wikidata, el.querySelector('.poi-popup__photo')); }
        if (p.osm_id) { window.MT.stars(el.querySelector('.stars'), p.osm_id, p.name || p.label); }
        return el;
    }

    const photos = new Map();

    async function loadPhoto(qid, fig) {
        try {
            if (!photos.has(qid)) { photos.set(qid, (await api('/photo?q=' + encodeURIComponent(qid))).photo); }
        } catch (e) { photos.set(qid, null); }
        const ph = photos.get(qid);
        if (!ph) { return; }
        const img = new Image();
        img.alt = '';
        img.width = 248;
        img.height = 160;
        img.addEventListener('load', () => {
            fig.hidden = false;
            if (openPopup && openPopup.getElement() && openPopup.getElement().contains(fig)) { openPopup.update(); }
        });
        img.src = ph.url;
        fig.append(img);
        const cap = document.createElement('figcaption');
        cap.innerHTML = `Foto: <a href="${esc(ph.page)}" target="_blank" rel="noopener">${esc(ph.author || 'Wikimedia Commons')}</a>${ph.license ? ', ' + esc(ph.license) : ''}`;
        fig.append(cap);
    }

    async function addStop(p) {
        const i = state.selected;
        const r = state.routes[i];
        if (!r || !state.lastReq) { return; }
        const name = p.name || p.label;
        status('Přidávám do trasy: ' + name + '…');
        try {
            const data = await api('/stop', Object.assign({}, state.lastReq, { waypoints: r.waypoints, poi: { lat: p.lat, lng: p.lng }, kind: r.kind }));
            stat('misto');
            const n = Object.assign(data.route, {
                latlngs: decodePolyline(data.route.geometry),
                stretches: r.stretches,
                added: (r.added || []).concat([{ id: p.id, name }]),
            });
            const b = state.base;
            n.extra = b && n.kind !== 'baseline'
                ? { km: Math.round((n.stats.distance_km - b.distance_km) * 10) / 10, min: n.stats.duration_min - b.duration_min }
                : null;
            state.routes[i] = n;
            status('');
            renderResults();
            selectRoute(i, true);
        } catch (err) {
            status(err.message, true);
        }
    }

    let moveTimer = null;
    map.on('moveend', () => {
        clearTimeout(moveTimer);
        moveTimer = setTimeout(refreshLayers, 250);
    });
    $('#layer-roads').addEventListener('change', (e) => {
        if (e.target.checked) { roadsLayer.addTo(map); refreshLayers(); } else { map.removeLayer(roadsLayer); }
    });
    $('#layer-pois').addEventListener('change', (e) => {
        if (e.target.checked) { poisLayer.addTo(map); refreshLayers(); } else { map.removeLayer(poisLayer); }
    });

    // ---------------------------------------------------------------- start / end

    const MY_PLACE = 'Moje poloha';
    const form = $('#trip-form');
    const state = { start: null, end: null, active: 'start', routes: [], selected: -1 };
    const pins = { start: null, end: null };

    function mode() {
        return form.querySelector('input[name="mode"]:checked').value;
    }

    function setPoint(role, lat, lng, label) {
        state[role] = { lat, lng };
        const input = $('#' + role + '-input');
        input.value = label || lat.toFixed(5) + ', ' + lng.toFixed(5);
        if (pins[role]) { map.removeLayer(pins[role]); }
        const text = role === 'start' ? (mode() === 'loop' ? '●' : 'A') : 'B';
        pins[role] = L.marker([lat, lng], {
            draggable: true,
            icon: L.divIcon({ className: '', html: `<span class="map-marker${role === 'end' ? ' map-marker--end' : ''}"><span>${text}</span></span>`, iconSize: [34, 34], iconAnchor: [17, 34] }),
            title: role === 'start' ? 'Start' : 'Cíl',
        }).addTo(map);
        pins[role].on('dragend', (e) => {
            const p = e.target.getLatLng();
            setPoint(role, p.lat, p.lng);
        });
        if (role === 'start' && mode() === 'a2b' && !state.end) {
            state.active = 'end';
        }
    }

    map.on('click', (e) => {
        const role = mode() === 'a2b' ? state.active : 'start';
        setPoint(role, e.latlng.lat, e.latlng.lng);
        if (role === 'end') { state.active = 'start'; }
    });

    form.addEventListener('change', (e) => {
        if (e.target.name === 'mode') {
            const a2b = mode() === 'a2b';
            $('.place-field[data-role="end"]').hidden = !a2b;
            if (!a2b && pins.end) { map.removeLayer(pins.end); pins.end = null; state.end = null; }
            if (state.start) { setPoint('start', state.start.lat, state.start.lng, $('#start-input').value); }
            state.active = a2b && state.start ? 'end' : 'start';
        }
        if (e.target.name === 'target_type') { configureTarget(); }
    });

    $('[data-action="locate"]').addEventListener('click', () => {
        if (!navigator.geolocation) { status('Prohlížeč neumí zjistit polohu.', true); return; }
        status('Zjišťuji polohu…');
        navigator.geolocation.getCurrentPosition((pos) => {
            setPoint('start', pos.coords.latitude, pos.coords.longitude, MY_PLACE);
            map.setView([pos.coords.latitude, pos.coords.longitude], 10);
            status('');
        }, () => status('Polohu se nepodařilo zjistit. Klikni do mapy nebo hledej.', true), { enableHighAccuracy: true, timeout: 10000 });
    });

    $$('.place-field').forEach((field) => {
        const role = field.dataset.role;
        const input = $('.place-field__input', field);
        const list = $('.place-field__results', field);
        let timer = null;
        let items = [];
        let cursor = -1;

        const close = () => { list.hidden = true; input.setAttribute('aria-expanded', 'false'); cursor = -1; };
        const choose = (i) => {
            const it = items[i];
            if (!it) { return; }
            setPoint(role, it.lat, it.lng, it.label);
            map.setView([it.lat, it.lng], Math.max(map.getZoom(), 10));
            close();
        };
        const render = () => {
            list.innerHTML = items.map((it, i) => `<li class="place-field__option" role="option" id="${role}-opt-${i}" aria-selected="${i === cursor}" data-i="${i}">${esc(it.label)}<small>${esc(it.detail)}</small></li>`).join('');
            list.hidden = items.length === 0;
            input.setAttribute('aria-expanded', String(items.length > 0));
            input.setAttribute('aria-activedescendant', cursor >= 0 ? role + '-opt-' + cursor : '');
        };

        input.addEventListener('focus', () => { state.active = role; });
        input.addEventListener('input', () => {
            clearTimeout(timer);
            const q = input.value.trim();
            if (q.length < 3) { items = []; render(); return; }
            timer = setTimeout(async () => {
                try {
                    items = (await api('/geocode?q=' + encodeURIComponent(q))).items;
                    cursor = -1;
                    render();
                } catch (e) { items = []; render(); status(e.message, true); }
            }, 300);
        });
        input.addEventListener('keydown', (e) => {
            if (list.hidden) { return; }
            if (e.key === 'ArrowDown') { cursor = Math.min(items.length - 1, cursor + 1); render(); e.preventDefault(); }
            if (e.key === 'ArrowUp') { cursor = Math.max(0, cursor - 1); render(); e.preventDefault(); }
            if (e.key === 'Enter') { choose(cursor >= 0 ? cursor : 0); e.preventDefault(); }
            if (e.key === 'Escape') { close(); }
        });
        list.addEventListener('mousedown', (e) => {
            const li = e.target.closest('[data-i]');
            if (li) { e.preventDefault(); choose(Number(li.dataset.i)); }
        });
        input.addEventListener('blur', () => setTimeout(close, 150));
    });

    // ---------------------------------------------------------------- target slider

    const target = $('#target');
    const targetOut = $('#target-out');
    const targetHint = $('#target-hint');
    const saved = { time: 3, km: 150 };

    function configureTarget() {
        const type = form.querySelector('input[name="target_type"]:checked').value;
        if (type === 'km') { target.min = 30; target.max = 500; target.step = 10; target.value = saved.km; }
        else { target.min = 1; target.max = 8; target.step = 0.5; target.value = saved.time; }
        updateTarget();
    }

    function updateTarget() {
        const type = form.querySelector('input[name="target_type"]:checked').value;
        const v = parseFloat(target.value);
        saved[type] = v;
        if (type === 'km') {
            targetOut.textContent = v + ' km';
            targetHint.textContent = '≈ ' + fmtTime(v / AVG_KMH * 60) + ' jízdy při ' + AVG_KMH + ' km/h';
        } else {
            targetOut.textContent = String(v).replace('.', ',') + ' h';
            targetHint.textContent = '≈ ' + Math.round(v * AVG_KMH) + ' km při ' + AVG_KMH + ' km/h po okreskách';
        }
        target.setAttribute('aria-valuetext', targetOut.textContent);
    }

    target.addEventListener('input', updateTarget);

    function formSettings() {
        return {
            mode: mode(),
            target_type: form.querySelector('input[name="target_type"]:checked').value,
            target_value: parseFloat(target.value),
            prefs: { curves: +$('#pref-curves').value, hills: +$('#pref-hills').value, views: +$('#pref-views').value },
            avoid: $$('input[name="avoid"]:checked', form).map((i) => i.value),
        };
    }

    // The last plan kept in this browser: { settings, routes, selected, lastReq, base }.
    function loadPlan() {
        try { return JSON.parse(localStorage.getItem(window.MT.PLAN_KEY)); } catch (e) { return null; }
    }

    const plan = loadPlan();

    // What the rider used last time: in this browser, otherwise on the account.
    function applySettings() {
        const s = (plan && plan.settings) || (root.dataset.settings ? JSON.parse(root.dataset.settings) : null);
        if (!s) { return; }
        const check = (name, value) => {
            const input = form.querySelector(`input[name="${name}"][value="${value}"]`);
            if (input) { input.checked = true; }
        };
        check('mode', s.mode);
        check('target_type', s.target_type);
        if (s.target_value > 0) { saved[s.target_type] = s.target_value; }
        ['curves', 'hills', 'views'].forEach((k) => { if (s.prefs && k in s.prefs) { $('#pref-' + k).value = s.prefs[k]; } });
        if (s.avoid) { $$('input[name="avoid"]', form).forEach((i) => { i.checked = s.avoid.includes(i.value); }); }
        $('.place-field[data-role="end"]').hidden = mode() !== 'a2b';
        if (s.start) {
            setPoint('start', s.start.lat, s.start.lng, s.start.label);
            map.setView([s.start.lat, s.start.lng], 10, { animate: false }); // an animation would end after restoreRoutes() and override its view
        }
        if (s.end && mode() === 'a2b') {
            setPoint('end', s.end.lat, s.end.lng, s.end.label);
            state.active = 'start';
        }
    }

    applySettings();
    configureTarget();

    // ---------------------------------------------------------------- generate

    const submit = $('.trip-form__submit');
    const statusEl = $('.trip-form__status');
    const routeLayer = L.layerGroup().addTo(map);
    const extrasLayer = L.layerGroup().addTo(map);

    function status(msg, isError) {
        statusEl.textContent = msg;
        statusEl.classList.toggle('trip-form__status--error', !!isError);
    }

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (!state.start) { status('Nejdřív vyber start: hledej, použij polohu nebo klikni do mapy.', true); $('#start-input').focus(); return; }
        if (mode() === 'a2b' && !state.end) { status('Vyber ještě cíl.', true); $('#end-input').focus(); return; }

        const body = Object.assign(formSettings(), {
            start: state.start,
            start_label: $('#start-input').value === MY_PLACE ? '' : $('#start-input').value,
            end: mode() === 'a2b' ? state.end : null,
        });

        submit.setAttribute('aria-busy', 'true');
        submit.disabled = true;
        status('Hledám zatáčky, počítám trasy… (pár vteřin)');
        try {
            const data = await api('/generate', body);
            stat('trasa', body.mode);
            state.routes = data.routes.map((r) => Object.assign(r, { latlngs: decodePolyline(r.geometry) }));
            state.lastReq = body;
            const base = state.routes.find((r) => r.kind === 'baseline');
            state.base = base ? base.stats : null;
            status('');
            renderResults();
            selectRoute(0, true);
            const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            $('#results').scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'start' });
        } catch (err) {
            status(err.message, true);
        } finally {
            submit.removeAttribute('aria-busy');
            submit.disabled = false;
        }
    });

    // More trips on other roads than those already offered.
    async function generateMore(btn) {
        const exclude = [...new Set(state.routes.flatMap((r) => r.stretches.map((s) => s.id)))];
        btn.setAttribute('aria-busy', 'true');
        btn.disabled = true;
        try {
            const data = await api('/generate', Object.assign({}, state.lastReq, { exclude }));
            stat('dalsi');
            const first = state.routes.length;
            const b = state.base;
            data.routes.forEach((r) => {
                r.latlngs = decodePolyline(r.geometry);
                if (b) { r.extra = { km: Math.round((r.stats.distance_km - b.distance_km) * 10) / 10, min: r.stats.duration_min - b.duration_min }; }
                state.routes.push(r);
            });
            renderResults();
            selectRoute(first, true);
            const card = $(`.route-card[data-i="${first}"]`);
            if (card) { card.focus(); }
        } catch (err) {
            renderMore(err.message);
        }
    }

    function renderMore(error) {
        const box = $('#results-more');
        box.innerHTML = (error ? `<p class="alert alert--error" role="alert">${esc(error)}</p>` : '') + (LOGGED
            ? `<button class="btn btn--outline btn--block" type="button">${icon('refresh')}Vygenerovat další trasy<span class="spinner" aria-hidden="true"></span></button>`
            : `<p class="results__hint">Nelíbí se ti žádná? <a href="${BASE}co-prinese-registrace">S účtem</a> si necháš vygenerovat další po jiných silnicích.</p>`);
        const btn = $('button', box);
        if (btn) { btn.addEventListener('click', () => generateMore(btn)); }
    }

    function gauge(score) {
        const c = 2 * Math.PI * 27;
        return `<span class="route-card__gauge"><svg viewBox="0 0 64 64" aria-hidden="true"><circle class="route-card__gauge-track" cx="32" cy="32" r="27"/><circle class="route-card__gauge-value" cx="32" cy="32" r="27" stroke-dasharray="${c.toFixed(1)}" stroke-dashoffset="${(c * (1 - score / 100)).toFixed(1)}"/></svg><span class="route-card__score">${score}</span></span>`;
    }

    const BAR_HELP = {
        zatáčky: 'Kolik trasy vede zatáčkami, ostré se počítají víc.',
        kopce: 'Stoupání a klesání na kilometr.',
        místa: 'Rozhledny, vyhlídky, hrady a další místa do 1,5 km od trasy.',
        klid: 'Nejede se tam a zpět po stejné silnici a ne po rychlých hlavních tazích.',
    };

    function bar(label, v) {
        return `<span class="fun-bar" title="${BAR_HELP[label]} ${v} ze 100.">${label}<span class="fun-bar__track"><span class="fun-bar__fill" data-w="${v}"></span></span></span>`;
    }

    function routeTitle(r, i) {
        if (r.kind === 'baseline') { return 'Klasická trasa'; }
        if (r.kind === 'long') { return 'Delší, ale zábavnější'; }
        return 'Varianta ' + (state.routes.slice(0, i).filter((x) => x.kind === 'fun').length + 1);
    }

    function routeNote(r) {
        let text = '';
        if (r.kind === 'baseline') {
            text = 'nejrychlejší cesta, pro srovnání';
        } else if (r.extra) {
            const fmtDiff = (v, unit) => (v >= 0 ? '+' : '−') + String(Math.abs(v)).replace('.', ',') + ' ' + unit;
            text = fmtDiff(r.extra.km, 'km') + ', ' + fmtDiff(r.extra.min, 'min') + ' oproti klasické';
        } else if (r.kind === 'long') {
            text = 'všechny varianty v zadané délce měly pod 80 bodů';
        }
        return text ? `<span class="route-card__note">${text}</span>` : '';
    }

    function renderResults() {
        const list = $('#results-list');
        list.innerHTML = state.routes.map((r, i) => `
            <li><button class="route-card${r.kind === 'fun' ? '' : ' route-card--' + r.kind}" type="button" data-i="${i}" aria-pressed="false" aria-label="${routeTitle(r, i)}, zábava ${r.score} ze 100">
                ${gauge(r.score)}
                <span class="route-card__title">${routeTitle(r, i)}</span>
                <span class="route-card__stats"><span><b>${fmtKm(r.stats.distance_km)}</b></span><span><b>${fmtTime(r.stats.duration_min)}</b></span><span>↗ <b>${r.stats.ascent_m} m</b></span></span>
                ${routeNote(r)}
                <span class="route-card__bars">${bar('zatáčky', r.parts.curves)}${bar('kopce', r.parts.hills)}${bar('místa', r.parts.views)}${bar('klid', r.parts.calm)}</span>
            </button></li>`).join('');
        renderMore();
        $('#results').hidden = false;
        // Set via CSSOM: inline style attributes are blocked by the CSP.
        $$('.fun-bar__fill', list).forEach((el) => { el.style.width = el.dataset.w + '%'; });
    }

    $('#results-list').addEventListener('click', (e) => {
        const btn = e.target.closest('.route-card');
        if (btn) { selectRoute(Number(btn.dataset.i), true); }
    });

    function selectRoute(i, fit, animate = true) {
        state.selected = i;
        routeLayer.clearLayers();
        extrasLayer.clearLayers();
        state.routes.forEach((r, k) => {
            if (k === i) { return; }
            L.polyline(r.latlngs, { color: '#6b7280', weight: 4, opacity: 0.55 }).on('click', () => selectRoute(k, false)).addTo(routeLayer);
        });
        const r = state.routes[i];
        L.polyline(r.latlngs, { color: '#FFC800', weight: 10, opacity: 0.95 }).addTo(routeLayer);
        L.polyline(r.latlngs, { color: '#191919', weight: 4, opacity: 1 }).addTo(routeLayer);
        r.pois.filter((p) => p.offset_m <= 3000).slice(0, 12).forEach((p) => poiMarker(p, true).addTo(extrasLayer));
        $$('.route-card').forEach((b) => b.setAttribute('aria-pressed', String(Number(b.dataset.i) === i)));
        renderDetail(r, i);
        if (fit) {
            const wide = window.matchMedia('(min-width: 900px)').matches;
            map.fitBounds(L.latLngBounds(r.latlngs), { animate, paddingTopLeft: wide ? [430, 30] : [20, 20], paddingBottomRight: wide ? [30, 30] : [20, 200] });
        }
    }

    function profileSvg(profile) {
        if (!profile.length) { return ''; }
        const maxKm = profile[profile.length - 1][0] || 1;
        const eles = profile.map((p) => p[1]);
        const lo = Math.min(...eles);
        const hi = Math.max(...eles);
        const span = Math.max(50, hi - lo);
        const pts = profile.map((p) => [(p[0] / maxKm * 300).toFixed(1), (90 - (p[1] - lo) / span * 80).toFixed(1)]);
        const line = pts.map((p) => p.join(',')).join(' ');
        return `<div class="profile"><svg viewBox="0 0 300 90" preserveAspectRatio="none" role="img" aria-label="Výškový profil od ${lo} do ${hi} metrů"><polygon class="profile__area" points="0,90 ${line} 300,90"/><polyline class="profile__line" points="${line}"/></svg>
            <div class="profile__legend"><span>${lo} m</span><span>výškový profil</span><span>${hi} m</span></div></div>`;
    }

    function poiHint(p) {
        if (p.offset_m < 300) { return `přímo na trase, ${fmtKm(p.along_km)} od startu`; }
        return `za ${fmtKm(p.along_km)} odboč ${p.side === 'left' ? 'doleva' : 'doprava'}, +${fmtKm(p.detour_km)}`;
    }

    function gpx(r) {
        const pts = r.latlngs.map((p) => `<trkpt lat="${p[0].toFixed(6)}" lon="${p[1].toFixed(6)}"/>`).join('');
        return `<?xml version="1.0" encoding="UTF-8"?>\n<gpx version="1.1" creator="Moto Trips" xmlns="http://www.topografix.com/GPX/1/1"><metadata><name>Moto Trips ${new Date().toISOString().slice(0, 10)}</name></metadata><trk><name>Moto Trips</name><trkseg>${pts}</trkseg></trk></gpx>`;
    }

    function renderDetail(r, i) {
        const d = $('#detail');
        const stages = r.links.google_stages.length
            ? `<details class="detail__stages"><summary>Google Maps po etapách (${r.links.google_stages.length})</summary><ol>${r.links.google_stages.map((u, k) => `<li><a href="${esc(u)}" target="_blank" rel="noopener">Etapa ${k + 1}</a></li>`).join('')}</ol></details>`
            : '';
        const waze = `<details class="detail__stages"><summary>Waze bod po bodu (${r.links.waze.length})</summary><ol>${r.links.waze.map((u, k) => `<li><a href="${esc(u)}" target="_blank" rel="noopener">${k === r.links.waze.length - 1 ? 'Cíl' : 'Bod ' + (k + 1)}</a></li>`).join('')}</ol></details>`;
        const stretches = r.stretches.length
            ? `<div><p class="form__label">Zábavné úseky na trase</p><ul class="detail__stretches">${r.stretches.map((s) => `<li>${esc(s.name || 'bez názvu')}<span>${fmtKm(s.km)} · ${Math.round(s.score)}/100</span></li>`).join('')}</ul></div>`
            : '';
        const pois = r.pois.slice(0, 10);
        const poiList = pois.length
            ? `<div><p class="form__label">Zajímavá místa po cestě a kousek vedle</p><ul class="poi-list">${pois.map((p, k) => `<li class="poi-list__item" data-k="${k}" tabindex="0"><span class="poi-list__icon">${icon(POI_ICON[p.type] || 'pin')}</span><span class="poi-list__name">${esc(p.name || p.label)}</span><span class="poi-list__meta">${esc(p.label)}${p.ele ? ' · ' + p.ele + ' m n. m.' : ''}</span><span class="poi-list__hint">${poiHint(p)}</span></li>`).join('')}</ul></div>`
            : '';
        d.innerHTML = `
            <div><p class="detail__kicker">${routeTitle(r, i)} · zábava ${r.score}/100</p>
            ${r.added ? `<p class="detail__added">Přidaná místa: ${r.added.map((a) => esc(a.name)).join(', ')}</p>` : ''}
            <h2 class="detail__title">${fmtKm(r.stats.distance_km)}, ${fmtTime(r.stats.duration_min)}</h2></div>
            ${profileSvg(r.profile)}
            <div class="detail__exports">
                ${LOGGED
                    ? (r.savedUrl ? `<a class="btn btn--accent btn--small" href="${esc(r.savedUrl)}">${icon('check')}Uloženo, otevřít</a>` : `<button class="btn btn--accent btn--small" type="button" data-action="save">${icon('bookmark')}Uložit trasu</button>`)
                    : `<a class="btn btn--accent btn--small" href="${BASE}registrace?trasa=${esc(r.id)}">${icon('bookmark')}Uložit trasu</a>`}
                <button class="btn btn--outline btn--small" type="button" data-action="share">${icon('share')}Sdílet</button>
            </div>
            <div class="detail__share" id="detail-share" aria-live="polite"></div>
            <div class="detail__exports">
                <a class="btn btn--dark btn--small" data-stat="export" data-stat-detail="google" href="${esc(r.links.google)}" target="_blank" rel="noopener">${icon('nav')}Google Maps</a>
                <a class="btn btn--outline btn--small" data-stat="export" data-stat-detail="waze" href="${esc(r.links.waze[0])}" target="_blank" rel="noopener">${icon('nav')}Waze</a>
                <button class="btn btn--outline btn--small" type="button" data-action="gpx">${icon('download')}GPX</button>
            </div>
            ${stages}${waze}
            <p class="detail__note">Google Maps a Waze si trasu přepočítají po svém. Průjezdní body jsou uprostřed zábavných úseků, aby je nemohly objet. Waze umí jen jeden cíl, proto jede bod po bodu. Přesně trasu přenese jen GPX.</p>
            ${stretches}${poiList}`;
        d.hidden = false;
        const saveBtn = $('[data-action="save"]', d);
        if (saveBtn) { saveBtn.addEventListener('click', () => saveTrip(r, saveBtn).then(() => { stat('ulozeni'); if (state.routes[state.selected] === r) { renderDetail(r, i); } }).catch(() => {})); }
        const shareBtn = $('[data-action="share"]', d);
        shareBtn.addEventListener('click', () => saveTrip(r, shareBtn).then(() => showShare(r)).catch(() => {}));
        $('[data-action="gpx"]', d).addEventListener('click', () => {
            stat('export', 'gpx');
            const blob = new Blob([gpx(r)], { type: 'application/gpx+xml' });
            const a = document.createElement('a');
            a.href = URL.createObjectURL(blob);
            a.download = 'moto-trips-' + new Date().toISOString().slice(0, 10) + '.gpx';
            document.body.appendChild(a);
            a.click();
            setTimeout(() => { URL.revokeObjectURL(a.href); a.remove(); }, 500);
        });
        $$('.poi-list__item', d).forEach((li) => {
            const open = () => {
                const p = pois[Number(li.dataset.k)];
                map.setView([p.lat, p.lng], Math.max(map.getZoom(), 13));
                L.popup(popupOpts()).setLatLng([p.lat, p.lng]).setContent(poiPopup(p)).openOn(map);
            };
            li.addEventListener('click', open);
            li.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); open(); } });
        });
    }

    // Gives the trip its own page. For a logged in rider that also saves it to their trips.
    async function saveTrip(r, btn) {
        if (r.url) { return; }
        btn.disabled = true;
        btn.setAttribute('aria-busy', 'true');
        try {
            const data = await api('/trips', { id: r.id });
            r.url = data.url;
            r.savedUrl = data.saved ? data.url : null;
        } catch (err) {
            $('#detail-share').innerHTML = `<p class="alert alert--error">${esc(err.message)}</p>`;
            throw err;
        } finally {
            btn.disabled = false;
            btn.removeAttribute('aria-busy');
        }
    }

    function showShare(r) {
        const box = $('#detail-share');
        box.innerHTML = '';
        box.append($('#share-template').content.cloneNode(true));
        window.MT.initShare($('[data-share]', box), r.url, `Trasa na motorku, ${fmtKm(r.stats.distance_km)}`);
        const note = document.createElement('p');
        note.className = 'detail__note';
        note.innerHTML = `Kdo má <a href="${esc(r.url)}">odkaz na trasu</a>, uvidí ji celou i s místem startu.${LOGGED ? ' Najdeš ji i v Mých trasách.' : ''}`;
        box.append(note);
    }

    // ---------------------------------------------------------------- last plan in this browser

    // "Moje poloha" is kept as coordinates: next time the rider may be somewhere else.
    function pointWithLabel(role) {
        const label = $('#' + role + '-input').value;
        return state[role] && Object.assign({ label: label === MY_PLACE ? '' : label }, state[role]);
    }

    function serializePlan() {
        return JSON.stringify({
            settings: Object.assign(formSettings(), { start: pointWithLabel('start'), end: pointWithLabel('end') }),
            routes: state.routes.map((r) => Object.assign({}, r, { latlngs: undefined })),
            selected: state.selected,
            lastReq: state.lastReq,
            base: state.base,
        });
    }

    function restoreRoutes() {
        if (!plan || !Array.isArray(plan.routes) || !plan.routes.length) { return; }
        const savedTrips = JSON.parse(root.dataset.savedTrips || '{}');
        try {
            state.routes = plan.routes.map((r) => {
                // The account decides what is saved: the trip may have been deleted, or saved right after registering.
                const savedUrl = savedTrips[r.id] || null;
                return Object.assign(r, { latlngs: decodePolyline(r.geometry), savedUrl, url: LOGGED ? savedUrl : r.url });
            });
            state.lastReq = plan.lastReq;
            state.base = plan.base;
            renderResults();
            selectRoute(state.routes[plan.selected] ? plan.selected : 0, true, false);
            $('#results').scrollIntoView({ block: 'start' });
        } catch (e) { // a plan from an older version of the planner
            state.routes = [];
            state.selected = -1;
            routeLayer.clearLayers();
            extrasLayer.clearLayers();
            $('#results').hidden = true;
            $('#detail').hidden = true;
        }
    }

    restoreRoutes();
    let storedPlan = serializePlan();

    // Written on leaving, and only when something changed, so an idle tab does not overwrite a newer plan.
    function storePlan() {
        const now = serializePlan();
        if (now === storedPlan || window.MT.forgetPlan) { return; }
        try {
            localStorage.setItem(window.MT.PLAN_KEY, now);
            storedPlan = now;
        } catch (e) { /* storage is off or full */ }
    }

    window.addEventListener('pagehide', storePlan);
    document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'hidden') { storePlan(); } });

    // ---------------------------------------------------------------- mobile sheet

    const panel = $('#panel');
    const handle = $('.panel__handle');
    handle.addEventListener('click', () => {
        const open = handle.getAttribute('aria-expanded') === 'true';
        handle.setAttribute('aria-expanded', String(!open));
        panel.classList.toggle('panel--collapsed', open);
        setTimeout(() => map.invalidateSize(), 400);
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && handle.getAttribute('aria-expanded') === 'true' && !window.matchMedia('(min-width: 900px)').matches && !e.target.closest('.place-field')) {
            handle.click();
        }
    });
    L.DomEvent.disableScrollPropagation(panel);
    L.DomEvent.disableClickPropagation(panel);
})();
