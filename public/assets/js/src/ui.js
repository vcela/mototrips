// Shared by every page: helpers for the maps, menu, sharing, star ratings and the footer credit.
(function () {
    'use strict';

    const body = document.body;
    const $ = (sel, ctx) => (ctx || document).querySelector(sel);
    const $$ = (sel, ctx) => Array.from((ctx || document).querySelectorAll(sel));
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const icon = (name, cls) => `<svg class="${cls || 'icon'}" aria-hidden="true" focusable="false"><use href="${body.dataset.icons}#${name}"></use></svg>`;
    const fmtKm = (km) => (km >= 100 ? Math.round(km) : km.toFixed(1).replace('.', ',')) + ' km';
    const fmtTime = (min) => (min >= 60 ? Math.floor(min / 60) + ' h ' + String(Math.round(min % 60)).padStart(2, '0') + ' min' : Math.round(min) + ' min');
    const stat = (kind, detail) => { if (window.navstevy) { window.navstevy(kind, detail); } };
    const POI_ICON = { tower: 'mountain', viewpoint: 'mountain', pass: 'mountain', peak: 'mountain', castle: 'pin', ruins: 'pin', waterfall: 'pin', dam: 'pin', biker: 'nav' };

    function decodePolyline(str) {
        const pts = [];
        let index = 0, lat = 0, lng = 0;
        while (index < str.length) {
            for (let k = 0; k < 2; k++) {
                let result = 0, shift = 0, b;
                do {
                    b = str.charCodeAt(index++) - 63;
                    result |= (b & 0x1f) << shift;
                    shift += 5;
                } while (b >= 0x20 && index < str.length);
                const delta = (result & 1) ? ~(result >> 1) : (result >> 1);
                if (k === 0) { lat += delta; } else { lng += delta; }
            }
            pts.push([lat / 1e5, lng / 1e5]);
        }
        return pts;
    }

    // GET without data, POST with JSON when data is given.
    async function api(path, data) {
        // The token goes with GET too: place search and photos spend API credits, so the server asks for it.
        const opts = { credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-Token': body.dataset.csrf || '' } };
        if (data) {
            opts.method = 'POST';
            opts.headers['Content-Type'] = 'application/json';
            opts.body = JSON.stringify(data);
        }
        const res = await fetch(body.dataset.api + path, opts);
        let out = {};
        try { out = await res.json(); } catch (e) { /* non-JSON error page */ }
        if (!res.ok) { throw new Error(out.error || 'Server neodpověděl, zkus to znovu.'); }
        return out;
    }

    function addBaseLayer(map, mapyKey) {
        if (mapyKey) {
            L.tileLayer('https://api.mapy.com/v1/maptiles/outdoor/256/{z}/{x}/{y}?apikey=' + encodeURIComponent(mapyKey), {
                minZoom: 0,
                maxZoom: 19,
                attribution: '<a href="https://api.mapy.com/copyright" target="_blank" rel="noopener">&copy; Seznam.cz a.s. a další</a>',
            }).addTo(map);
            const Logo = L.Control.extend({
                options: { position: 'bottomleft' },
                onAdd() {
                    const a = L.DomUtil.create('a', 'map-logo');
                    a.href = 'https://mapy.com/';
                    a.target = '_blank';
                    a.rel = 'noopener';
                    a.innerHTML = '<img src="https://api.mapy.com/img/api/logo.svg" alt="Mapy.com" width="90" height="23">';
                    L.DomEvent.disableClickPropagation(a);
                    return a;
                },
            });
            new Logo().addTo(map);
        } else {
            L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>',
            }).addTo(map);
        }
        map.attributionControl.setPrefix('');
    }

    // ---------------------------------------------------------------- sharing

    function initShare(box, url, text) {
        if (url) {
            const u = encodeURIComponent(url);
            box.dataset.url = url;
            box.dataset.text = text;
            $('[data-net="facebook"]', box).href = 'https://www.facebook.com/sharer/sharer.php?u=' + u;
            $('[data-net="whatsapp"]', box).href = 'https://wa.me/?text=' + encodeURIComponent(text + ' ' + url);
            $('[data-net="x"]', box).href = 'https://x.com/intent/post?text=' + encodeURIComponent(text) + '&url=' + u;
        }
        const native = $('[data-net="telefon"]', box);
        native.hidden = !navigator.share;
        native.addEventListener('click', () => navigator.share({ title: 'Moto Trips', text: box.dataset.text, url: box.dataset.url }).catch(() => {}));
        const copy = $('[data-net="kopie"]', box);
        copy.addEventListener('click', async () => {
            const label = $('span', copy);
            try {
                await navigator.clipboard.writeText(box.dataset.url);
                label.textContent = 'Zkopírováno';
            } catch (e) {
                window.prompt('Zkopíruj odkaz:', box.dataset.url);
            }
            setTimeout(() => { label.textContent = 'Kopírovat odkaz'; }, 2500);
        });
        $$('[data-net]', box).forEach((b) => b.addEventListener('click', () => stat('sdileni', b.dataset.net)));
    }

    // ---------------------------------------------------------------- star ratings

    // Without a summary it is loaded first (place bubbles on the map).
    async function stars(el, osm, name, summary) {
        const user = body.dataset.user;
        const draw = (s, message) => {
            const avg = s.count ? `${String(s.avg).replace('.', ',')} (${s.count}×)` : '';
            const mine = s.mine || 0;
            el.innerHTML = (user === 'verified'
                ? `<span class="stars__set" role="group" aria-label="Moje hodnocení: ${esc(name)}">${[1, 2, 3, 4, 5].map((n) => `<button class="stars__btn${n <= mine ? ' stars__btn--on' : ''}" type="button" data-n="${n}" aria-pressed="${n === mine}" aria-label="${n} z 5 hvězd">${icon('star')}</button>`).join('')}</span>`
                : (s.count ? `<span class="stars__set">${icon('star', 'icon stars__static')}</span>` : ''))
                + `<span class="stars__info" aria-live="polite">${esc(message || (avg ? 'průměr ' + avg : (user === 'verified' ? 'zatím bez hodnocení' : '')))}</span>`;
            $$('.stars__btn', el).forEach((b) => b.addEventListener('click', async () => {
                const n = Number(b.dataset.n);
                try {
                    const next = await api('/rating', { osm, rating: n === mine ? 0 : n });
                    if (n !== mine) { stat('hvezdy'); }
                    draw(next);
                    $(`[data-n="${n}"]`, el).focus();
                } catch (err) { draw(s, err.message); }
            }));
        };
        try {
            draw(summary || await api('/rating?osm=' + encodeURIComponent(osm)));
        } catch (e) { el.remove(); }
    }

    window.MT = { $, $$, esc, icon, fmtKm, fmtTime, decodePolyline, api, stat, addBaseLayer, initShare, stars, POI_ICON, PLAN_KEY: 'mototrips-plan-1' };

    $$('[data-share]').forEach((box) => initShare(box));
    $$('[data-stars]').forEach((el) => stars(el, el.dataset.stars, el.dataset.name, JSON.parse(el.dataset.summary || 'null')));
    $$('[data-flash-close]').forEach((b) => b.addEventListener('click', () => b.parentElement.remove()));

    // The planner keeps the last plan in this browser. Logging out must not leave it (and the start) to the next person.
    $$('[data-forget-plan]').forEach((f) => f.addEventListener('submit', () => {
        window.MT.forgetPlan = true;
        try { localStorage.removeItem(window.MT.PLAN_KEY); } catch (e) { /* storage is off */ }
    }));

    // ---------------------------------------------------------------- mobile menu

    const bar = $('[data-topbar]');
    const toggle = $('[data-menu-toggle]');
    if (toggle) {
        const setMenu = (open) => {
            toggle.setAttribute('aria-expanded', String(open));
            bar.classList.toggle('topbar--open', open);
            document.documentElement.classList.toggle('is-menu-open', open);
        };
        const isOpen = () => toggle.getAttribute('aria-expanded') === 'true';
        toggle.addEventListener('click', () => setMenu(!isOpen()));
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && isOpen()) { setMenu(false); toggle.focus(); }
        });
        document.addEventListener('click', (e) => { if (isOpen() && !bar.contains(e.target)) { setMenu(false); } });
        bar.addEventListener('focusout', (e) => { if (isOpen() && e.relatedTarget && !bar.contains(e.relatedTarget)) { setMenu(false); } });
        window.matchMedia('(min-width: 1000px)').addEventListener('change', () => setMenu(false));
    }
})();

