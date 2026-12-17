<?php
/** Class record ng isang subject class. Ang bawat tab ay nasa inc/views/. */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/sf.php';

$class = load_class_for_user((int)($_GET['id'] ?? $_POST['id'] ?? 0));
$u = current_user();
$cid = (int)$class['id'];
$isK12 = $class['school_level'] === 'k12';
$set = grading_settings($class['school_level'], $class['school_settings']);
$views = ['learners' => 'Mga Mag-aaral', 'items' => 'Mga Gawain', 'scores' => 'Mga Iskor', 'grades' => 'Mga Marka'];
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
    if ($action === 'add_learner') {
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
        q('DELETE FROM learners WHERE id = ? AND class_id = ?', [(int)($_POST['learner_id'] ?? 0), $cid]);
        flash('Inalis ang mag-aaral at ang mga iskor niya sa klaseng ito.');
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
                } else {
                    q('INSERT INTO scores (item_id, learner_id, score) VALUES (?,?,?) ON DUPLICATE KEY UPDATE score = VALUES(score)', [$iid, $lid, $val]);
                    $saved++;
                }
            }
            db()->commit();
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
        q('DELETE FROM classes WHERE id = ?', [$cid]);
        flash('Binura ang klase.');
        redirect('classes.php');
    }
}

page_header($class['subject'], ['wide' => in_array($view, ['scores', 'grades'], true)]);
echo '<div class="head-row"><div><h1>' . h($class['subject']) . '</h1><p class="muted" style="margin:0">'
    . h(trim(grade_label($class['grade_level']) . ' ' . $class['section_label'])) . ' · SY ' . h($class['school_year'])
    . ($class['semester'] ? ' · Sem ' . (int)$class['semester'] : '') . ' · ' . h($class['teacher_name']) . ' · ' . h($class['school_name']) . '</p></div>'
    . '<a class="btn btn-light" href="classes.php">&larr; Mga Klase</a></div>';
$tabLinks = [];
foreach ($views as $k => $label) {
    $tabLinks['class.php?id=' . $cid . '&view=' . $k] = $label;
}
tabs($tabLinks, 'class.php?id=' . $cid . '&view=' . $view);
require __DIR__ . '/inc/views/' . $view . '.php';
page_footer();
