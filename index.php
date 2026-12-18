<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_login();
require __DIR__ . '/inc/sf.php';

require __DIR__ . '/inc/class_lib.php';
$k12 = user_has_k12($u);
$isHead = is_school_head($u);
$roleLabel = ['superadmin' => 'SuperAdmin', 'school_head' => 'School Head', 'teacher' => 'Teacher'][$u['role']];

/* ---- Datos: iilang pinagsama-samang query lang, walang query kada section o klase ---- */
// Kasalukuyang school year ng bawat paaralan
$curSy = [];
$schoolName = [];
foreach (q('SELECT id, name, current_sy FROM schools') as $r) { $curSy[(int)$r['id']] = $r['current_sy'] ?: default_sy(); $schoolName[(int)$r['id']] = $r['name']; }
// Mga section na hawak ng user (parehong patakaran ng ibang page), sa kasalukuyang school year lang
$sections = $k12 ? array_values(array_filter(sections_for_user($u), fn($s) => $s['school_year'] === ($curSy[(int)$s['school_id']] ?? ''))) : [];
$secIds = array_map(fn($s) => (int)$s['id'], $sections);
$secById = array_column($sections, null, 'id');
// Mga klase: lahat (SuperAdmin), ng paaralan (School Head), o sarili (Teacher); kasalukuyang school year lang
$sql = 'SELECT c.id, c.subject, c.school_id, c.teacher_id, c.section_id, c.locked FROM classes c JOIN schools s ON s.id = c.school_id WHERE c.school_year = COALESCE(NULLIF(s.current_sy, \'\'), ?)';
$p = [default_sy()];
if ($isHead) { $sql .= ' AND (c.school_id = ? OR c.teacher_id = ?)'; array_push($p, (int)$u['school_id'], (int)$u['id']); }
elseif (!is_admin($u)) { $sql .= ' AND c.teacher_id = ?'; $p[] = (int)$u['id']; }
$classes = q($sql . ' ORDER BY c.subject', $p)->fetchAll();
$prog = class_progress(array_column($classes, 'id'));
$canOpen = fn(array $c) => is_admin($u) || (int)$c['teacher_id'] === (int)$u['id'];   // parehong patakaran ng load_class_for_user()

