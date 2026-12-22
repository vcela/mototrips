// Map on the page of one trip.
(function () {
    'use strict';

    const el = document.getElementById('trip-map');
    if (!el || !window.L) { return; }
    const { esc, icon, decodePolyline, addBaseLayer, POI_ICON } = window.MT;
    const map = L.map(el, { scrollWheelZoom: false });
    addBaseLayer(map, el.dataset.mapyKey);
    map.attributionControl.addAttribution('Silnice a místa &copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OSM</a>, trasa <a href="https://openrouteservice.org/" target="_blank" rel="noopener">openrouteservice</a>');

    const line = decodePolyline(el.dataset.geometry);
    L.polyline(line, { color: '#FFC800', weight: 10, opacity: 0.95, interactive: false }).addTo(map);
    L.polyline(line, { color: '#191919', weight: 4, interactive: false }).addTo(map);
    map.fitBounds(L.latLngBounds(line), { padding: [30, 30] });

    const pin = (at, text, cls, title) => L.marker(at, {
        icon: L.divIcon({ className: '', html: `<span class="map-marker${cls}"><span>${text}</span></span>`, iconSize: [34, 34], iconAnchor: [17, 34] }),
        title, alt: title,
    }).addTo(map);
    const loop = el.dataset.mode === 'loop';
    pin(line[0], loop ? '●' : 'A', '', 'Start');
    if (!loop) { pin(line[line.length - 1], 'B', ' map-marker--end', 'Cíl'); }

    JSON.parse(el.dataset.pois || '[]').forEach((p) => {
        L.marker([p.lat, p.lng], {
            icon: L.divIcon({ className: '', html: `<span class="poi-marker poi-marker--highlight">${icon(POI_ICON[p.type] || 'pin')}</span>`, iconSize: [26, 26], iconAnchor: [13, 13] }),
            title: p.name, alt: p.name,
        }).bindPopup(`<b>${esc(p.name)}</b>`).addTo(map);
    });
})();
