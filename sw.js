/*
 * Service worker ng E-Grade System.
 * MGA STATIC NA FILE LANG ang ini-cache (CSS, JS, icon, manifest). HINDI kailanman ini-cache ang mga page (.php) o anumang
 * sagot na may datos ng mag-aaral: ang mga iyon ay laging kinukuha nang direkta sa server at hindi dumadaan dito.
 */
var CACHE = 'egrade-static-v1';
var STATIC = /\/(assets\/[^?]+\.(css|js|png|svg|ico|woff2?)|manifest\.json)$/;

self.addEventListener('install', function () { self.skipWaiting(); });
self.addEventListener('activate', function (e) {
  e.waitUntil(caches.keys().then(function (keys) {
    return Promise.all(keys.filter(function (k) { return k !== CACHE; }).map(function (k) { return caches.delete(k); }));
  }).then(function () { return self.clients.claim(); }));
});
self.addEventListener('fetch', function (e) {
  var req = e.request, url = new URL(req.url);
  // Lahat ng hindi static (mga page, POST, ibang site) ay hindi ginagalaw: diretso sa network, walang cache.
  if (req.method !== 'GET' || url.origin !== self.location.origin || !STATIC.test(url.pathname)) { return; }
  e.respondWith(caches.open(CACHE).then(function (cache) {
    return cache.match(req).then(function (hit) {
      var fresh = fetch(req).then(function (res) { if (res && res.ok) { cache.put(req, res.clone()); } return res; }).catch(function () { return hit; });
      return hit || fresh;   // may kopya: ibigay agad at i-update sa likod; wala: kunin sa network
    });
  }));
});
