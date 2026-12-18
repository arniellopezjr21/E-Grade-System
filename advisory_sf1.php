<?php
/** Import ng mga learner mula sa SF1 na Excel: kusang hinahanap ang hanay ng header, ipinapakita muna ang preview, saka inilalagay. */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/sf.php';
require __DIR__ . '/inc/sf_students.php';
require __DIR__ . '/inc/xlsx_read.php';
$section = require_section((int)($_GET['section'] ?? $_POST['section'] ?? 0));
$sid = (int)$section['id'];
$schoolId = (int)$section['school_id'];
$syInfo = sy_info($schoolId, $section['school_year']);
$key = 'sf1_xl_' . $sid;

/** Hinahanap ang hanay ng header at itinutugma ang mga column sa mga field ng learner. Ibinabalik ang [index ng unang hanay ng datos, mapa] o null. */
function sf1_detect(array $rows): ?array
{
    $norm = fn($v) => trim(preg_replace('/\s+/', ' ', mb_strtolower((string)$v)));
    foreach (array_slice($rows, 0, 40, true) as $ri => $r) {
        $cells = array_map($norm, $r);
        $hasLrn = (bool)array_filter($cells, fn($c) => preg_match('/^lrn\b|learner reference/', $c));
        $hasName = (bool)array_filter($cells, fn($c) => strpos($c, 'name') !== false);
        if (!$hasLrn || !$hasName) { continue; }
        $map = [];
        $last = $ri;
        // Ang header ng SF1 ay may 1-2 pang hanay sa ilalim (hal. Barangay, Father's Name)
        foreach ([$ri, $ri + 1, $ri + 2] as $hr) {
            if (!isset($rows[$hr])) { continue; }
            $found = false;
            foreach ($rows[$hr] as $ci => $raw) {
                $c = $norm($raw);
                if ($c === '') { continue; }
                $f = null;
                if (preg_match('/^lrn\b|learner reference/', $c)) { $f = 'lrn'; }
                elseif (preg_match('/^last name|^apelyido/', $c)) { $f = 'last_name'; }
                elseif (preg_match('/^first name/', $c)) { $f = 'first_name'; }
                elseif (preg_match('/^middle name/', $c)) { $f = 'middle_name'; }
                elseif (preg_match('/father/', $c)) { $f = 'father_name'; }
                elseif (preg_match('/mother.*(maiden|name)/', $c)) { $f = 'mother_maiden_name'; }
                elseif (preg_match('/^name\b.*last|^name of learner|^learner.?s name|^name$/', $c) && $hr === $ri) { $f = 'fullname'; }
                elseif ($c === 'name' && $hr > $ri) { $f = 'guardian_name'; }
                elseif (preg_match('/^sex|^gender/', $c)) { $f = 'sex'; }
                elseif (preg_match('/birth ?date|date of birth/', $c)) { $f = 'birthdate'; }
                elseif (preg_match('/birth ?place/', $c)) { $f = 'birth_place'; }
                elseif (preg_match('/mother tongue/', $c)) { $f = 'mother_tongue'; }
                elseif (preg_match('/^ip\b|ethnic/', $c)) { $f = 'ip_group'; }
                elseif (preg_match('/^religion/', $c)) { $f = 'religion'; }
                elseif (preg_match('/house|street|sitio|purok/', $c)) { $f = 'addr_street'; }
                elseif (preg_match('/^barangay/', $c)) { $f = 'addr_barangay'; }
                elseif (preg_match('/municipality|city/', $c)) { $f = 'addr_city'; }
                elseif (preg_match('/^province/', $c)) { $f = 'addr_province'; }
                elseif (preg_match('/relation/', $c)) { $f = 'guardian_relationship'; }
                elseif (preg_match('/contact/', $c)) { $f = 'contact_no'; }
                elseif (preg_match('/modality/', $c)) { $f = 'learning_modality'; }
                elseif (preg_match('/^remarks/', $c)) { $f = 'remarks'; }
                if ($f !== null && !isset($map[$f])) { $map[$f] = $ci; $found = true; }
            }
            if ($found) { $last = $hr; }
        }
        if (isset($map['lrn']) && (isset($map['fullname']) || isset($map['last_name']))) {
            return [$last + 1, $map];
        }
    }
    return null;
}

