// Help page: coverage map. Cells of 0.25° that hold any OSM data, drawn as one shape.
(function () {
    'use strict';
    const el = document.getElementById('coverage-map');
    if (!el || !window.L) { return; }
    const map = L.map(el, { scrollWheelZoom: false, attributionControl: true }).setView([49.8, 15.5], 6);
    window.MT.addBaseLayer(map, el.dataset.mapyKey);
    const cells = JSON.parse(el.dataset.cells || '[]');
    if (!cells.length) { return; }
    // One ring per cell inside its own polygon (a multipolygon), so cells are not read as holes.
    const rects = cells.map(([y, x]) => [[[y / 4, x / 4], [y / 4 + 0.25, x / 4], [y / 4 + 0.25, x / 4 + 0.25], [y / 4, x / 4 + 0.25]]]);
    const area = L.polygon(rects, { stroke: false, fillColor: '#FFC800', fillOpacity: 0.35 }).addTo(map);
    map.fitBounds(area.getBounds(), { padding: [10, 10] });
})();
