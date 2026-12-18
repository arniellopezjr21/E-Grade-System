<?php
/** Class record ng isang subject class. Ang bawat tab ay nasa inc/views/. */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/sf.php';
require __DIR__ . '/inc/class_lib.php';
require __DIR__ . '/inc/trash.php';

$class = load_class_for_user((int)($_GET['id'] ?? $_POST['id'] ?? 0));
$u = current_user();
$cid = (int)$class['id'];
$isK12 = $class['school_level'] === 'k12';
$schoolSet = grading_settings($class['school_level'], $class['school_settings']);
$set = class_grading($schoolSet, $class['weights'] ?? null);   // bigat ng subject kung mayroon; kung wala, ang sa paaralan
$locked = (int)($class['locked'] ?? 0) === 1;
$views = ['learners' => 'Mga Mag-aaral', 'items' => 'Mga Gawain', 'scores' => 'Mga Iskor', 'grades' => 'Mga Marka', 'settings' => 'Ayos at Ulat'];
if ($isK12) {
    $views['link'] = 'Section at Learning Area';
}
$view = get_str('view') ?: 'learners';
if (!isset($views[$view])) {
    $view = 'learners';
}
$errors = [];
$back = fn(string $v, string $extra = '') => redirect('class.php?id=' . $cid . '&view=' . $v . $extra);

