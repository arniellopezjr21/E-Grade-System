// Maliit na script: mobile menu at kumpirmasyon bago magbura.
document.addEventListener('click', function (e) {
  var t = e.target.closest('.nav-toggle');
  if (t) {
    var nav = document.getElementById('mainnav');
    var open = nav.classList.toggle('open');
    t.setAttribute('aria-expanded', open ? 'true' : 'false');
  }
});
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
