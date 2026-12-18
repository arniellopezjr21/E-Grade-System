<?php
/**
 * Paghahanap sa buong system: mga learner, section at klase NA MAY KARAPATAN ang user.
 * Parehong patakaran ng ibang page: sections_for_user() para sa mga section at learner nito; sariling klase lang ng teacher (lahat para sa SuperAdmin).
 */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/sf.php';
$u = require_login();
$term = get_str('q', 60);
$like = '%' . addcslashes($term, '%_\\') . '%';
$ok = mb_strlen($term) >= 2;
$secHits = $clsHits = $stuHits = $lrnHits = [];
$limit = 25;

if ($ok) {
    // Mga section na hawak ng user
    $mySections = user_has_k12($u) ? sections_for_user($u) : [];
    $secIds = array_map(fn($s) => (int)$s['id'], $mySections);
    $secById = array_column($mySections, null, 'id');
    foreach ($mySections as $s) {
        if (mb_stripos(section_title($s) . ' ' . $s['school_year'] . ' ' . ($s['adviser_name'] ?? ''), $term) !== false) { $secHits[] = $s; }
    }
    $secHits = array_slice($secHits, 0, $limit);

    // Mga klase: lahat para sa SuperAdmin, sarili lang para sa iba
    $sql = 'SELECT c.id, c.subject, c.grade_level, c.section_label, c.school_year, c.section_id, s.name AS school_name, t.full_name AS teacher_name, se.name AS section_name
            FROM classes c JOIN schools s ON s.id = c.school_id JOIN users t ON t.id = c.teacher_id LEFT JOIN sections se ON se.id = c.section_id
            WHERE (c.subject LIKE ? OR c.learning_area LIKE ? OR c.section_label LIKE ? OR se.name LIKE ?)';
    $p = [$like, $like, $like, $like];
    if (!is_admin($u)) { $sql .= ' AND c.teacher_id = ?'; $p[] = (int)$u['id']; }
    $clsHits = q($sql . ' ORDER BY c.school_year DESC, c.subject LIMIT ' . $limit, $p)->fetchAll();

    // Mga learner na naka-enrol sa mga section na hawak ng user
    if ($secIds) {
        $stuHits = q("SELECT st.id, st.lrn, st.last_name, st.first_name, st.middle_name, e.section_id, e.status
                      FROM enrolments e JOIN students st ON st.id = e.student_id
                      WHERE e.section_id IN (" . in_marks($secIds) . ") AND (st.last_name LIKE ? OR st.first_name LIKE ? OR st.lrn LIKE ? OR CONCAT(st.last_name, ', ', st.first_name) LIKE ? OR CONCAT(st.first_name, ' ', st.last_name) LIKE ?)
                      ORDER BY st.last_name, st.first_name LIMIT $limit", [...$secIds, $like, $like, $like, $like, $like])->fetchAll();
    }
    // Mga mag-aaral sa sariling class record na wala sa mga section sa itaas (hal. College, o subject teacher na hindi adviser)
    $sql = "SELECT l.id, l.last_name, l.first_name, c.id AS class_id, c.subject, c.school_year
            FROM learners l JOIN classes c ON c.id = l.class_id
            WHERE (l.last_name LIKE ? OR l.first_name LIKE ? OR CONCAT(l.last_name, ', ', l.first_name) LIKE ? OR CONCAT(l.first_name, ' ', l.last_name) LIKE ?)";
    $p = [$like, $like, $like, $like];
    if (!is_admin($u)) { $sql .= ' AND c.teacher_id = ?'; $p[] = (int)$u['id']; }
    if ($secIds) { $sql .= ' AND (c.section_id IS NULL OR c.section_id NOT IN (' . in_marks($secIds) . '))'; array_push($p, ...$secIds); }
    $lrnHits = q($sql . ' ORDER BY l.last_name, l.first_name LIMIT ' . $limit, $p)->fetchAll();
}
$total = count($secHits) + count($clsHits) + count($stuHits) + count($lrnHits);

page_header('Maghanap');
page_hero('Maghanap', 'Mga learner, section at klase na hawak mo. Pangalan, LRN, section o subject ang puwedeng i-type.', '', [], 'Paghahanap', true);
echo '<form method="get" class="card" role="search"><div class="row"><label style="flex:3 1 240px">Hanapin<input type="search" name="q" value="' . h($term) . '" maxlength="60" placeholder="hal. Dela Cruz, 900001000001, Rizal, Mathematics" autofocus></label>'
    . '<div class="fit"><button class="btn">' . icon('search') . ' Hanapin</button></div></div></form>';
if (!$ok) {
    if ($term !== '') { echo '<div class="flash flash-warn">Mag-type ng kahit 2 letra o numero.</div>'; }
    empty_state('search', 'Ano ang hinahanap mo?', 'I-type ang pangalan o LRN ng learner, pangalan ng section, o subject.');
} elseif ($total === 0) {
    empty_state('search', 'Walang nakita para sa "' . $term . '"', 'Subukan ang ibang baybay, o apelyido lang. Ang nakikita mo rito ay ang mga section at klase lang na hawak mo.',
        '<a class="btn" href="classes.php">Mga Klase</a>' . (user_has_k12($u) ? '<a class="btn btn-light" href="advisory.php?list=1">Mga Advisory</a>' : ''));
} else {
    if ($stuHits || $lrnHits) {
        echo '<h2>' . icon('user') . ' Mga learner</h2><div class="table-wrap" style="margin-bottom:1.25rem"><table><tr><th>Pangalan</th><th>LRN</th><th>Nasaan</th><th></th></tr>';
        foreach ($stuHits as $r) {
            $sec = $secById[(int)$r['section_id']];
            echo '<tr><td><strong>' . h($r['last_name'] . ', ' . $r['first_name'] . ($r['middle_name'] !== '' && $r['middle_name'] !== null ? ', ' . $r['middle_name'] : '')) . '</strong></td><td>' . h($r['lrn']) . '</td><td>' . h(section_title($sec)) . ' · SY ' . h($sec['school_year']) . '</td>'
                . '<td class="actions"><a class="btn btn-light btn-sm" href="learner_record.php?section=' . (int)$r['section_id'] . '&amp;student=' . (int)$r['id'] . '">Record</a> <a class="btn btn-light btn-sm" href="advisory_students.php?section=' . (int)$r['section_id'] . '">Section</a></td></tr>';
        }
        foreach ($lrnHits as $r) {
            echo '<tr><td><strong>' . h($r['last_name'] . ', ' . $r['first_name']) . '</strong></td><td></td><td>' . h($r['subject']) . ' · SY ' . h($r['school_year']) . '</td>'
                . '<td class="actions"><a class="btn btn-light btn-sm" href="class.php?id=' . (int)$r['class_id'] . '&amp;view=learners">Klase</a></td></tr>';
        }
        echo '</table></div>';
    }
    if ($secHits) {
        echo '<h2>' . icon('users') . ' Mga section</h2><div class="table-wrap" style="margin-bottom:1.25rem"><table><tr><th>Section</th><th>School year</th><th>Adviser</th><th></th></tr>';
        foreach ($secHits as $s) {
            echo '<tr><td><strong>' . h(section_title($s)) . '</strong>' . (is_admin($u) ? '<div class="muted small">' . h($s['school_name']) . '</div>' : '') . '</td><td>' . h($s['school_year']) . '</td><td>' . h($s['adviser_name'] ?? 'wala pa') . '</td>'
                . '<td class="actions"><a class="btn btn-light btn-sm" href="advisory_students.php?section=' . (int)$s['id'] . '">Buksan</a> <a class="btn btn-light btn-sm" href="school_forms.php?section=' . (int)$s['id'] . '">School Forms</a></td></tr>';
        }
        echo '</table></div>';
    }
    if ($clsHits) {
        echo '<h2>' . icon('book') . ' Mga klase</h2><div class="table-wrap"><table><tr><th>Subject</th><th>Grade at Section</th><th>School year</th><th>Teacher</th><th></th></tr>';
        foreach ($clsHits as $r) {
            echo '<tr><td><strong>' . h($r['subject']) . '</strong></td><td>' . h(trim(grade_label($r['grade_level']) . ' ' . ($r['section_name'] ?? $r['section_label']))) . '</td><td>' . h($r['school_year']) . '</td><td>' . h($r['teacher_name']) . (is_admin($u) ? '<div class="muted small">' . h($r['school_name']) . '</div>' : '') . '</td>'
                . '<td class="actions"><a class="btn btn-light btn-sm" href="class.php?id=' . (int)$r['id'] . '">Buksan</a></td></tr>';
        }
        echo '</table></div>';
    }
    if (max(count($secHits), count($clsHits), count($stuHits), count($lrnHits)) >= $limit) { echo '<p class="muted small" style="margin-top:.8rem">Ang unang ' . $limit . ' lang kada uri ang ipinapakita. Dagdagan ang tina-type para lumiit ang listahan.</p>'; }
}
page_footer();
