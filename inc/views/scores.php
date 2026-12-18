<?php
/** Tab: Mga Iskor. Isang grid kada term; ang mga binagong cell lang ang ipinapadala. */
$term = (int)($_GET['term'] ?? 1);
if (!isset($set['terms'][$term])) { $term = 1; }
$items = q("SELECT * FROM items WHERE class_id = ? AND term = ? ORDER BY FIELD(component, 'ww', 'pt', 'ex'), item_date, id", [$cid, $term])->fetchAll();
$learners = q("SELECT * FROM learners WHERE class_id = ? ORDER BY sex = 'F', last_name, first_name", [$cid])->fetchAll();
$scores = [];
if ($items) {
    $ids = array_column($items, 'id');
    foreach (q('SELECT item_id, learner_id, score FROM scores WHERE item_id IN (' . in_marks($ids) . ')', $ids) as $s) {
        $scores[$s['item_id']][$s['learner_id']] = $s['score'];
    }
}
// % ng iskor na naipasok kada term
$prog = class_progress([$cid])[$cid];
echo '<div class="card no-print" id="termprogress"><h2 style="font-size:1rem">Iskor na naipasok kada term</h2>';
foreach ($set['terms'] as $t => $label) {
    $tp = $prog['terms'][$t] ?? ['filled' => 0, 'cells' => 0, 'pct' => 0, 'items' => 0];
    echo '<div class="progress-row" data-term="' . (int)$t . '"><span style="min-width:5.5rem">' . h($label) . '</span>' . progress_bar($tp['pct'], '% ng iskor na naipasok sa ' . $label)
        . '<b>' . $tp['pct'] . '%</b><span class="muted small" data-count>' . ($tp['cells'] ? $tp['filled'] . ' sa ' . $tp['cells'] : 'wala pang gawain') . '</span></div>';
}
echo '<p class="muted small" style="margin:.4rem 0 0">% ng iskor na naipasok = may iskor na cell ÷ (bilang ng gawain × bilang ng mag-aaral).</p></div>';
$termTabs = [];
foreach ($set['terms'] as $t => $label) { $termTabs['class.php?id=' . $cid . '&view=scores&term=' . $t] = $label; }
tabs($termTabs, 'class.php?id=' . $cid . '&view=scores&term=' . $term);
if (!$items || !$learners) {
    echo '<div class="card empty">' . (!$learners ? 'Wala pang mag-aaral sa klaseng ito.' : 'Wala pang gawain sa ' . h($set['terms'][$term]) . '. Magdagdag muna sa tab na "Mga Gawain".') . '</div>';
    return;
}
?>
<?php if ($locked): ?>
  <div class="card" data-tone="warn"><?= icon('lock') ?> Naka-lock ang class record. Makikita ang mga iskor pero hindi mababago. I-unlock sa tab na "Ayos at Ulat".</div>
<?php else: ?>
<div class="card no-print">
  <div class="actions">
    <a class="btn btn-green" href="class.php?id=<?= $cid ?>&view=scores&term=<?= $term ?>&template=1"><?= icon('download') ?> I-download ang template (Excel)</a>
    <form method="post" enctype="multipart/form-data" class="inline actions">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= $cid ?>"><input type="hidden" name="action" value="import_scores"><input type="hidden" name="term" value="<?= $term ?>">
      <input type="file" name="file" accept=".xlsx,.csv" required style="max-width:230px">
      <button class="btn btn-light"><?= icon('upload') ?> I-upload ang Excel</button>
    </form>
  </div>
  <p class="muted small" style="margin:.5rem 0 0"><strong>Paste mula sa Excel:</strong> kopyahin ang mga iskor sa Excel, pindutin ang unang cell dito, tapos Ctrl+V. Pupunuin nito ang mga katabing cell.
    Sa pag-upload at pag-paste, hindi binubura ang dati nang iskor kapag blangko ang cell.</p>
