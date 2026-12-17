<?php
/** Maramihang pagdagdag ng learner: paste mula sa Excel o CSV file na sumusunod sa mga column ng SF1. */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/sf.php';
require __DIR__ . '/inc/sf_students.php';
$section = require_section((int)($_GET['section'] ?? $_POST['section'] ?? 0));
$sid = (int)$section['id'];
$schoolId = (int)$section['school_id'];
$syInfo = sy_info($schoolId, $section['school_year']);
$fields = student_fields();
$keys = array_keys($fields);

if (isset($_GET['template'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="sf1-import-template.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, array_column($fields, 0));
    fputcsv($out, ['123456789012', 'Dela Cruz', 'Juan', 'Santos', 'Jr.', 'M', '05/14/2014', 'Pangasinan', 'Pangasinan', '', 'Roman Catholic',
        'Purok 1', 'Poblacion', 'Anda', 'Pangasinan', 'Dela Cruz, Pedro, Reyes', 'Santos, Maria, Lopez', '', '', '09171234567', 'Face-to-Face', '']);
    exit;
}

$rowErrors = [];
$formError = '';
$text = '';
if (is_post()) {
    require_post_csrf();
    $text = (string)($_POST['rows'] ?? '');
    $lines = [];
    if (!empty($_FILES['csv']['tmp_name']) && is_uploaded_file($_FILES['csv']['tmp_name'])) {
        if ($_FILES['csv']['size'] > 1024 * 1024) {
            $formError = 'Masyadong malaki ang file (1 MB ang pinakamalaki).';
        } else {
            $fh = fopen($_FILES['csv']['tmp_name'], 'r');
            while (($r = fgetcsv($fh)) !== false) { $lines[] = $r; }
            fclose($fh);
        }
    } else {
        foreach (preg_split('/\r?\n/', $text) as $line) {
            if (trim($line) !== '') { $lines[] = strpos($line, "\t") !== false ? explode("\t", $line) : str_getcsv($line); }
        }
    }
    if ($lines && isset($lines[0][0])) {
        $lines[0][0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$lines[0][0]);
        if (!preg_match('/^\s*\d/', $lines[0][0])) { array_shift($lines); $offset = 2; }   // may header row
    }
    $offset = $offset ?? 1;
    if (!$lines && $formError === '') { $formError = 'Walang nabasang hanay. Mag-paste ng datos o pumili ng CSV file.'; }
    if (count($lines) > 300) { $formError = 'Hanggang 300 hanay lang sa isang import.'; }

    $clean = [];
    $seen = [];
    if ($formError === '') {
        $enrolled = array_flip(q('SELECT st.lrn FROM enrolments e JOIN students st ON st.id = e.student_id WHERE st.school_id = ? AND e.school_year = ?', [$schoolId, $section['school_year']])->fetchAll(PDO::FETCH_COLUMN));
        $known = q('SELECT lrn, id FROM students WHERE school_id = ?', [$schoolId])->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach ($lines as $i => $cells) {
            $in = [];
            foreach ($keys as $n => $k) { $in[$k] = $cells[$n] ?? ''; }
            $existingId = (int)($known[preg_replace('/[\s-]/', '', (string)$in['lrn'])] ?? 0);
            [$d, $err] = validate_student($in, $schoolId, $existingId);
            if (isset($seen[$d['lrn']])) { $err['lrn'] = 'Nadoble ang LRN na ito sa listahan (hanay ' . $seen[$d['lrn']] . ').'; }
            elseif (isset($enrolled[$d['lrn']])) { $err['lrn'] = 'Naka-enrol na ang LRN na ito ngayong school year.'; }
            $seen[$d['lrn']] = $i + $offset;
            if ($err) { $rowErrors[$i + $offset] = [trim($d['last_name'] . ', ' . $d['first_name'], ', '), $err]; }
            $clean[] = [$d, $existingId];
        }
    }
    if ($formError === '' && !$rowErrors) {
        db()->beginTransaction();
        foreach ($clean as [$d, $existingId]) {
            $stId = save_student($d, $schoolId, $existingId);
            q("INSERT INTO enrolments (student_id, section_id, school_year, status, date_enrolled) VALUES (?,?,?, 'enrolled', ?)", [$stId, $sid, $section['school_year'], $syInfo['start']]);
        }
        sync_section_classes($sid);
        db()->commit();
        flash(count($clean) . ' na mag-aaral ang naidagdag sa ' . section_title($section) . '.');
        redirect('advisory_students.php?section=' . $sid);
    }
}

page_header('Mag-import ng mga Mag-aaral');
echo '<h1>Mag-paste o Mag-import</h1><p class="muted">' . h(section_title($section)) . ' · SY ' . h($section['school_year']) . '</p>';
if ($formError !== '') { echo '<div class="flash flash-err">' . h($formError) . '</div>'; }
if ($rowErrors) {
    echo '<div class="flash flash-err"><strong>Walang na-save.</strong> Ayusin ang ' . count($rowErrors) . ' hanay sa ibaba, tapos i-save muli.</div>';
    echo '<div class="table-wrap" style="margin-bottom:1rem"><table><tr><th>Hanay</th><th>Mag-aaral</th><th>Mali</th></tr>';
    foreach ($rowErrors as $n => [$name, $err]) {
        echo '<tr><td>' . (int)$n . '</td><td>' . h($name) . '</td><td>';
        foreach ($err as $k => $msg) { echo '<div class="field-error">' . h($fields[$k][0]) . ': ' . h($msg) . '</div>'; }
        echo '</td></tr>';
    }
    echo '</table></div>';
}
?>
<form method="post" enctype="multipart/form-data" class="card" novalidate>
  <?= csrf_field() ?><input type="hidden" name="section" value="<?= $sid ?>">
  <p>Isang mag-aaral bawat hanay, sa ganitong pagkakasunod ng mga column (katulad ng SF1):</p>
  <p class="small muted"><?= h(implode(' · ', array_column($fields, 0))) ?></p>
  <p class="small">LRN, Last Name, First Name at Sex lang ang kailangan; puwedeng blangko ang iba. Lahat ay ilalagay bilang "Naka-enrol" mula <?= h(fmt_date($syInfo['start'])) ?>; para sa T/I at LE, palitan ang status pagkatapos.
    <a href="advisory_import.php?section=<?= $sid ?>&template=1">I-download ang CSV template</a></p>
  <label>Mag-paste mula sa Excel
    <textarea name="rows" rows="10" style="min-height:220px;font-family:monospace;font-size:.8rem" spellcheck="false"><?= h($text) ?></textarea></label>
  <label style="margin-top:.6rem">o pumili ng CSV file<input type="file" name="csv" accept=".csv,text/csv"></label>
  <p style="margin-top:1rem" class="actions"><button class="btn btn-gold">I-save ang listahan</button><a class="btn btn-light" href="advisory_students.php?section=<?= $sid ?>">Kanselahin</a></p>
</form>
<?php page_footer();