/** Ginagawang mga learner ang mga hanay ng sheet. */
function sf1_rows(array $rows, int $from, array $map): array
{
    $out = [];
    foreach ($rows as $ri => $r) {
        if ($ri < $from) { continue; }
        $get = fn(string $f) => isset($map[$f]) ? trim((string)($r[$map[$f]] ?? '')) : '';
        $lrn = preg_replace('/\D/', '', $get('lrn'));
        $d = [];
        foreach (array_keys(student_fields()) as $f) { $d[$f] = $get($f); }
        if (isset($map['fullname'])) {
            $p = array_map('trim', explode(',', $get('fullname')));
            $d['last_name'] = $p[0] ?? '';
            $d['first_name'] = $p[1] ?? '';
            $d['middle_name'] = trim(implode(' ', array_slice($p, 2)));
        }
        if ($d['middle_name'] === '-' ) { $d['middle_name'] = ''; }
        $name = trim($d['last_name'] . $d['first_name']);
        if (strlen($lrn) < 6 && ($name === '' || $d['first_name'] === '' || preg_match('/total|combined|male|female/i', $d['last_name']))) { continue; }   // mga hanay ng kabuuan at blangko
        $d['lrn'] = $lrn;
        $bd = sheet_date($d['birthdate']);
        if ($bd) { $d['birthdate'] = $bd; }
        $out[] = ['row' => $ri + 1, 'd' => $d];
        if (count($out) >= 300) { break; }
    }
    return $out;
}

/** Sinusuri ang bawat hanay: ibinabalik ang [malinis na datos, dati nang student id, mga error]. */
function sf1_check(array $d, int $schoolId, string $sy, array &$seen): array
{
    [$clean, $err] = validate_student($d, $schoolId);
    $existing = 0;
    if (preg_match('/^\d{12}$/', $clean['lrn'])) {
        $ex = q('SELECT id FROM students WHERE school_id = ? AND lrn = ?', [$schoolId, $clean['lrn']])->fetch();
        if ($ex) {
            unset($err['lrn']);
            $existing = (int)$ex['id'];
            if (q('SELECT 1 FROM enrolments WHERE student_id = ? AND school_year = ?', [$existing, $sy])->fetch()) { $err['lrn'] = 'Naka-enrol na ngayong school year (lalaktawan).'; }
        }
        if (!isset($err['lrn']) && isset($seen[$clean['lrn']])) { $err['lrn'] = 'Nadoble ang LRN sa file.'; }
        $seen[$clean['lrn']] = true;
    }
    return [$clean, $existing, $err];
}

$preview = null;
$fileError = '';
if (is_post()) {
    require_post_csrf();
    $action = post_str('action');
    if ($action === 'upload') {
        $f = $_FILES['file'] ?? null;
        if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || $f['size'] > 5000000) {
            $fileError = 'Walang napiling file, o lampas ito sa 5 MB.';
        } else {
            $rows = sheet_read($f['tmp_name'], (string)$f['name']);
            if (is_string($rows)) {
                $fileError = $rows;
            } else {
                $det = sf1_detect($rows);
                if (!$det) {
                    $fileError = 'Hindi makita ang hanay ng header. Dapat may column na "LRN" at "NAME" (o Last Name / First Name) ang file, gaya ng SF1.';
                } else {
                    $list = sf1_rows($rows, $det[0], $det[1]);
                    if (!$list) { $fileError = 'Nakita ang header (hanay ' . $det[0] . ') pero walang nabasang learner sa ilalim nito.'; }
                    else { $_SESSION[$key] = ['file' => mb_substr((string)$f['name'], 0, 100), 'header' => $det[0], 'cols' => array_keys($det[1]), 'rows' => $list]; }
                }
            }
        }
    } elseif ($action === 'confirm' && !empty($_SESSION[$key])) {
        $seen = [];
        $added = 0;
        $skipped = 0;
        db()->beginTransaction();
        foreach ($_SESSION[$key]['rows'] as $r) {
            [$clean, $existing, $err] = sf1_check($r['d'], $schoolId, $section['school_year'], $seen);   // sinusuri ulit sa server bago ilagay
            if ($err) { $skipped++; continue; }
            $newId = save_student($clean, $schoolId, $existing);
            q("INSERT INTO enrolments (student_id, section_id, school_year, status, entry_code, date_enrolled) VALUES (?,?,?,'enrolled','',?)", [$newId, $sid, $section['school_year'], $syInfo['start']]);
            $added++;
        }
        if ($added) { sync_section_classes($sid); }
        db()->commit();
        unset($_SESSION[$key]);
        flash($added . ' na learner ang naidagdag mula sa file.' . ($skipped ? ' ' . $skipped . ' na hanay ang nilaktawan dahil may mali o naka-enrol na.' : ''));
        redirect('advisory_students.php?section=' . $sid);
    } elseif ($action === 'cancel') {
        unset($_SESSION[$key]);
        redirect('advisory_sf1.php?section=' . $sid);
    }
}
$preview = $_SESSION[$key] ?? null;

