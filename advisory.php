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
$canManage = is_admin($u) || is_school_head($u);
$tot = array_sum(array_map(fn($r) => (int)$r['learner_count'], $rows));
hero('School Year ' . ($rows[0]['school_year'] ?? default_sy()), $title, $canManage ? 'Lahat ng section ng paaralan. Buksan ang isang section para sa mga mag-aaral, subject at class record.' : 'Mga section na hawak mo bilang adviser.',
    $canManage ? '<a class="btn btn-hero" href="sections.php?add=1">' . icon('plus') . 'Bagong Section</a>' : '',
    [['Mga section', count($rows), 'slate'], ['Mga mag-aaral', $tot, 'green']], true);
if (!$rows) {
    empty_state('Wala pang section', $canManage ? 'Gumawa muna ng section, saka idagdag ang mga mag-aaral at subject.' : 'Wala ka pang advisory section. Ang SuperAdmin o School Head ang nagtatalaga ng adviser.',
        $canManage ? '<a class="btn" href="sections.php?add=1">' . icon('plus') . 'Gumawa ng Section</a>' : '', 'users');
} else {
    echo '<div class="grid">';
    foreach ($rows as $r) {
        $id = (int)$r['id'];
        echo '<div class="card"><h2>' . h(section_title($r)) . '</h2><p class="muted small">SY ' . h($r['school_year']) . (is_admin($u) ? ' · ' . h($r['school_name']) : '')
            . '<br>Adviser: ' . h($r['adviser_name'] ?? 'wala pa') . '</p><p><span class="tag tag-ok">' . (int)$r['learner_count'] . ' na mag-aaral</span></p>'
            . '<div class="card-foot"><a class="btn btn-sm" href="advisory_students.php?section=' . $id . '">Dashboard ' . icon('arrow') . '</a>'
            . '<a class="btn btn-light btn-sm" href="advisory_attendance.php?section=' . $id . '">Attendance</a>'
            . '<a class="btn btn-light btn-sm push" href="school_forms.php?section=' . $id . '">School Forms</a></div></div>';
    }
    echo '</div>';
}
page_footer();
