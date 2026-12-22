/* Visit statistics for the page Statistiky. No cookies; the server tells
   visitors apart only within one day. A page view is reported only once the page has
   really been seen: visible for 2 seconds, or the visitor touched, clicked, scrolled
   with the wheel or pressed a key. Prefetched, prerendered and background pages and
   automated browsers (navigator.webdriver) never report. */
(function () {
  'use strict';

  var script = document.currentScript;
  if (!script || !navigator.sendBeacon || navigator.webdriver) return;

  var bytes = new Uint8Array(16);
  crypto.getRandomValues(bytes);
  var id = Array.prototype.map.call(bytes, function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
  var token = script.getAttribute('data-t') || '';
  var status = script.getAttribute('data-s') === '404' ? 404 : 200;
  var ENDPOINT = script.getAttribute('data-u') || '/api/navsteva';
  var VISIBLE_MS = 2000;

  var sent = false;
  var visibleSince = null;
  var total = 0;
  var lastSent = 0;
  var timer;

  function send(data) {
    data.id = id;
    navigator.sendBeacon(ENDPOINT, new Blob([JSON.stringify(data)], { type: 'text/plain' }));
  }

  function param(name) {
    try { return new URLSearchParams(location.search).get(name) || ''; } catch (e) { return ''; }
  }

  function pageview() {
    if (sent) return;
    sent = true;
    clearTimeout(timer);
    send({
      t: 'pv',
      k: token,
      p: location.pathname,
      s: status,
      r: document.referrer || '',
      l: navigator.language || '',
      us: param('utm_source'),
      um: param('utm_medium'),
      uc: param('utm_campaign')
    });
  }

  function shown() {
    if (visibleSince !== null) return;
    visibleSince = Date.now();
    if (!sent) timer = setTimeout(pageview, Math.max(0, VISIBLE_MS - total));
  }

  function hidden() {
    clearTimeout(timer);
    if (visibleSince !== null) {
      total += Date.now() - visibleSince;
      visibleSince = null;
    }
    // Time on the page: only while the tab was visible, sent when it is left.
    if (sent && total - lastSent >= 1000) {
      lastSent = total;
      send({ t: 'time', ms: total });
    }
  }

  function change() {
    if (document.visibilityState === 'visible') shown(); else hidden();
  }

  function start() {
    document.addEventListener('visibilitychange', change);
    window.addEventListener('pagehide', hidden);
    // Back/forward cache: the same page again, its time goes on, no new page view.
    window.addEventListener('pageshow', change);
    change();

    ['pointerdown', 'keydown', 'touchstart', 'wheel'].forEach(function (type) {
      document.addEventListener(type, function (e) {
        if (e.isTrusted && document.visibilityState === 'visible') pageview();
      }, { capture: true, passive: true });
    });

    function event(kind, detail) {
      pageview();
      send({ t: 'ev', k: kind, d: detail || '' });
    }

    // Called through MT.stat() when something succeeded (trip generated, saved, shared…).
    window.navstevy = event;

    document.addEventListener('click', function (e) {
      var a = e.target.closest ? e.target.closest('a[href]') : null;
      if (!a || !e.isTrusted) return;
      if (a.hasAttribute('data-stat')) event(a.getAttribute('data-stat'), a.getAttribute('data-stat-detail'));
      else if (a.hasAttribute('data-net')) return; // counted in ui.js
      else if (a.protocol === 'mailto:') event('mail');
      else if (/^https?:$/.test(a.protocol) && a.hostname !== location.hostname) event('odkaz', a.hostname);
    }, true);
  }

  // A prerendered page (speculation rules) waits until someone really opens it.
  if (document.prerendering) {
    document.addEventListener('prerenderingchange', start, { once: true });
  } else {
    start();
  }
})();
