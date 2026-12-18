<?php
/**
 * SF1 sheet: pag-encode ng mga mag-aaral nang direkta sa talaang kamukha ng School Form 1.
 * Bawat hanay ay isang mag-aaral; ang mga blangkong hanay sa dulo ay para sa mga bago.
 */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/sf.php';
require __DIR__ . '/inc/sf_students.php';
$section = require_section((int)($_GET['section'] ?? $_POST['section'] ?? 0));
$sid = (int)$section['id'];
$schoolId = (int)$section['school_id'];
$syInfo = sy_info($schoolId, $section['school_year']);
$school = q('SELECT * FROM schools WHERE id = ?', [$schoolId])->fetch();
$fields = array_keys(student_fields());
$blankRows = 10;

$learners = [];
foreach (section_learners($sid) as $r) { $learners[(int)$r['id']] = $r; }
$posted = [];   // key ng hanay => datos na ipinasa (para maibalik kapag may error)
$rowErrors = []; // key ng hanay => [field => mensahe]

if (is_post()) {
    require_post_csrf();
    $payload = json_decode((string)($_POST['payload'] ?? ''), true);
    if (!is_array($payload) || count($payload) > 400) { abort(422, 'Hindi mabasa ang ipinasang datos.'); }
    $toSave = [];
    $seenLrn = [];
    foreach ($payload as $key => $row) {
        if (!is_array($row)) { continue; }
        $key = (string)$key;
        $row = array_intersect_key(array_map(fn($v) => is_scalar($v) ? (string)$v : '', $row), array_flip($fields));
        $isNew = strpos($key, 'n') === 0;
        $id = $isNew ? 0 : (int)$key;
        if ($isNew && trim(implode('', $row)) === '') { continue; }
        if (!$isNew && !isset($learners[$id])) { abort(403, 'May hanay na hindi kabilang sa section na ito.'); }
        $posted[$key] = $row;
        [$d, $err] = validate_student($row, $schoolId, $id);
        $existingId = 0;
        if ($isNew && preg_match('/^\d{12}$/', $d['lrn'])) {
            // Dati nang learner ng paaralan (hal. noong nakaraang taon): gamitin ang dati niyang record
            $ex = q('SELECT id FROM students WHERE school_id = ? AND lrn = ?', [$schoolId, $d['lrn']])->fetch();
            if ($ex) {
                unset($err['lrn']);
                $existingId = (int)$ex['id'];
                if (q('SELECT 1 FROM enrolments WHERE student_id = ? AND school_year = ?', [$existingId, $section['school_year']])->fetch()) {
                    $err['lrn'] = 'Naka-enrol na ang LRN na ito sa isang section ngayong school year.';
                }
            }
        }
        if (!isset($err['lrn'])) {
            if (isset($seenLrn[$d['lrn']])) { $err['lrn'] = 'Nadoble ang LRN na ito sa sheet.'; }
            $seenLrn[$d['lrn']] = true;
        }
        if ($err) { $rowErrors[$key] = $err; }
        $toSave[] = [$id, $existingId, $d];
    }
    if (!$rowErrors) {
        db()->beginTransaction();
        $added = 0;
        $updated = 0;
        foreach ($toSave as [$id, $existingId, $d]) {
            if ($id) {
                save_student($d, $schoolId, $id);
                $updated++;
            } else {
                $newId = $existingId ? save_student($d, $schoolId, $existingId) : save_student($d, $schoolId);
                q("INSERT INTO enrolments (student_id, section_id, school_year, status, entry_code, date_enrolled) VALUES (?,?,?,'enrolled','',?)",
                    [$newId, $sid, $section['school_year'], $syInfo['start']]);
                $added++;
            }
        }
        if ($added) { sync_section_classes($sid); }
        db()->commit();
        flash($added || $updated ? "Na-save: $added bagong mag-aaral, $updated na-update." : 'Walang binago.');
        redirect('advisory_sheet.php?section=' . $sid);
    }
}

// Lapad ng bawat hanay (ch) at pamagat, ayon sa pagkakasunod ng SF1
$cols = [
    'lrn' => ['LRN', 13], 'last_name' => ['Last Name', 13], 'first_name' => ['First Name', 13], 'middle_name' => ['Middle Name', 11], 'name_ext' => ['Ext.', 4],
    'sex' => ['Sex (M/F)', 4], 'birthdate' => ['BIRTH DATE (mm/dd/yyyy)', 11], 'birth_place' => ['BIRTH PLACE (Province)', 11], 'mother_tongue' => ['MOTHER TONGUE', 10],
    'ip_group' => ['IP (Ethnic Group)', 9], 'religion' => ['RELIGION', 10], 'addr_street' => ['House #/ Street/ Sitio/ Purok', 13], 'addr_barangay' => ['Barangay', 10],
    'addr_city' => ['Municipality/ City', 10], 'addr_province' => ['Province', 10], 'father_name' => ["Father's Name (Last Name, First Name, Middle Name)", 18],
    'mother_maiden_name' => ["Mother's Maiden Name (Last Name, First Name, Middle Name)", 18], 'guardian_name' => ['Name', 15], 'guardian_relationship' => ['Relation-ship', 9],
    'contact_no' => ['Contact Number of Parent or Guardian', 12], 'learning_modality' => ['Learning Modality', 10], 'remarks' => ['REMARKS', 16],
];