page_header('Import mula sa SF1');
advisory_nav($section, 'advisory_students.php');
if ($fileError !== '') { echo '<div class="flash flash-err">' . h($fileError) . '</div>'; }
if (!$preview) {
    ?>
    <form method="post" enctype="multipart/form-data" class="card">
      <h2><?= icon('upload') ?> Import ng learners mula sa SF1 (Excel)</h2>
      <p class="muted">I-upload ang SF1 na na-download mula sa LIS (.xlsx) o isang CSV. Kusang hahanapin ang hanay ng header (LRN, NAME, Sex, Birth Date, atbp.).
        Makikita mo muna ang preview bago mailagay ang kahit ano.</p>
      <?= csrf_field() ?><input type="hidden" name="section" value="<?= $sid ?>"><input type="hidden" name="action" value="upload">
      <p class="actions"><input type="file" name="file" accept=".xlsx,.csv" required>
        <button class="btn"><?= icon('upload') ?> Basahin ang file</button><a class="btn btn-light" href="advisory_students.php?section=<?= $sid ?>">Bumalik</a></p>
      <p class="muted small">Kung .xls (lumang Excel) ang file, buksan sa Excel at i-save bilang .xlsx. Ang mga learner na naka-enrol na ngayong school year ay lalaktawan; walang mabubura o mapapalitan.</p>
    </form>
    <?php
} else {
    $seen = [];
    $ok = 0;
    $bad = 0;
    $out = '';
    foreach ($preview['rows'] as $r) {
        [$clean, $existing, $err] = sf1_check($r['d'], $schoolId, $section['school_year'], $seen);
        $err ? $bad++ : $ok++;
        $out .= '<tr' . ($err ? ' style="background:#fef2f2"' : '') . '><td class="num">' . (int)$r['row'] . '</td><td>' . h($clean['lrn']) . '</td><td>' . h($clean['last_name'] . ', ' . $clean['first_name'] . ' ' . $clean['middle_name']) . '</td><td>' . h($clean['sex']) . '</td><td>' . h(fmt_date($clean['birthdate'])) . '</td><td>'
            . ($err ? '<span class="tag tag-err">Lalaktawan</span> <span class="small">' . h(implode(' ', $err)) . '</span>' : '<span class="tag tag-ok">' . ($existing ? 'Dating learner, ie-enrol' : 'Bago') . '</span>') . '</td></tr>';
    }
    echo '<div class="card"><h2>Preview: ' . h($preview['file']) . '</h2><p class="muted">Nakita ang header sa hanay ' . (int)$preview['header'] . '. Mga column na nabasa: ' . h(implode(', ', array_map(fn($c) => $c === 'fullname' ? 'name' : $c, $preview['cols']))) . '.</p>'
        . '<p><span class="tag tag-ok">' . $ok . ' ang ilalagay</span> <span class="tag ' . ($bad ? 'tag-err' : 'tag-ok') . '">' . $bad . ' ang lalaktawan</span></p>'
        . '<form method="post" class="actions">' . csrf_field() . '<input type="hidden" name="section" value="' . $sid . '">'
        . ($ok ? '<button class="btn" name="action" value="confirm">' . icon('check') . ' Ilagay ang ' . $ok . ' na learner</button>' : '')
        . '<button class="btn btn-light" name="action" value="cancel">Kanselahin / pumili ng ibang file</button></form></div>';
    echo '<div class="table-wrap"><table><tr><th class="num">Hanay</th><th>LRN</th><th>Pangalan</th><th>Sex</th><th>Birth date</th><th>Resulta</th></tr>' . $out . '</table></div>';
}
page_footer();