if (is_post()) {
    require_post_csrf();
    $action = post_str('action');
    // Autosave ng mga iskor: parehong pagsusuri (CSRF, may-ari ng klase, lock), JSON lang ang sagot
    $ajax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';
    $json = function (int $code, array $data): void { http_response_code($code); header('Content-Type: application/json; charset=utf-8'); echo json_encode($data, JSON_UNESCAPED_UNICODE); exit; };
    if ($locked && $action !== 'toggle_lock') {
        if ($ajax) { $json(423, ['error' => 'Naka-lock ang class record. I-unlock muna sa tab na "Ayos at Ulat".']); }
        // Naka-lock: walang anumang pagbabago hangga't hindi ina-unlock (sinusuri sa server, hindi lang itinatago ang button)
        flash('Naka-lock ang class record na ito. I-unlock muna sa tab na "Ayos at Ulat" bago mag-edit.', 'err');
        $back('settings');
    }
    if ($action === 'toggle_lock') {
        q('UPDATE classes SET locked = ? WHERE id = ?', [$locked ? 0 : 1, $cid]);
        flash($locked ? 'Na-unlock ang class record. Puwede na ulit mag-edit.' : 'Na-lock ang class record. Hindi na mababago ang mga iskor at marka hangga\'t hindi ina-unlock.');
        $back('settings');
    } elseif ($action === 'save_settings') {
        $view = 'settings';
        $w = null;
        if (post_str('weights_mode') === 'custom') {
            $w = [];
            foreach (COMPONENTS as $c) {
                $v = post_str('w_' . $c);
                if (!is_numeric($v) || $v < 0 || $v > 100) { $errors['weights'] = 'Numero mula 0 hanggang 100 ang bawat bigat.'; }
                $w[$c] = round((float)$v, 2);
            }
            if (!$errors && abs(array_sum($w) - 100) > 0.01) { $errors['weights'] = 'Dapat 100% ang kabuuan ng tatlong bigat. Ngayon ay ' . array_sum($w) . '%.'; }
        }
        $sigs = [];
        $roles = (array)($_POST['sig_role'] ?? []);
        $names = (array)($_POST['sig_name'] ?? []);
        for ($i = 0; $i < 3; $i++) {
            $role = in_array($roles[$i] ?? '', ['Prepared by', 'Checked by', 'Approved by'], true) ? $roles[$i] : 'Prepared by';
            $name = mb_substr(trim((string)($names[$i] ?? '')), 0, 150);
            if ($name !== '') { $sigs[] = [$role, $name]; }
        }
        if (!$errors) {
            q('UPDATE classes SET weights = ?, subject_teacher = ?, signatories = ? WHERE id = ?',
                [$w ? json_encode($w) : null, post_str('subject_teacher', 150), $sigs ? json_encode($sigs, JSON_UNESCAPED_UNICODE) : null, $cid]);
            flash('Na-save ang ayos ng class record.');
            $back('settings');
        }
    } elseif ($action === 'save_override' || $action === 'clear_override') {
        $lid = (int)($_POST['learner_id'] ?? 0);
        $term = (int)($_POST['term'] ?? 0);
        $ok = isset($set['terms'][$term]) && q('SELECT 1 FROM learners WHERE id = ? AND class_id = ?', [$lid, $cid])->fetch();
        if (!$ok) {
            flash('Hindi makita ang mag-aaral o term na iyan sa klaseng ito.', 'err');
        } elseif ($action === 'clear_override') {
            q('DELETE FROM grade_overrides WHERE class_id = ? AND learner_id = ? AND term = ?', [$cid, $lid, $term]);
            flash('Ibinalik sa auto-calculation ang marka.');
        } else {
            $g = post_str('grade');
            if (!ctype_digit($g) || (int)$g < 60 || (int)$g > 100) {
                flash('Hindi na-save: buong numero mula 60 hanggang 100 ang manual na marka.', 'err');
            } else {
                q('INSERT INTO grade_overrides (class_id, learner_id, term, grade, set_by) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE grade = VALUES(grade), set_by = VALUES(set_by), set_at = NOW()', [$cid, $lid, $term, (int)$g, $u['id']]);
                flash('Na-save ang manual na marka. May markang "manual" ito hangga\'t hindi ibinabalik sa auto.');
            }
        }
        $back('grades');
    } elseif ($action === 'import_scores') {
        require __DIR__ . '/inc/xlsx_read.php';
        $term = (int)($_POST['term'] ?? 1);
        $f = $_FILES['file'] ?? null;
        if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || $f['size'] > 5000000) {
            flash('Walang napiling file, o lampas ito sa 5 MB.', 'err');
            $back('scores', '&term=' . $term);
        }
        $rows = sheet_read($f['tmp_name'], (string)$f['name']);
        if (is_string($rows)) { flash($rows, 'err'); $back('scores', '&term=' . $term); }
        $rows = array_values($rows);
        $items = q('SELECT id, title, max_score FROM items WHERE class_id = ?', [$cid])->fetchAll(PDO::FETCH_UNIQUE);
        $learnerIds = array_flip(q('SELECT id FROM learners WHERE class_id = ?', [$cid])->fetchAll(PDO::FETCH_COLUMN));
        // Hanapin ang hanay ng header: ang may mga "[#id]" ng gawain
        $cols = [];
        $head = -1;
        foreach ($rows as $ri => $r) {
            foreach ($r as $ci => $v) {
                if (preg_match('/\[#(\d+)\]/', $v, $m) && isset($items[(int)$m[1]])) { $cols[$ci] = (int)$m[1]; }
            }
            if ($cols) { $head = $ri; break; }
        }
        if (!$cols) {
            flash('Hindi makita ang mga column ng gawain. Gamitin ang template na na-download mula rito at huwag baguhin ang unang hanay.', 'err');
            $back('scores', '&term=' . $term);
        }
        $saved = 0; $bad = []; $skip = 0;
        db()->beginTransaction();
        foreach (array_slice($rows, $head + 1) as $r) {
            $lid = (int)($r[0] ?? 0);
            if (!isset($learnerIds[$lid])) { if (trim(implode('', $r)) !== '') { $skip++; } continue; }
            foreach ($cols as $ci => $iid) {
                $val = trim((string)($r[$ci] ?? ''));
                if ($val === '') { continue; }   // blangko = walang babaguhin; hindi binubura ang dati nang iskor
                if (!is_numeric($val) || $val < 0 || $val > (float)$items[$iid]['max_score']) { $bad[] = $items[$iid]['title'] . ' (' . $val . ')'; continue; }
                q('INSERT INTO scores (item_id, learner_id, score) VALUES (?,?,?) ON DUPLICATE KEY UPDATE score = VALUES(score)', [$iid, $lid, $val]);
                $saved++;
            }
        }
        db()->commit();
        if ($ajax) {
            if (!is_array($payload)) { $json(400, ['error' => 'Walang natanggap na iskor.']); }
            $tp = class_progress([$cid])[$cid]['terms'][$term] ?? ['filled' => 0, 'cells' => 0, 'pct' => 0];
            $json(200, ['saved' => $saved, 'bad' => $badKeys, 'pct' => $tp['pct'], 'filled' => $tp['filled'], 'cells' => $tp['cells']]);
        }
        if ($bad) { flash('Hindi na-save ang ' . count($bad) . ' iskor dahil lampas sa pinakamataas o hindi numero: ' . implode(', ', array_slice($bad, 0, 8)), 'err'); }
        if ($skip) { flash($skip . ' na hanay ang nilaktawan dahil hindi tugma ang ID ng mag-aaral.', 'err'); }
        flash($saved . ' na iskor ang na-save mula sa file. Hindi ginalaw ang mga blangkong cell.');
        $back('scores', '&term=' . $term);
    } elseif ($action === 'add_learner') {
        $view = 'learners';
        $ln = post_str('last_name', 80);
        $fn = post_str('first_name', 80);
        $sex = post_str('sex') === 'F' ? 'F' : 'M';
        if ($ln === '') { $errors['last_name'] = 'Ilagay ang apelyido.'; }
        if ($fn === '') { $errors['first_name'] = 'Ilagay ang pangalan.'; }
        if (!$errors) {
            q('INSERT INTO learners (class_id, last_name, first_name, middle_name, sex) VALUES (?,?,?,?,?)', [$cid, $ln, $fn, post_str('middle_name', 80), $sex]);
            flash('Naidagdag si ' . $ln . ', ' . $fn . '.');
            $back('learners');
        }
    } elseif ($action === 'bulk_learners') {
        $view = 'learners';
        $n = 0;
        $bad = [];
        foreach (preg_split('/\r?\n/', (string)($_POST['bulk'] ?? '')) as $i => $line) {
            $line = trim($line);
            if ($line === '') { continue; }
            $p = array_map('trim', preg_split('/\t|,/', $line));
            if (count($p) < 2 || $p[0] === '' || $p[1] === '') { $bad[] = $i + 1; continue; }
            $sex = strtoupper(substr($p[3] ?? ($p[2] ?? ''), 0, 1)) === 'F' ? 'F' : 'M';
            $mid = isset($p[3]) ? $p[2] : (in_array(strtoupper($p[2] ?? ''), ['M', 'F', 'MALE', 'FEMALE'], true) ? '' : ($p[2] ?? ''));
            q('INSERT INTO learners (class_id, last_name, first_name, middle_name, sex) VALUES (?,?,?,?,?)', [$cid, mb_substr($p[0], 0, 80), mb_substr($p[1], 0, 80), mb_substr($mid, 0, 80), $sex]);
            $n++;
        }
        if ($bad) { $errors['bulk'] = 'Hindi nabasa ang linya ' . implode(', ', $bad) . '. Ganito dapat: Apelyido, Pangalan, Gitnang pangalan, M o F.'; }
        if ($n) { flash($n . ' na mag-aaral ang naidagdag.'); }
        if (!$errors) { $back('learners'); }
    } elseif ($action === 'delete_learner') {
        trash_class_learner($class, (int)($_POST['learner_id'] ?? 0));   // kinokopya muna sa Recycle Bin
        flash('Inalis ang mag-aaral at ang mga iskor niya sa klaseng ito. Nasa Recycle Bin ito kung kailangang ibalik.');
        $back('learners');
    } elseif ($action === 'add_item') {
        $view = 'items';
        $term = (int)($_POST['term'] ?? 0);
        $comp = post_str('component');
        $title = post_str('title', 100);
        $max = post_str('max_score');
        $date = valid_date(post_str('item_date'));
        if (!isset($set['terms'][$term])) { $errors['term'] = 'Pumili ng term.'; }
        if (!isset($set['components'][$comp])) { $errors['component'] = 'Pumili ng uri.'; }
        if ($title === '') { $errors['title'] = 'Ilagay ang pamagat.'; }
        if (!is_numeric($max) || $max <= 0 || $max > 1000) { $errors['max_score'] = 'Numero mula 1 hanggang 1000.'; }
        if (post_str('item_date') !== '' && !$date) { $errors['item_date'] = 'Hindi wastong petsa.'; }
        if (!$errors) {
            q('INSERT INTO items (class_id, term, component, title, max_score, item_date) VALUES (?,?,?,?,?,?)', [$cid, $term, $comp, $title, $max, $date]);
            flash('Naidagdag ang gawain.');
            $back('items', '&term=' . $term);
        }
    } elseif ($action === 'delete_item') {
        q('DELETE FROM items WHERE id = ? AND class_id = ?', [(int)($_POST['item_id'] ?? 0), $cid]);
        flash('Binura ang gawain at ang mga iskor nito.');
        $back('items');
    } elseif ($action === 'save_scores') {
        $view = 'scores';
        $term = (int)($_POST['term'] ?? 1);
        $payload = json_decode((string)($_POST['payload'] ?? ''), true);
        $items = q('SELECT id, title, max_score FROM items WHERE class_id = ?', [$cid])->fetchAll(PDO::FETCH_UNIQUE);
        $learnerIds = array_flip(q('SELECT id FROM learners WHERE class_id = ?', [$cid])->fetchAll(PDO::FETCH_COLUMN));
        $saved = 0;
        $bad = [];
        $badKeys = [];
        if (is_array($payload)) {
            db()->beginTransaction();
            foreach ($payload as $key => $val) {
                [$iid, $lid] = array_map('intval', explode(':', (string)$key) + [0, 0]);
                if (!isset($items[$iid], $learnerIds[$lid])) { continue; }
                $val = trim((string)$val);
                if ($val === '') {
                    q('DELETE FROM scores WHERE item_id = ? AND learner_id = ?', [$iid, $lid]);
                    $saved++;
                } elseif (!is_numeric($val) || $val < 0 || $val > (float)$items[$iid]['max_score']) {
                    $bad[] = $items[$iid]['title'] . ' (' . $val . ')';
                    $badKeys[] = $iid . ':' . $lid;
                } else {
                    q('INSERT INTO scores (item_id, learner_id, score) VALUES (?,?,?) ON DUPLICATE KEY UPDATE score = VALUES(score)', [$iid, $lid, $val]);
                    $saved++;
                }
            }
            db()->commit();
        }
        if ($ajax) {
            if (!is_array($payload)) { $json(400, ['error' => 'Walang natanggap na iskor.']); }
            $tp = class_progress([$cid])[$cid]['terms'][$term] ?? ['filled' => 0, 'cells' => 0, 'pct' => 0];
            $json(200, ['saved' => $saved, 'bad' => $badKeys, 'pct' => $tp['pct'], 'filled' => $tp['filled'], 'cells' => $tp['cells']]);
        }
        if ($bad) { flash('Hindi na-save ang ' . count($bad) . ' iskor dahil lampas sa pinakamataas o hindi numero: ' . implode(', ', array_slice($bad, 0, 8)), 'err'); }
        flash($saved . ' na iskor ang na-save.');
        $back('scores', '&term=' . $term);
    } elseif ($action === 'save_link' && $isK12) {
        $view = 'link';
        $sectionId = (int)($_POST['section_id'] ?? 0);
        $area = post_str('learning_area', 80);
        $sec = $sectionId ? q('SELECT * FROM sections WHERE id = ? AND school_id = ? AND school_year = ?', [$sectionId, $class['school_id'], $class['school_year']])->fetch() : null;
        if ($sectionId && !$sec) { $errors['section_id'] = 'Hindi makita ang section sa paaralan at school year na ito.'; }
        $grade = $sec['grade_level'] ?? $class['grade_level'];
        if ($area !== '' && !is_shs($grade) && !in_array($area, learning_area_options($grade), true)) { $errors['learning_area'] = 'Pumili mula sa listahan.'; }
        if ($sec && $area === '') { $errors['learning_area'] = 'Pumili ng learning area para lumabas ang marka sa SF9 at SF10.'; }
        if (!$errors && $sec && $area !== '' && q('SELECT 1 FROM classes WHERE section_id = ? AND learning_area = ? AND id <> ?' . ($class['semester'] ? ' AND (semester IS NULL OR semester = ' . (int)$class['semester'] . ')' : ''), [$sectionId, $area, $cid])->fetch()) {
            $errors['learning_area'] = 'May ibang klase nang naka-link sa section na ito para sa learning area na iyan.';
        }
        if (!$errors) {
            if ($sec) {
                q('UPDATE classes SET section_id = ?, learning_area = ?, grade_level = ?, section_label = ? WHERE id = ?', [$sectionId, $area, $sec['grade_level'], $sec['name'], $cid]);
                [$added, $linked] = sync_class_with_section($cid, $sectionId);
                flash('Na-link sa ' . section_title($sec) . '. ' . $added . ' ang nadagdag na mag-aaral, ' . $linked . ' ang naikabit sa dati nang pangalan.');
            } else {
                q('UPDATE classes SET section_id = NULL, learning_area = ? WHERE id = ?', [$area, $cid]);
                flash('Na-save. Hindi naka-link sa section ang klase.');
            }
            $back('link');
        }
    } elseif ($action === 'delete_class') {
        trash_class($class);
        flash('Binura ang klase. Nasa Recycle Bin ito kung kailangang ibalik.');
        redirect('classes.php');
    }
}