</div>
<?php endif; ?>
<form method="post" id="scoreform" data-max-note="Lampas sa pinakamataas na iskor">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= $cid ?>"><input type="hidden" name="action" value="save_scores">
  <input type="hidden" name="term" value="<?= $term ?>"><input type="hidden" name="payload" id="payload">
  <?php if (!$locked): ?>
  <div class="savebar no-print"><span id="savestate" class="badge" role="status" aria-live="polite">Kusang sine-save ang bawat iskor</span>
    <button type="button" class="btn btn-light btn-sm" id="saveretry" hidden><?= icon('arrow') ?> Subukan muli</button>
    <span class="small" id="scoremsg" data-tone="ok-text"></span></div>
  <?php endif; ?>
  <div class="table-wrap grid-scroll"><table class="gridtable">
    <thead><tr><th class="sticky-col">Mag-aaral</th>
      <?php foreach ($items as $it): ?><th class="ctr"><?= h($it['title']) ?><div class="muted small"><?= h(strtoupper($it['component'] === 'ex' ? 'QA' : $it['component'])) ?> · /<?= h(rtrim(rtrim($it['max_score'], '0'), '.')) ?></div></th><?php endforeach; ?></tr></thead>
    <tbody>
    <?php foreach ($learners as $l): ?>
      <tr><td class="sticky-col"><?= h($l['last_name'] . ', ' . $l['first_name']) ?></td>
        <?php foreach ($items as $it): $v = $scores[$it['id']][$l['id']] ?? ''; ?>
          <td><input type="number" step="any" min="0" max="<?= h(rtrim(rtrim($it['max_score'], '0'), '.')) ?>" inputmode="decimal" data-k="<?= (int)$it['id'] ?>:<?= (int)$l['id'] ?>"
                     value="<?= h($v === '' ? '' : rtrim(rtrim($v, '0'), '.')) ?>" aria-label="<?= h($it['title'] . ' - ' . $l['last_name']) ?>"<?= $locked ? ' disabled' : '' ?>></td>
        <?php endforeach; ?></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <p style="margin-top:.8rem" class="actions"><?php if (!$locked): ?><button class="btn btn-gold"><?= icon('check') ?> I-save ang mga iskor</button><?php endif; ?><span class="muted small">Blangko = wala pang iskor (hindi zero). Pula ang kahon = lampas sa pinakamataas, hindi ise-save.</span></p>