// Czech Th!s credit in the footer.
(function(){
  var L={
    cs:['Kód psal Andy, chyby hledal Tuk.','Ahoj, já jsem Tuk. Tenhle web jsem kontroloval zobákem.','Všechny pixely jsou na svém místě. Přepočítal jsem je.','Andy je jen jeden formulář daleko. Já jsem tady.','Z papíru jsem já, z kódu je tenhle web.','Andy hledá zatáčky. Já to beru vzdušnou čarou.'],
    en:['Andy wrote the code, Tuk hunted the bugs.','Hi, I am Tuk. I checked this site with my beak.','Every pixel is in place. I counted.','Andy is just one form away. I am right here.','Made of paper: me. Made of code: this site.']
  };
  document.querySelectorAll('[data-ct-credit]').forEach(function(a){
    var lang=(a.closest('[lang]')||document.documentElement).lang.slice(0,2)==='cs'?'cs':'en';
    var lines=L[lang],b=a.querySelector('.ct-bub'),i=Math.floor(Math.random()*lines.length);
    if(lang==='en'){a.href='https://czech-this.com/en/';a.querySelector('[data-ct-text]').textContent='Made by';}
    function next(){b.textContent=lines[i++%lines.length];}
    next();
    a.addEventListener('mouseleave',function(){setTimeout(next,260);});
    a.addEventListener('blur',next);
  });
})();