if ($view === 'scores' && isset($_GET['template'])) {
    // Template ng mga iskor: unang column ang ID ng mag-aaral, may "[#id]" ang bawat gawain para maitugma sa pag-upload
    require_once __DIR__ . '/inc/xlsx.php';
    $term = (int)($_GET['term'] ?? 1);
    $rec = class_record($class, $set);
    $its = array_values(array_filter($rec['items'], fn($i) => (int)$i['term'] === $term));
    $head = ['ID (huwag baguhin)', 'Mag-aaral'];
    foreach ($its as $it) { $head[] = '[#' . (int)$it['id'] . '] ' . strtoupper($it['component'] === 'ex' ? 'QA' : $it['component']) . ' ' . $it['title'] . ' /' . rtrim(rtrim($it['max_score'], '0'), '.'); }
    $out = [array_map(fn($v) => '<b>' . xt($v) . '</b>', $head)];
    foreach ($rec['learners'] as $l) {
        $row = [(int)$l['id'], xt($l['last_name'] . ', ' . $l['first_name'])];
        foreach ($its as $it) { $v = $rec['scores'][(int)$l['id']][(int)$it['id']] ?? ''; $row[] = $v === '' ? '' : (float)$v; }
        $out[] = $row;
    }
    $x = Shuchkin\SimpleXLSXGen::fromArray($out, 'Iskor');
    $x->setColWidth(1, 16)->setColWidth(2, 34);
    $x->downloadAs(preg_replace('/[^A-Za-z0-9._-]+/', '_', 'iskor_' . $class['subject'] . '_term' . $term . '.xlsx'));
    exit;
}

