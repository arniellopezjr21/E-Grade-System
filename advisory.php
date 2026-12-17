<?php
/** Aking Advisory: mga section na hawak ng user (adviser), o lahat ng section ng paaralan (School Head, SuperAdmin). */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/sf.php';
$u = require_login();
if (!user_has_k12($u)) {
    abort(403, 'Para lang sa mga K-12 na paaralan ang Advisory.');
}
$rows = sections_for_user($u);
if (count($rows) === 1 && !is_admin($u) && !is_school_head($u)) {
    redirect('advisory_students.php?section=' . (int)$rows[0]['id']);
}
$title = is_admin($u) || is_school_head($u) ? 'Mga Advisory' : 'Aking Advisory';
page_header($title);
echo '<h1>' . h($title) . '</h1>';
if (!$rows) {
    echo '<div class="card empty">' . (is_admin($u) || is_school_head($u)
        ? 'Wala pang section. Gumawa muna sa <a href="sections.php">Mga Section</a>.'
        : 'Wala ka pang advisory section. Ang SuperAdmin o School Head ang nagtatalaga ng adviser.') . '</div>';
} else {
    echo '<div class="grid">';
    foreach ($rows as $r) {
        echo '<div class="card"><h2>' . h(section_title($r)) . '</h2><p class="muted small">SY ' . h($r['school_year']) . (is_admin($u) ? ' · ' . h($r['school_name']) : '')
            . '<br>Adviser: ' . h($r['adviser_name'] ?? 'wala pa') . '<br>' . (int)$r['learner_count'] . ' na mag-aaral</p>'
            . '<div class="actions"><a class="btn" href="advisory_students.php?section=' . (int)$r['id'] . '">Buksan</a>'
            . '<a class="btn btn-light" href="advisory_attendance.php?section=' . (int)$r['id'] . '">Attendance</a></div></div>';
    }
    echo '</div>';
}
page_footer();
