// Maliit na script: drawer sa kanan, "More" sa top bar, at kumpirmasyon bago magbura.
document.addEventListener('click', function (e) {
  var t = e.target.closest('.nav-toggle');
  if (t) { document.body.classList.add('drawer-open'); t.setAttribute('aria-expanded', 'true'); return; }
  if (e.target.closest('[data-drawer-close]')) {
    document.body.classList.remove('drawer-open');
    var nt = document.querySelector('.nav-toggle'); if (nt) { nt.setAttribute('aria-expanded', 'false'); }
    return;
  }
  var more = document.querySelector('.nav-more');
  if (more) {
    var btn = e.target.closest('.nav-more > button');
    var open = btn ? !more.classList.contains('open') : false;
    more.classList.toggle('open', open);
    more.querySelector('button').setAttribute('aria-expanded', open ? 'true' : 'false');
  }
  var m = e.target.closest('[data-modal]');
  if (m) { var d = document.getElementById(m.getAttribute('data-modal')); if (d && d.showModal) { e.preventDefault(); d.showModal(); } }
  var c = e.target.closest('[data-modal-close]');
  if (c) { var dl = c.closest('dialog'); if (dl) { dl.close(); } }
});
document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { document.body.classList.remove('drawer-open'); } });
// Kapag hindi kasya ang mga item ng top bar, inililipat ang mga sobra sa "More".
(function () {
  var nav = document.getElementById('mainnav');
  if (!nav) { return; }
  var more = nav.querySelector('.nav-more'), menu = more.querySelector('.more-menu');
  function fit() {
    while (menu.firstChild) { nav.insertBefore(menu.firstChild, more); }
    more.classList.remove('has');
    if (nav.offsetParent === null) { return; }
    var links = function () { return Array.prototype.filter.call(nav.children, function (c) { return c.tagName === 'A'; }); };
    var guard = 20;
    while (nav.scrollWidth > nav.clientWidth + 1 && links().length > 1 && guard--) {
      more.classList.add('has');
      var l = links(); menu.insertBefore(l[l.length - 1], menu.firstChild);
    }
    if (menu.querySelector('a.on')) { more.querySelector('button').style.background = '#1c398e'; } else { more.querySelector('button').style.background = ''; }
  }
  fit();
  window.addEventListener('resize', fit);
})();
document.addEventListener('submit', function (e) {
  var msg = e.target.getAttribute('data-confirm');
  if (msg && !window.confirm(msg)) { e.preventDefault(); }
});

// Sa telepono: gawing card kada hanay ang mga simpleng listahan (hindi ang mga grid ng iskor o mga School Form).
document.querySelectorAll('.table-wrap > table').forEach(function (t) {
  if (t.classList.contains('gridtable') || t.classList.contains('sf') || t.querySelector('input:not([type=hidden]), select, textarea')) { return; }
  var first = t.rows[0];
  if (!first || first.querySelector('td') || t.querySelector('[rowspan], [colspan]:not(.empty)')) { return; }
  var labels = Array.prototype.map.call(first.cells, function (c) { return c.textContent.trim(); });
  first.classList.add('hdr');
  // pamagat ng card: ang column ng pangalan kung mayroon; kung wala, ang unang column na hindi numero
  var ttl = labels[0] === '#' ? 1 : 0;
  labels.forEach(function (l, n) { if (/^(Pangalan|Mag-aaral|Learner)/i.test(l)) { ttl = n; } });
  for (var i = 1; i < t.rows.length; i++) {
    Array.prototype.forEach.call(t.rows[i].cells, function (c, n) {
      if (c.colSpan > 1) { return; }
      if (n === ttl) { c.classList.add('ttl'); }
      else if (labels[n] && labels[n] !== '#') { c.setAttribute('data-label', labels[n]); }
    });
  }
  t.classList.add('stack');
  if (labels[0] === '#') { t.classList.add('numfirst'); }
});

// Tema: maliwanag / madilim. Naka-save sa localStorage; kapag walang pinili, sumusunod sa setting ng device.
document.addEventListener('click', function (e) {
  if (!e.target.closest('.theme-toggle')) { return; }
  var root = document.documentElement, cur = root.getAttribute('data-theme');
  var dark = cur ? cur === 'dark' : (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
  var next = dark ? 'light' : 'dark';
  root.setAttribute('data-theme', next);
  try { localStorage.setItem('egrade-theme', next); } catch (err) {}
});

// "Ano ang bago": isang beses lang kada bersyon sa device na ito
(function () {
  var box = document.getElementById('whatsnew'); if (!box) { return; }
  var v = box.getAttribute('data-version'), seen = null;
  try { seen = localStorage.getItem('egrade-seen'); } catch (e) {}
  if (seen === v) { return; }
  box.hidden = false;
  try { localStorage.setItem('egrade-seen', v); } catch (e) {}
  box.addEventListener('click', function (e) { if (e.target.closest('[data-whatsnew-close], a')) { box.hidden = true; } });
})();
// PWA: mga static na file lang ang ini-cache ng service worker (tingnan ang sw.js); hindi kasama ang mga page.
if ('serviceWorker' in navigator && (location.protocol === 'https:' || location.hostname === 'localhost' || location.hostname === '127.0.0.1')) {
  window.addEventListener('load', function () { navigator.serviceWorker.register('sw.js').catch(function () {}); });
}
