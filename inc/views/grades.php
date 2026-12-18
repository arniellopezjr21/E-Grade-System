<?php
/** Tab: Mga Marka. Kinukuwenta ng compute_learner() mula sa mga gawain at iskor; puwedeng palitan nang manual ang marka ng isang term. */
$rec = class_record($class, $set);
$learners = $rec['learners'];
$finals = [];
foreach ($learners as $l) { $finals[(int)$l['id']] = $rec['grades'][(int)$l['id']]['final']; }
$rank = rank_grades($finals, grading_rules()['rank_tie']);
$canOverride = $isK12 && !$locked;
?>
<p class="muted small">Bigat: <?= h(weights_label($set)) ?> ·
  Pasado: <?= (int)$set['passing'] ?> · <?= $set['transmute'] ? 'May transmutation' : 'Walang transmutation' ?>.
  Lumalabas lang ang Final Grade kapag kumpleto ang lahat ng term.
  <?= $canOverride ? 'Pindutin ang marka ng isang term para palitan nang manual; may markang <span class="tag tag-warn">manual</span> ang pinalitan.' : '' ?></p>
<p class="actions no-print">
  <a class="btn btn-light" href="class_report.php?id=<?= $cid ?>&type=summary"><?= icon('chart') ?> Summary of Grades na may Ranking</a>
  <?php foreach ($set['terms'] as $t => $label): ?><a class="btn btn-light" href="class_report.php?id=<?= $cid ?>&type=sheet&term=<?= (int)$t ?>"><?= icon('print') ?> Grading Sheet · <?= h($label) ?></a><?php endforeach; ?>
</p>
<div class="table-wrap"><table>
  <tr><th>#</th><th>Mag-aaral</th><?php foreach ($set['terms'] as $label): ?><th class="ctr"><?= h($label) ?></th><?php endforeach; ?><th class="ctr">Final Grade</th><th class="ctr">Rank</th><th>Remarks</th></tr>
  <?php foreach ($learners as $i => $l):
      $lid = (int)$l['id'];
      $g = $rec['grades'][$lid]; ?>
    <tr><td><?= $i + 1 ?></td><td><?= h(person_name($l)) ?></td>
      <?php foreach ($g['terms'] as $t => $tg):
          $man = in_array((int)$t, $g['overridden'], true);
          $auto = $g['auto'][$t] ?? null;
          $txt = $tg === null ? '—' : (int)$tg;
          $gc = $tg === null ? '' : ((int)$tg < 75 ? ' grade-low' : ((int)$tg >= 90 ? ' grade-high' : '')); ?>
        <td class="ctr"<?= $man ? ' data-tone="warn"' : '' ?>>
          <?php if ($canOverride): ?>
            <button type="button" class="linkbtn<?= $gc ?>" data-ov="<?= $lid ?>" data-term="<?= (int)$t ?>" data-name="<?= h(person_name($l)) ?>" data-tl="<?= h($set['terms'][$t]) ?>"
                    data-auto="<?= $auto === null ? '' : (int)$auto ?>" data-man="<?= $man ? (int)$tg : '' ?>" title="Palitan nang manual"><?= $txt ?></button>
          <?php else: ?><span class="<?= trim($gc) ?>"><?= $tg === null ? '' : (int)$tg ?></span><?php endif; ?>
          <?php if ($man): ?><span class="tag tag-warn" title="Kinuwenta: <?= $auto === null ? 'wala pa' : (int)$auto ?>">manual</span><?php endif; ?>
        </td>
      <?php endforeach; ?>
      <td class="ctr"><strong class="<?= $g['final'] === null ? '' : ((int)$g['final'] < 75 ? 'grade-low' : ((int)$g['final'] >= 90 ? 'grade-high' : '')) ?>"><?= $g['final'] === null ? '' : (int)$g['final'] ?></strong></td>
      <td class="ctr"><?= $rank[$lid] ?? '' ?></td>
      <td><?php if ($g['final'] !== null): ?><span class="tag <?= $g['remarks'] === 'Passed' ? 'tag-ok' : 'tag-err' ?>"><?= h($g['remarks']) ?></span>
        <?= $isK12 ? '<span class="muted small">' . h(sf_descriptor($g['final'])) . '</span>' : '' ?><?php endif; ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$learners): ?><tr><td colspan="<?= 5 + count($set['terms']) ?>" class="empty">Wala pang mag-aaral.</td></tr><?php endif; ?>
</table></div>
<?php if ($canOverride): ?>
<dialog class="modal" id="ovmodal">
  <div class="modal-head"><h2>Manual na marka</h2><button type="button" data-modal-close aria-label="Isara"><?= icon('x') ?></button></div>
  <form method="post">
    <div class="modal-body">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= $cid ?>"><input type="hidden" name="action" value="save_override" id="ov-action">
      <input type="hidden" name="learner_id" id="ov-lid"><input type="hidden" name="term" id="ov-term">
      <p style="margin-top:0"><strong id="ov-name"></strong> · <span id="ov-tl"></span></p>
      <p class="muted small">Kinuwentang marka: <strong id="ov-auto"></strong>. Kapag naglagay ka ng manual na marka, iyon ang lalabas sa mga ulat at School Forms hanggang ibalik mo sa auto.</p>
      <label>Manual na marka (60–100)<input type="number" name="grade" id="ov-grade" min="60" max="100" step="1" inputmode="numeric"></label>
    </div>
    <div class="modal-foot">
      <button type="submit" class="btn btn-light" id="ov-relink" onclick="document.getElementById('ov-action').value='clear_override'"><?= icon('arrow') ?> Ibalik sa auto-calculation</button>
      <button type="submit" class="btn" onclick="document.getElementById('ov-action').value='save_override'"><?= icon('check') ?> I-save</button>
    </div>
  </form>
</dialog>
<script>
document.addEventListener('click', function (e) {
  var b = e.target.closest('[data-ov]'); if (!b) { return; }
  var $ = function (id) { return document.getElementById(id); }, d = b.dataset;
  $('ov-lid').value = d.ov; $('ov-term').value = d.term; $('ov-name').textContent = d.name; $('ov-tl').textContent = d.tl;
  $('ov-auto').textContent = d.auto === '' ? 'wala pa (kulang ang iskor)' : d.auto;
  $('ov-grade').value = d.man || d.auto; $('ov-relink').style.display = d.man ? '' : 'none';
  $('ovmodal').showModal(); $('ov-grade').focus();
});
</script>
<?php endif; ?>
