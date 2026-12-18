<?php
/** Aking Advisory: buwanang attendance. Pindutin ang cell para palitan: present -> absent -> tardy. */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/sf.php';
require __DIR__ . '/inc/sf_attendance.php';
$section = require_section((int)($_GET['section'] ?? $_POST['section'] ?? 0));
$sid = (int)$section['id'];
$syInfo = sy_info((int)$section['school_id'], $section['school_year']);
$months = sy_months($syInfo);
$ym = (string)($_GET['month'] ?? $_POST['month'] ?? '');
if (!isset($months[$ym])) {
    $ym = isset($months[date('Y-m')]) ? date('Y-m') : (string)array_key_first($months);
}
$first = $ym . '-01';
$last = date('Y-m-t', strtotime($first));
$inMonth = fn(?string $d) => $d !== null && $d >= $first && $d <= $last && $d >= $syInfo['start'] && $d <= $syInfo['end'];
$self = 'advisory_attendance.php?section=' . $sid . '&month=' . $ym;

if (is_post()) {
    require_post_csrf();
    $action = post_str('action');
    $ajax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';
    $fail = function (string $msg) use ($ajax, $self): void {
        if ($ajax) { http_response_code(422); header('Content-Type: application/json'); echo json_encode(['error' => $msg]); exit; }
        flash($msg, 'err');
        redirect($self);
    };
    $day = valid_date(post_str('day'));
    if ($action === 'weekdays') {
        foreach (month_weekdays($ym) as $d) {
            if ($inMonth($d)) { q('INSERT IGNORE INTO school_days (section_id, day) VALUES (?, ?)', [$sid, $d]); }
        }
        flash('Itinakda ang lahat ng Lunes hanggang Biyernes bilang araw ng klase. Alisin ang mga holiday at suspension.');
        redirect($self);
    }
    if (!$inMonth($day)) { $fail('Wala sa buwang ito o sa school year ang petsa.'); }
    if ($action === 'toggle_day') {
        if (q('SELECT 1 FROM school_days WHERE section_id = ? AND day = ?', [$sid, $day])->fetch()) {
            q('DELETE FROM school_days WHERE section_id = ? AND day = ?', [$sid, $day]);
            q('DELETE FROM attendance WHERE section_id = ? AND att_date = ?', [$sid, $day]);
            flash(fmt_date($day, 'M j') . ': walang pasok. Binura ang attendance ng araw na iyon.');
        } else {
            q('INSERT INTO school_days (section_id, day) VALUES (?, ?)', [$sid, $day]);
            flash(fmt_date($day, 'M j') . ': may pasok.');
        }
        redirect($self);
    }
    if (!q('SELECT 1 FROM school_days WHERE section_id = ? AND day = ?', [$sid, $day])->fetch()) { $fail('Hindi araw ng klase ang petsang ito.'); }
    if ($action === 'all_present') {
        q('DELETE FROM attendance WHERE section_id = ? AND att_date = ?', [$sid, $day]);
        flash(fmt_date($day, 'M j') . ': lahat present.');
        redirect($self);
    }
    if ($action === 'mark') {
        $studentId = (int)($_POST['student'] ?? 0);
        $status = post_str('status');
        $e = q('SELECT status, date_enrolled, effective_date FROM enrolments WHERE section_id = ? AND student_id = ?', [$sid, $studentId])->fetch();
        if (!$e || !in_array($status, ['present', 'absent', 'tardy'], true)) { $fail('Hindi wastong datos.'); }
        if (!enrol_active_on($e, $day)) { $fail('Hindi naka-enrol ang mag-aaral sa petsang ito.'); }
        if ($status === 'present') {
            q('DELETE FROM attendance WHERE section_id = ? AND student_id = ? AND att_date = ?', [$sid, $studentId, $day]);
        } else {
            q('INSERT INTO attendance (section_id, student_id, att_date, status) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE status = VALUES(status)', [$sid, $studentId, $day, $status]);
        }
        header('Content-Type: application/json');
        echo json_encode(['ok' => true, 'status' => $status]);
        exit;
    }
    $fail('Hindi kilalang aksyon.');
}

$learners = section_learners($sid);
$data = att_load([$sid], $first, $last);
$schoolDays = array_flip($data['days'][$sid] ?? []);
$att = $data['att'][$sid] ?? [];
$cols = array_values(array_unique(array_merge(array_filter(month_weekdays($ym), $inMonth), array_keys($schoolDays))));
sort($cols);
$dow = ['', 'M', 'T', 'W', 'Th', 'F', 'Sa', 'Su'];

page_header('Attendance · ' . section_title($section), ['wide' => true]);
advisory_nav($section, 'advisory_attendance.php');
?>
<div class="head-row">
  <form method="get" class="row" style="margin:0">
    <input type="hidden" name="section" value="<?= $sid ?>">
    <label class="fit">Buwan<select name="month" onchange="this.form.submit()"><?= options($months, $ym) ?></select></label>
    <noscript><div class="fit"><button class="btn btn-light">Ipakita</button></div></noscript>
  </form>
  <div class="actions">
    <?php if (!$schoolDays): ?>
      <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="section" value="<?= $sid ?>"><input type="hidden" name="month" value="<?= h($ym) ?>"><input type="hidden" name="action" value="weekdays">
        <button class="btn btn-gold">Itakda ang Lunes–Biyernes bilang araw ng klase</button></form>
    <?php endif; ?>
    <a class="btn btn-light" href="sf2.php?section=<?= $sid ?>&month=<?= h($ym) ?>">Tingnan ang SF2</a>
  </div>