</form>
<?php if (!$locked): ?>
<script>
(function () {
  var form = document.getElementById('scoreform'), state = document.getElementById('savestate'), retryBtn = document.getElementById('saveretry'), msg = document.getElementById('scoremsg');
  var dirty = {}, inflight = null, timer = null, fails = 0, RETRY = [2000, 5000, 10000];
  function F(n) { return form.elements.namedItem(n).value; }
  function cell(k) { return form.querySelector('input[data-k="' + k + '"]'); }
  function invalid(inp) { var v = inp.value.trim(); return v !== '' && (isNaN(v) || +v < 0 || +v > +inp.max); }
  function check(inp) {
    var bad = invalid(inp);
    inp.classList.toggle('bad', bad);
    inp.title = bad ? 'Lampas sa pinakamataas na iskor (' + inp.max + ')' : '';
    if (bad) { inp.classList.remove('saved'); }
    return !bad;
  }
  function show(text, tone) { state.textContent = text; state.className = 'badge' + (tone ? ' ' + tone : ''); }
  function pending() { return Object.keys(dirty).length; }
  function badCount() { return form.querySelectorAll('input.bad').length; }
  function summary() {
    var b = badCount();
    msg.textContent = b ? b + ' na iskor ang lampas sa pinakamataas (pula). Itama para ma-save.' : '';
    msg.setAttribute('data-tone', b ? '' : 'ok-text'); msg.style.color = b ? 'var(--danger)' : '';
  }
  function schedule(ms) { clearTimeout(timer); timer = setTimeout(flush, ms); }
  function flush() {
    if (inflight) { return; }
    var batch = {}, n = 0;
    Object.keys(dirty).forEach(function (k) { var inp = cell(k); if (inp && !invalid(inp)) { batch[k] = dirty[k]; n++; } });
    if (!n) { summary(); return; }
    Object.keys(batch).forEach(function (k) { delete dirty[k]; var c = cell(k); c.classList.remove('saved'); c.classList.add('saving'); });
    inflight = batch; show('Sine-save...', '');
    var body = new FormData();
    body.set('csrf', F('csrf')); body.set('id', F('id')); body.set('action', 'save_scores'); body.set('term', F('term')); body.set('payload', JSON.stringify(batch));
    fetch('class.php?id=' + encodeURIComponent(F('id')), { method: 'POST', body: body, headers: { 'X-Requested-With': 'fetch' }, credentials: 'same-origin' })
      .then(function (r) {
        return r.text().then(function (t) {
          var j = null; try { j = JSON.parse(t); } catch (e) {}
          if (!r.ok || !j) { var err = new Error(j && j.error ? j.error : (r.status === 419 || r.status === 403 || r.redirected ? 'Nag-expire ang session. I-reload ang page at mag-login muli; nasa screen pa ang mga iskor.' : 'Walang koneksyon o may error sa server.')); err.fatal = [403, 419, 423].indexOf(r.status) >= 0 || r.redirected; throw err; }
          return j;
        });
      })
      .then(function (j) {
        fails = 0; retryBtn.hidden = true;
        Object.keys(batch).forEach(function (k) {
          var c = cell(k); c.classList.remove('saving');
          if (j.bad.indexOf(k) >= 0) { c.classList.add('bad'); c.title = 'Hindi tinanggap ng server'; } else if (!(k in dirty)) { c.classList.add('saved'); }
        });
        var row = document.querySelector('#termprogress [data-term="' + F('term') + '"]');
        if (row) { row.querySelector('.progress i').style.width = j.pct + '%'; row.querySelector('b').textContent = j.pct + '%'; row.querySelector('[data-count]').textContent = j.cells ? j.filled + ' sa ' + j.cells : 'wala pang gawain'; }
        inflight = null;
        if (pending()) { schedule(200); } else { show('Na-save \u2713', 'green'); }
        summary();
      })
      .catch(function (err) {
        Object.keys(batch).forEach(function (k) { var c = cell(k); c.classList.remove('saving'); if (!(k in dirty)) { dirty[k] = batch[k]; } });
        inflight = null; fails++;
        if (!err.fatal && fails <= RETRY.length) { show('Hindi na-save. Susubok muli...', 'yellow'); schedule(RETRY[fails - 1]); }
        else { show('Hindi na-save: ' + err.message, 'red'); retryBtn.hidden = !!err.fatal; }
      });
  }
  form.addEventListener('input', function (e) {
    var inp = e.target; if (!inp.dataset || !inp.dataset.k) { return; }
    dirty[inp.dataset.k] = inp.value.trim(); inp.classList.remove('saved'); check(inp); summary();
    show(pending() + ' ang hindi pa nase-save', 'yellow');
  });
  // Sine-save kapag umalis sa cell (o pinindot ang Enter)
  form.addEventListener('change', function (e) { if (e.target.dataset && e.target.dataset.k) { fails = 0; schedule(300); } });
  form.addEventListener('keydown', function (e) {
    if (e.key !== 'Enter' || !e.target.dataset || !e.target.dataset.k) { return; }
    e.preventDefault();   // Enter = baba sa susunod na mag-aaral, hindi submit ng buong form
    var tr = e.target.closest('tr'), idx = Array.prototype.indexOf.call(tr.querySelectorAll('input[data-k]'), e.target), next = tr.nextElementSibling;
    fails = 0; schedule(100);
    if (next) { var n = next.querySelectorAll('input[data-k]')[idx]; if (n) { n.focus(); n.select(); } }
  });
  retryBtn.addEventListener('click', function () { fails = 0; retryBtn.hidden = true; flush(); });
  // Paste mula sa Excel: pinupuno ang grid simula sa cell na may cursor; nilalaktawan ang blangko at ang lampas sa grid
  form.addEventListener('paste', function (e) {
    var start = e.target.closest('input[data-k]'); if (!start) { return; }
    var text = (e.clipboardData || window.clipboardData).getData('text');
    if (text.indexOf('\t') < 0 && text.replace(/\r?\n$/, '').indexOf('\n') < 0) { return; }
    e.preventDefault();
    var trs = Array.prototype.slice.call(form.querySelectorAll('tr')).filter(function (r) { return r.querySelector('input[data-k]'); });
    var r0 = trs.indexOf(start.closest('tr')), c0 = Array.prototype.indexOf.call(start.closest('tr').querySelectorAll('input[data-k]'), start), n = 0;
    text.replace(/\r?\n$/, '').split(/\r?\n/).forEach(function (line, i) {
      var tr = trs[r0 + i]; if (!tr) { return; }
      var ins = tr.querySelectorAll('input[data-k]');
      line.split('\t').forEach(function (v, j) {
        var inp = ins[c0 + j]; v = v.trim();
        if (!inp || v === '' || isNaN(v)) { return; }
        inp.value = v; dirty[inp.dataset.k] = v; inp.classList.remove('saved'); check(inp); n++;
      });
    });
    show(n + ' na cell ang napuno mula sa paste', 'yellow'); summary(); fails = 0; schedule(300);
  });
  // Fallback: ang karaniwang Save button ay ipinapadala ang lahat ng hindi pa nase-save
  form.addEventListener('submit', function () {
    clearTimeout(timer);
    var all = {}; Object.keys(dirty).forEach(function (k) { all[k] = dirty[k]; });
    if (inflight) { Object.keys(inflight).forEach(function (k) { if (!(k in all)) { all[k] = inflight[k]; } }); }
    document.getElementById('payload').value = JSON.stringify(all); dirty = {}; inflight = null;
  });
  window.addEventListener('beforeunload', function (e) { if (pending() || inflight) { e.preventDefault(); e.returnValue = ''; } });
  Array.prototype.forEach.call(form.querySelectorAll('input[data-k]'), check); summary();
})();
</script>
<?php endif; ?>