// Naka-enrol kada section at kasarian
$enr = ['M' => 0, 'F' => 0];
$enrBySec = [];
if ($secIds) {
    foreach (q("SELECT e.section_id, st.sex, COUNT(*) AS n FROM enrolments e JOIN students st ON st.id = e.student_id
                WHERE e.section_id IN (" . in_marks($secIds) . ") AND e.status NOT IN ('transferred_out','dropped','nls') GROUP BY e.section_id, st.sex", $secIds) as $r) {
        $enr[$r['sex']] = ($enr[$r['sex']] ?? 0) + (int)$r['n'];
        $enrBySec[(int)$r['section_id']][$r['sex']] = (int)$r['n'];
    }
}
// Attendance: ngayong buwan; kung wala pang school day ngayong buwan, ang pinakahuling buwang mayroon
$att = null;
if ($secIds) {
    $in = in_marks($secIds);
    $ym = date('Y-m');
    $last = q("SELECT MAX(day) FROM school_days WHERE section_id IN ($in) AND day <= ?", [...$secIds, date('Y-m-d')])->fetchColumn();
    if ($last) {
        $ym = substr((string)$last, 0, 7);
        $from = $ym . '-01';
        $to = min(date('Y-m-t', strtotime($from)), date('Y-m-d'));
        $possible = 0;
        $daysBySec = q("SELECT section_id, COUNT(*) AS n FROM school_days WHERE section_id IN ($in) AND day BETWEEN ? AND ? GROUP BY section_id", [...$secIds, $from, $to])->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach ($daysBySec as $sid => $n) { $possible += (int)$n * array_sum($enrBySec[(int)$sid] ?? []); }
        $absent = (int)q("SELECT COUNT(*) FROM attendance WHERE section_id IN ($in) AND att_date BETWEEN ? AND ? AND status = 'absent'", [...$secIds, $from, $to])->fetchColumn();
        if ($possible > 0) { $att = ['pct' => max(0, round(($possible - $absent) / $possible * 100, 1)), 'ym' => $ym, 'absent' => $absent, 'current' => $ym === date('Y-m'), 'days' => $daysBySec]; }
    }
}
$monthName = fn(string $ym) => ['', 'Enero', 'Pebrero', 'Marso', 'Abril', 'Mayo', 'Hunyo', 'Hulyo', 'Agosto', 'Setyembre', 'Oktubre', 'Nobyembre', 'Disyembre'][(int)substr($ym, 5, 2)] . ' ' . substr($ym, 0, 4);

/* ---- "Kulang pa": mga bagay na kailangan pang tapusin, may link kung may karapatan ang user na buksan ---- */
$todo = [];   // [teksto, detalye, href o null]
$missing = 0;
foreach ($classes as $c) {
    $pr = $prog[(int)$c['id']];
    $href = $canOpen($c) ? 'class.php?id=' . (int)$c['id'] : null;
    if ($pr['learners'] === 0) { $missing++; $todo[] = [$c['subject'], 'Wala pang mag-aaral', $href ? $href . '&view=learners' : null]; continue; }
    if ($pr['items'] === 0) { $missing++; $todo[] = [$c['subject'], 'Wala pang gawain', $href ? $href . '&view=items' : null]; continue; }
    if ($pr['pct'] < 100) {
        $missing++;
        $firstTerm = 1; $parts = [];
        foreach ($pr['terms'] as $t => $tp) { if ($tp['cells'] > $tp['filled']) { if (!$parts) { $firstTerm = $t; } $parts[] = 'Term ' . $t . ': ' . ($tp['cells'] - $tp['filled']) . ' kulang'; } }
        $todo[] = [$c['subject'], $pr['pct'] . '% ng iskor · ' . implode(', ', $parts), $href ? $href . '&view=scores&term=' . $firstTerm : null];
    }
}
foreach ($sections as $s) {
    $sid = (int)$s['id'];
    if (!array_sum($enrBySec[$sid] ?? [])) { $todo[] = [section_title($s), 'Wala pang learner', 'advisory_students.php?section=' . $sid]; }
    if (empty($s['adviser_id'])) { $todo[] = [section_title($s), 'Wala pang adviser', is_admin($u) || $isHead ? 'advisory.php?list=1' : null]; }
}
if ($secIds && (!$att || !$att['current'])) {
    $todo[] = ['Attendance ng ' . $monthName(date('Y-m')), 'Wala pang naitakdang school days ngayong buwan', count($secIds) === 1 ? 'advisory_attendance.php?section=' . $secIds[0] : 'advisory.php?list=1'];
}

page_header('Dashboard');
$stats = [];
if ($k12) {
    $stats[] = stat_card('Mga learner', $enr['M'] + $enr['F'], 'green', 'users', $enr['M'] . ' lalaki · ' . $enr['F'] . ' babae');
    $stats[] = stat_card('Mga section', count($sections), 'slate', 'grid', $sections ? 'SY ' . $sections[0]['school_year'] : 'Wala pa ngayong school year');
}
$stats[] = stat_card('Klaseng kulang ang iskor', $missing, $missing ? 'yellow' : 'green', 'alert', 'sa ' . count($classes) . ' na klase');
if ($k12) {
    $stats[] = $att ? stat_card('Attendance', rtrim(rtrim(number_format($att['pct'], 1), '0'), '.') . '%', $att['pct'] >= 90 ? 'blue' : 'yellow', 'calendar', $monthName($att['ym']) . ' · ' . $att['absent'] . ' na absent')
        : stat_card('Attendance', '—', 'slate', 'calendar', 'Wala pang school days');
}
page_hero('Magandang araw, ' . $u['full_name'], $u['school_name'] ?: 'Lahat ng paaralan',
    '<a class="btn btn-hero" href="' . ($k12 ? 'advisory.php' : 'classes.php') . '">' . icon('arrow') . ($k12 ? 'Buksan ang mga section' : 'Buksan ang mga klase') . '</a>', $stats, $roleLabel);

// Kulang pa
echo '<div class="card" id="kulang"><div class="head-row" style="margin-bottom:.6rem"><h2>' . icon('clipboard') . ' Kulang pa</h2>' . status_badge($todo ? count($todo) . ' na dapat tapusin' : 'Kumpleto', $todo ? 'gray' : 'green') . '</div>';
if (!$todo) {
    echo '<p class="muted" style="margin:0">Walang kulang. May iskor na ang lahat ng gawain at may learner ang lahat ng section.</p>';
} else {
    echo '<ul class="todo">';
    foreach (array_slice($todo, 0, 10) as [$what, $detail, $href]) {
        echo '<li>' . status_badge('Kulang pa') . '<div><strong>' . h($what) . '</strong><span>' . h($detail) . '</span></div>'
            . ($href ? '<a class="btn btn-light btn-sm" href="' . h($href) . '">Ayusin ' . icon('arrow') . '</a>' : '') . '</li>';
    }
    echo '</ul>';
    if (count($todo) > 10) { echo '<p class="muted small" style="margin:.6rem 0 0">At ' . (count($todo) - 10) . ' pa. Tingnan sa <a href="classes.php">Mga Klase</a>' . ($k12 ? ' at <a href="advisory.php?list=1">Mga Advisory</a>' : '') . '.</p>'; }
}
echo '</div>';

// Kabuuan kada paaralan (School Head at SuperAdmin)
if (is_admin($u) || $isHead) {
    $tot = [];
    foreach ($sections as $s) {
        $k = (int)$s['school_id'];
        $tot[$k] = $tot[$k] ?? ['M' => 0, 'F' => 0, 'sections' => 0, 'classes' => 0, 'missing' => 0];
        $tot[$k]['sections']++;
        $tot[$k]['M'] += $enrBySec[(int)$s['id']]['M'] ?? 0; $tot[$k]['F'] += $enrBySec[(int)$s['id']]['F'] ?? 0;
    }
    foreach ($classes as $c) {
        $k = (int)$c['school_id'];
        $tot[$k] = $tot[$k] ?? ['M' => 0, 'F' => 0, 'sections' => 0, 'classes' => 0, 'missing' => 0];
        $tot[$k]['classes']++;
        if ($prog[(int)$c['id']]['pct'] < 100) { $tot[$k]['missing']++; }
    }
    if ($tot) {
        echo '<h2 style="margin-top:1.25rem">' . icon('building') . ' Kabuuan kada paaralan</h2><div class="table-wrap" style="margin-bottom:1.25rem" id="perschool"><table><tr><th>Paaralan</th><th class="num">Learners</th><th class="num">Lalaki</th><th class="num">Babae</th><th class="num">Sections</th><th class="num">Klase</th><th>Iskor</th></tr>';
        uksort($tot, fn($a, $b) => strcmp($schoolName[$a] ?? '', $schoolName[$b] ?? ''));
        foreach ($tot as $k => $t) {
            echo '<tr><td><strong>' . h($schoolName[$k] ?? '') . '</strong><div class="muted small">SY ' . h($curSy[$k] ?? '') . '</div></td><td class="num">' . ($t['M'] + $t['F']) . '</td><td class="num">' . $t['M'] . '</td><td class="num">' . $t['F'] . '</td><td class="num">' . $t['sections'] . '</td><td class="num">' . $t['classes'] . '</td><td>'
                . ($t['classes'] === 0 ? status_badge('Wala pang klase', 'gray') : ($t['missing'] ? status_badge($t['missing'] . ' klase ang kulang', 'yellow') : status_badge('Kumpleto', 'green'))) . '</td></tr>';
        }
        echo '</table></div>';
    }
}

echo '<div class="grid">';
echo '<div class="card"><h2>' . icon('book') . ' Mga Klase</h2><p>' . count($classes) . ' na subject class ngayong school year' . (is_admin($u) ? ' sa lahat ng paaralan' : ($isHead ? ' sa paaralan' : ' mo')) . '.</p><a class="btn" href="classes.php">Buksan</a></div>';
if ($k12) {
    echo '<div class="card"><h2>' . icon('users') . ' ' . (is_admin($u) || $isHead ? 'Mga Advisory' : 'Aking Advisory') . '</h2><p>' . count($sections) . ' na section.</p><a class="btn" href="advisory.php">Buksan</a></div>';
    echo '<div class="card"><h2>' . icon('file') . ' School Forms</h2><p>SF1 hanggang SF10: tingnan, i-print, o i-download.</p><a class="btn btn-gold" href="school_forms.php">Buksan</a></div>';
}
if (is_admin($u)) {
    echo '<div class="card"><h2>' . icon('building') . ' Mga Paaralan at User</h2><p>Magdagdag ng paaralan, teacher at school head.</p><div class="actions"><a class="btn btn-light" href="schools.php">Mga Paaralan</a><a class="btn btn-light" href="users.php">Mga User</a></div></div>';
    echo '<div class="card"><h2>' . icon('shield') . ' Datos at kaligtasan</h2><p>Upgrade ng database, backup, at Recycle Bin.</p><div class="actions"><a class="btn btn-light" href="migrate.php">I-upgrade ang Database</a><a class="btn btn-light" href="backup.php">Backup</a><a class="btn btn-light" href="recycle.php">Recycle Bin</a></div></div>';
}
echo '</div>';
page_footer();
// Isang kusang backup kada araw, pagkatapos maipakita ang page
if (is_admin($u) || is_school_head($u)) {
    require_once __DIR__ . '/inc/trash.php';
    session_write_close();   // huwag harangan ang susunod na page habang nagba-backup
    if (function_exists('fastcgi_finish_request')) { fastcgi_finish_request(); } elseif (function_exists('litespeed_finish_request')) { litespeed_finish_request(); }
    backup_daily_if_due($u);
}