page_header('SF1 Sheet');
advisory_nav($section, 'advisory_students.php');
echo '<div class="head-row no-print"><p class="muted" style="margin:0">Direktang mag-type sa talaan. Ang mga blangkong hanay sa dulo ay para sa bagong mag-aaral. '
    . 'Para sa Transferred In, Late Enrolee, o pagbabago ng status, gamitin ang <a href="advisory_students.php?section=' . $sid . '">listahan</a>.</p>'
    . '<div class="actions"><a class="btn btn-light" href="advisory_students.php?section=' . $sid . '">&larr; Listahan</a><a class="btn" href="sf1.php?section=' . $sid . '">Tingnan ang SF1</a></div></div>';
if ($rowErrors) {
    echo '<div class="flash flash-err">Walang na-save. May ' . count($rowErrors) . ' hanay na may mali (may pulang kahon). Itapat ang mouse o pindutin ang kahon para makita ang dahilan.</div>';
}
?>
<style>
  .sf1grid { overflow-x: auto; }
  .sf1grid table.sf { width: max-content; min-width: 100%; }
  .sf1grid td { padding: 0 !important; }
  .sf1grid td.no, .sf1grid td.age { padding: .6mm 1mm !important; text-align: center; background: #f6f6f6; }
  .sf1grid input { border: 0; border-radius: 0; background: transparent; width: 100%; min-width: 0; padding: 3px 4px; font: inherit; font-size: 8pt; height: 26px; box-shadow: none; }
  .sf1grid input:focus { outline: 2px solid #c9a227; outline-offset: -2px; background: #fffbe8; }
  .sf1grid td.bad input { outline: 2px solid #c0392b; outline-offset: -2px; background: #fdecea; }
  .sf1grid tr.new td { background: #fbfdff; }
  .sf1grid tr.changed td.no { background: #fff1c2; font-weight: 700; }
  .sf1grid .err-note { color: #c0392b; font-size: 7pt; padding: 0 4px 2px; }
</style>
<form method="post" id="sheet-form">
  <?= csrf_field() ?><input type="hidden" name="section" value="<?= $sid ?>"><input type="hidden" name="payload" id="payload">
  <div class="sheet" style="max-width:100%">
    <?php sf_title_block('School Form 1 (SF 1) School Register', '(This replaces Form 1, Master List & STS Form 2-Family Background and Profile)', sf_header_pairs($school, $section)); ?>
    <div class="sf1grid">
    <table class="sf">
      <thead>
        <tr><th rowspan="2">No.</th><th rowspan="2">LRN</th><th colspan="4">NAME</th><th rowspan="2">Sex (M/F)</th><th rowspan="2">BIRTH DATE<br>(mm/dd/yyyy)</th>
          <th rowspan="2">AGE as of 1st Friday of the School Year</th><th rowspan="2">BIRTH PLACE (Province)</th><th rowspan="2">MOTHER TONGUE</th><th rowspan="2">IP (Ethnic Group)</th><th rowspan="2">RELIGION</th>
          <th colspan="4">ADDRESS</th><th colspan="2">PARENTS</th><th colspan="2">GUARDIAN (If not Parent)</th><th rowspan="2">Contact Number of Parent or Guardian</th>
          <th rowspan="2">Learning Modality</th><th rowspan="2">REMARKS</th></tr>
        <tr><th>Last Name</th><th>First Name</th><th>Middle Name</th><th>Ext.</th><th>House #/ Street/ Sitio/ Purok</th><th>Barangay</th><th>Municipality/ City</th><th>Province</th>
          <th>Father's Name (Last Name, First Name, Middle Name)</th><th>Mother's Maiden Name (Last Name, First Name, Middle Name)</th><th>Name</th><th>Relation-ship</th></tr>
      </thead>
      <tbody>
      <?php
      $rows = [];
      foreach ($learners as $id => $r) { $rows[(string)$id] = $r; }
      for ($i = 1; $i <= $blankRows; $i++) { $rows['n' . $i] = array_fill_keys($fields, ''); }
      // Ibalik ang mga bagong hanay na may laman na lampas sa nakahandang bilang
      foreach ($posted as $key => $_) { if (!isset($rows[$key])) { $rows[$key] = array_fill_keys($fields, ''); } }
      $n = 0;
      foreach ($rows as $key => $r) {
          $key = (string)$key;
          $isNew = $key[0] === 'n';
          $vals = $posted[$key] ?? $r;
          $n++;
          echo '<tr data-key="' . h($key) . '" class="' . ($isNew ? 'new' : '') . (isset($posted[$key]) ? ' changed' : '') . '"><td class="no">' . ($isNew ? '+' : $n) . '</td>';
          foreach ($cols as $k => [$label, $w]) {
              $v = (string)($vals[$k] ?? '');
              if ($k === 'birthdate' && preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $v, $m)) { $v = "$m[2]/$m[3]/$m[1]"; }
              $err = $rowErrors[$key][$k] ?? '';
              echo '<td class="' . ($err ? 'bad' : '') . '" style="min-width:' . $w . 'ch"' . ($err ? ' title="' . h($err) . '"' : '') . '>'
                  . '<input type="text" data-f="' . $k . '" value="' . h($v) . '" aria-label="' . h($label) . '"' . ($k === 'lrn' ? ' inputmode="numeric" maxlength="12"' : '')
                  . ($k === 'sex' ? ' maxlength="1" style="text-align:center;text-transform:uppercase"' : '') . ($k === 'birthdate' ? ' placeholder="mm/dd/yyyy"' : '') . ' autocomplete="off">'
                  . ($err ? '<div class="err-note">' . h($err) . '</div>' : '') . '</td>';
              if ($k === 'birthdate') {
                  $age = !$isNew && !empty($r['birthdate']) ? age_on($r['birthdate'], $syInfo['first_friday']) : '';
                  echo '<td class="age">' . h((string)$age) . '</td>';
              }
          }
          echo '</tr>';
      }
      ?>
      </tbody>
    </table>
    </div>
  </div>
  <p class="actions no-print" style="margin-top:1rem"><button class="btn btn-gold">I-save ang mga binago</button><button type="button" class="btn btn-light" id="add-rows">+ 10 pang hanay</button>
    <span class="muted small" id="chg-count"></span></p>
</form>
<script>
(function () {
  var form = document.getElementById('sheet-form'), body = form.querySelector('tbody'), count = document.getElementById('chg-count'), next = <?= $blankRows ?> + 1;
  function refresh() {
    var n = body.querySelectorAll('tr.changed').length;
    count.textContent = n ? n + ' hanay ang may binago (hindi pa naka-save)' : '';
  }
  body.addEventListener('input', function (e) { var tr = e.target.closest('tr'); if (tr) { tr.classList.add('changed'); refresh(); } });
  // Enter o arrow pababa/pataas: lumipat sa parehong hanay ng susunod na mag-aaral, gaya sa spreadsheet
  body.addEventListener('keydown', function (e) {
    if (e.key !== 'Enter' && e.key !== 'ArrowDown' && e.key !== 'ArrowUp') { return; }
    var tr = e.target.closest('tr'), to = e.key === 'ArrowUp' ? tr.previousElementSibling : tr.nextElementSibling;
    e.preventDefault();
    if (to) { var el = to.querySelector('input[data-f="' + e.target.dataset.f + '"]'); if (el) { el.focus(); el.select(); } }
  });
  // Pag-paste ng maraming cell mula sa Excel: pupunan pakanan at pababa mula sa napiling cell
  body.addEventListener('paste', function (e) {
    var text = (e.clipboardData || window.clipboardData).getData('text');
    if (text.indexOf('\t') < 0 && text.trim().indexOf('\n') < 0) { return; }
    e.preventDefault();
    var tr = e.target.closest('tr'), start = Array.prototype.indexOf.call(tr.querySelectorAll('input'), e.target);
    text.replace(/\r/g, '').replace(/\n+$/, '').split('\n').forEach(function (line) {
      if (!tr) { addRows(1); tr = body.lastElementChild; }
      var inputs = tr.querySelectorAll('input');
      line.split('\t').forEach(function (cell, i) { if (inputs[start + i]) { inputs[start + i].value = cell.trim(); } });
      tr.classList.add('changed');
      tr = tr.nextElementSibling;
    });
    refresh();
  });
  function addRows(k) {
    var tpl = body.querySelector('tr.new');
    for (var i = 0; i < k; i++) {
      var tr = tpl.cloneNode(true);
      tr.dataset.key = 'n' + (next++);
      tr.className = 'new';
      tr.querySelectorAll('input').forEach(function (el) { el.value = ''; });
      tr.querySelectorAll('.err-note').forEach(function (el) { el.remove(); });
      tr.querySelectorAll('td.bad').forEach(function (el) { el.classList.remove('bad'); el.removeAttribute('title'); });
      body.appendChild(tr);
    }
  }
  document.getElementById('add-rows').addEventListener('click', function () { addRows(10); });
  form.addEventListener('submit', function () {
    var data = {};
    body.querySelectorAll('tr.changed').forEach(function (tr) {
      var row = {};
      tr.querySelectorAll('input').forEach(function (el) { row[el.dataset.f] = el.value; });
      data[tr.dataset.key] = row;
    });
    document.getElementById('payload').value = JSON.stringify(data);
    window.onbeforeunload = null;
  });
  window.onbeforeunload = function () { if (body.querySelector('tr.changed')) { return 'May hindi pa naka-save.'; } };
  refresh();
})();
</script>
<?php
page_footer();
