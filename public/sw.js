/*
 * MediFlow service worker — lets the "New record" form open without a connection.
 *
 * What it keeps: the app's own styles, scripts and images, and the /records/new page (the last copy the
 * signed-in user opened while online). Nothing else: patient lists, charts and record pages are never
 * cached, and POST requests always go to the network. Offline drafts themselves live in IndexedDB,
 * encrypted, handled by assets/js/records-offline.js.
 */
'use strict';
var VERSION = 'v1';
var ASSETS = 'mf-assets-' + VERSION;
var PAGES = 'mf-pages-' + VERSION;
var SCOPE = new URL(self.registration.scope).pathname; // e.g. /MediFlow/
var FORM = SCOPE + 'records/new';

self.addEventListener('install', function () { self.skipWaiting(); });

self.addEventListener('activate', function (event) {
  event.waitUntil(caches.keys().then(function (names) {
    return Promise.all(names.filter(function (n) { return /^mf-(assets|pages)-/.test(n) && n !== ASSETS && n !== PAGES; }).map(function (n) { return caches.delete(n); }));
  }).then(function () { return self.clients.claim(); }));
});

self.addEventListener('message', function (event) {
  if (event.data && event.data.type === 'clear-pages') event.waitUntil(caches.delete(PAGES));
});

function offlinePage() {
  var html = '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">' +
    '<title>Offline — MediFlow</title><style>body{font:16px/1.5 system-ui,sans-serif;margin:0;display:grid;place-items:center;min-height:100vh;background:#f4f6fb;color:#0d1a3a}' +
    'main{max-width:30rem;padding:1.5rem;margin:1rem;background:#fff;border-radius:12px;box-shadow:0 4px 20px rgba(13,26,58,.08)}a{color:#2453d6;font-weight:600}</style></head>' +
    '<body><main><h1>You are offline</h1><p>This page needs a connection. Records you are writing are not lost: open the ' +
    '<a href="' + FORM + '">New record</a> form to keep working — it saves on this device and uploads when you are back online.</p></main></body></html>';
  return new Response(html, { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' } });
}

self.addEventListener('fetch', function (event) {
  var req = event.request;
  if (req.method !== 'GET') return;
  var url = new URL(req.url);
  if (url.origin !== self.location.origin || url.pathname.indexOf(SCOPE) !== 0) return;
  var path = url.pathname;

  // Static assets (versioned with ?v=): cache first, refresh from the network.
  if (path.indexOf(SCOPE + 'assets/') === 0) {
    event.respondWith(caches.open(ASSETS).then(function (cache) {
      return cache.match(req).then(function (hit) {
        if (hit) return hit;
        return fetch(req).then(function (res) {
          if (res.ok) cache.put(req, res.clone());
          return res;
        }).catch(function () { return cache.match(req, { ignoreSearch: true }); });
      });
    }));
    return;
  }

  if (req.mode !== 'navigate') return;

  // The record form: network first; keep the latest copy for offline use (never a redirect to sign-in).
  if (path === FORM) {
    event.respondWith(fetch(req).then(function (res) {
      // only the blank form is kept: a copy pre-filled for a patient (?patient=) would leave their number on the device
      var blank = !url.search || /^\?local=[\w-]+$/.test(url.search);
      if (res.ok && !res.redirected && blank) {
        var copy = res.clone();
        caches.open(PAGES).then(function (c) { return c.put(FORM, copy); });
      }
      return res;
    }).catch(function () {
      return caches.open(PAGES).then(function (c) { return c.match(FORM); }).then(function (hit) { return hit || offlinePage(); });
    }));
    return;
  }

  // Any other page: always the network; a friendly notice when there is none.
  event.respondWith(fetch(req).catch(offlinePage));
});