page_header($class['subject'], ['wide' => in_array($view, ['scores', 'grades'], true)]);
$crumbSec = $class['section_id'] ? load_section((int)$class['section_id']) : null;
$crumbSecMine = $crumbSec && section_role($crumbSec, $u);
breadcrumb([[$class['school_name'], 'classes.php'],
    [$crumbSec ? section_title($crumbSec) : trim(grade_label($class['grade_level']) . ' ' . $class['section_label']), $crumbSecMine ? 'advisory_subjects.php?section=' . (int)$class['section_id'] : null],
    [$class['subject'], 'class.php?id=' . $cid],
    [in_array($view, ['scores'], true) ? ($set['terms'][(int)($_GET['term'] ?? 1)] ?? reset($set['terms'])) : ($views[$view] ?? ''), null]]);
echo '<div class="head-row"><div><h1>' . h($class['subject']) . '</h1><p class="muted" style="margin:0">'
    . h(trim(grade_label($class['grade_level']) . ' ' . $class['section_label'])) . ' · SY ' . h($class['school_year'])
    . ($class['semester'] ? ' · Sem ' . (int)$class['semester'] : '') . ' · ' . h($class['subject_teacher'] !== '' ? $class['subject_teacher'] : $class['teacher_name']) . ' · ' . h($class['school_name'])
    . '<br><span class="tag tag-gold">' . h(weights_label($set)) . '</span> '
    . ($locked ? '<span class="tag tag-err">' . icon('lock') . ' Naka-lock</span>' : '<span class="tag tag-ok">Bukas sa pag-edit</span>') . '</p></div>'
    . '<a class="btn btn-light" href="' . ($class['section_id'] && section_role(load_section((int)$class['section_id']), $u) ? 'advisory_subjects.php?section=' . (int)$class['section_id'] : 'classes.php') . '">&larr; ' . ($class['section_id'] && section_role(load_section((int)$class['section_id']), $u) ? 'Subjects ng section' : 'Mga Klase') . '</a></div>';
$tabLinks = [];
foreach ($views as $k => $label) {
    $tabLinks['class.php?id=' . $cid . '&view=' . $k] = $label;
}
tabs($tabLinks, 'class.php?id=' . $cid . '&view=' . $view);
if (in_array($view, ['items', 'scores', 'grades'], true) && !q('SELECT 1 FROM learners WHERE class_id = ? LIMIT 1', [$cid])->fetch()) {
    // Hindi mabubuksan ang class record hangga't walang learner
    empty_state('users', 'Wala pang learner sa class record na ito', $class['section_id'] ? 'Magdagdag muna ng learners sa section. Kusang mapupunta sila rito.' : 'Magdagdag muna ng mga mag-aaral sa tab na "Mga Mag-aaral".', $class['section_id'] ? '<a class="btn" href="advisory_students.php?section=' . (int)$class['section_id'] . '">Learners ng section</a>' : '<a class="btn" href="class.php?id=' . $cid . '&view=learners">Mga Mag-aaral</a>');
    page_footer();
    exit;
}
require __DIR__ . '/inc/views/' . $view . '.php';
page_footer();