</div>
<p class="muted small">Pindutin ang cell: blangko = present, <strong>x</strong> = absent, <strong>T</strong> = tardy. Pindutin ang petsa para gawing may pasok o walang pasok (holiday/suspension). Ang ✓ sa ilalim ng petsa ay "lahat present". <span id="savestate" role="status"></span></p>
<?php if (!$learners): ?>
  <div class="card empty">Wala pang mag-aaral sa section na ito.</div>
<?php else: ?>
<div class="sheet entry">
<?php sf_title_block('School Form 2 (SF2) Daily Attendance Report of Learners', '(This replaces Form 1, Form 2 & STS Form 4 - Absenteeism and Dropout Profile)', sf_header_pairs($section, $section, ['Report for the Month of' => date('F Y', strtotime($ym . '-01'))])); ?>
<div class="table-wrap"><table class="gridtable att" id="attgrid" data-section="<?= $sid ?>" data-month="<?= h($ym) ?>" data-csrf="<?= h(csrf_token()) ?>">
  <tr><th class="sticky-col">LEARNER&#39;S NAME (<?= count($learners) ?>)</th>
    <?php foreach ($cols as $d): $isDay = isset($schoolDays[$d]); ?>
      <th class="day<?= $isDay ? '' : ' off' ?>">
        <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="section" value="<?= $sid ?>"><input type="hidden" name="month" value="<?= h($ym) ?>"><input type="hidden" name="day" value="<?= h($d) ?>"><input type="hidden" name="action" value="toggle_day">
          <button title="<?= $isDay ? 'Gawing walang pasok' : 'Gawing may pasok' ?>"<?= $isDay ? ' data-confirm-day="1"' : '' ?>><?= h($dow[(int)date('N', strtotime($d))]) ?><br><?= (int)substr($d, 8) ?></button></form>
        <?php if ($isDay): ?><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="section" value="<?= $sid ?>"><input type="hidden" name="month" value="<?= h($ym) ?>"><input type="hidden" name="day" value="<?= h($d) ?>"><input type="hidden" name="action" value="all_present">
          <button title="Lahat present sa araw na ito" aria-label="Lahat present <?= h(fmt_date($d, 'M j')) ?>">✓</button></form><?php endif; ?>
      </th>
    <?php endforeach; ?>
    <th class="ctr">Absent</th><th class="ctr">Tardy</th></tr>
  <?php foreach ($learners as $l): $a = 0; $t = 0; ?>
    <tr><td class="sticky-col"><?= h($l['last_name'] . ', ' . $l['first_name']) ?><?= enrol_exited($l) ? ' <span class="tag tag-err">' . h(sf_config()['enrol_status'][$l['status']][1]) . '</span>' : '' ?></td>
      <?php foreach ($cols as $d):
          if (!isset($schoolDays[$d]) || !enrol_active_on($l, $d)) { echo '<td class="cell off"></td>'; continue; }
          $st = $att[(int)$l['id']][$d] ?? 'present';
          $a += $st === 'absent' ? 1 : 0; $t += $st === 'tardy' ? 1 : 0; ?>
        <td class="cell <?= $st === 'present' ? '' : h($st) ?>"><button type="button" class="cellbtn" data-s="<?= (int)$l['id'] ?>" data-d="<?= h($d) ?>" data-st="<?= h($st) ?>"
            aria-label="<?= h($l['last_name'] . ' ' . fmt_date($d, 'M j') . ': ' . $st) ?>"><?= $st === 'absent' ? 'x' : ($st === 'tardy' ? 'T' : '') ?></button></td>
      <?php endforeach; ?>
      <td class="ctr" data-abs><?= $a ?></td><td class="ctr" data-tar><?= $t ?></td></tr>
  <?php endforeach; ?>
</table></div>
<div class="legend"><b>Codes for checking attendance:</b> (blank) - Present; (x) - Absent; (T) - Tardy</div>
</div>
<script>
(function () {
  var grid = document.getElementById('attgrid'), state = document.getElementById('savestate');
  var next = { present: 'absent', absent: 'tardy', tardy: 'present' }, mark = { present: '', absent: 'x', tardy: 'T' };
  grid.addEventListener('click', function (e) {
    var dayBtn = e.target.closest('button[data-confirm-day]');
    if (dayBtn && !window.confirm('Gawing walang pasok ang araw na ito? Mabubura ang attendance nito.')) { e.preventDefault(); return; }
    var b = e.target.closest('.cellbtn');
    if (!b || b.disabled) { return; }
    var prev = b.dataset.st, st = next[prev], body = new URLSearchParams();
    body.set('csrf', grid.dataset.csrf); body.set('section', grid.dataset.section); body.set('month', grid.dataset.month);
    body.set('action', 'mark'); body.set('student', b.dataset.s); body.set('day', b.dataset.d); body.set('status', st);
    paint(b, st); b.disabled = true; state.textContent = 'Sine-save...';
    fetch('advisory_attendance.php', { method: 'POST', body: body, headers: { 'X-Requested-With': 'fetch' }, credentials: 'same-origin' })
      .then(function (r) { return r.json().then(function (j) { if (!r.ok) { throw new Error(j.error || 'Hindi na-save.'); } }); })
      .then(function () { state.textContent = 'Na-save.'; })
      .catch(function (err) { paint(b, prev); state.textContent = 'Hindi na-save: ' + err.message; })
      .finally(function () { b.disabled = false; });
  });
  function paint(b, st) {
    b.dataset.st = st; b.textContent = mark[st]; b.parentNode.className = 'cell ' + (st === 'present' ? '' : st);
    var row = b.closest('tr');
    row.querySelector('[data-abs]').textContent = row.querySelectorAll('.cellbtn[data-st=absent]').length;
    row.querySelector('[data-tar]').textContent = row.querySelectorAll('.cellbtn[data-st=tardy]').length;
  }
})();
</script>
<?php endif; ?>
<?php page_footer();
