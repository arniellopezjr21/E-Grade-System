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
$termTabs = [];
foreach ($set['terms'] as $t => $label) { $termTabs['class.php?id=' . $cid . '&view=scores&term=' . $t] = $label; }
tabs($termTabs, 'class.php?id=' . $cid . '&view=scores&term=' . $term);
if (!$items || !$learners) {
    echo '<div class="card empty">' . (!$learners ? 'Wala pang mag-aaral sa klaseng ito.' : 'Wala pang gawain sa ' . h($set['terms'][$term]) . '. Magdagdag muna sa tab na "Mga Gawain".') . '</div>';
    return;
}
?>
<?php if ($locked): ?>
  <div class="card" style="background:#fffbeb;border-color:#ffd230"><?= icon('lock') ?> Naka-lock ang class record. Makikita ang mga iskor pero hindi mababago. I-unlock sa tab na "Ayos at Ulat".</div>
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
<form method="post" id="scoreform">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= $cid ?>"><input type="hidden" name="action" value="save_scores">
  <input type="hidden" name="term" value="<?= $term ?>"><input type="hidden" name="payload" id="payload">
  <div class="table-wrap"><table class="gridtable">
    <tr><th class="sticky-col">Mag-aaral</th>
      <?php foreach ($items as $it): ?><th class="ctr"><?= h($it['title']) ?><div class="muted small"><?= h(strtoupper($it['component'])) ?> · /<?= h(rtrim(rtrim($it['max_score'], '0'), '.')) ?></div></th><?php endforeach; ?></tr>
    <?php foreach ($learners as $l): ?>
      <tr><td class="sticky-col"><?= h($l['last_name'] . ', ' . $l['first_name']) ?></td>
        <?php foreach ($items as $it): $v = $scores[$it['id']][$l['id']] ?? ''; ?>
          <td><input type="number" step="any" min="0" max="<?= h($it['max_score']) ?>" inputmode="decimal" data-k="<?= (int)$it['id'] ?>:<?= (int)$l['id'] ?>"
                     value="<?= h($v === '' ? '' : rtrim(rtrim($v, '0'), '.')) ?>" aria-label="<?= h($it['title'] . ' - ' . $l['last_name']) ?>"<?= $locked ? ' disabled' : '' ?>></td>
        <?php endforeach; ?></tr>
    <?php endforeach; ?>
  </table></div>
  <p style="margin-top:.8rem" class="actions"><?php if (!$locked): ?><button class="btn btn-gold">I-save ang mga iskor</button><?php endif; ?><span class="muted small">Blangko = wala pang iskor (hindi zero).</span> <span class="small" id="pastenote" style="color:#006045"></span></p>
</form>
<script>
(function () {
  var form = document.getElementById('scoreform'), changed = {};
  form.addEventListener('input', function (e) { if (e.target.dataset.k) { changed[e.target.dataset.k] = e.target.value; } });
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
        inp.value = v; changed[inp.dataset.k] = v; n++;
        inp.style.background = (+v > +inp.max || +v < 0) ? '#fee2e2' : '#ecfdf5';
      });
    });
    var note = document.getElementById('pastenote'); if (note) { note.textContent = n + ' na cell ang napuno. Pindutin ang "I-save ang mga iskor". Pula = lampas sa pinakamataas.'; }
  });
  form.addEventListener('submit', function () { document.getElementById('payload').value = JSON.stringify(changed); changed = {}; });
  window.addEventListener('beforeunload', function (e) { if (Object.keys(changed).length) { e.preventDefault(); e.returnValue = ''; } });
})();
</script>
