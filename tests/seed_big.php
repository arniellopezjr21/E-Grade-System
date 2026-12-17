<?php
/**
 * Dagdag na seed para sa pagsubok ng bilis: isang paaralang may 2,000 learner (40 section x 50).
 * Patakbuhin pagkatapos ng tests/seed.php:  php tests/seed_big.php && php tests/e2e.php --big
 */
if (PHP_SAPI !== 'cli') { exit('CLI lang.'); }
if (!getenv('EGRADE_CONFIG')) { putenv('EGRADE_CONFIG=' . __DIR__ . '/config.test.php'); }
$root = dirname(__DIR__);
require $root . '/inc/bootstrap.php';
require $root . '/inc/sf.php';
if (strpos((string)db()->query('SELECT DATABASE()')->fetchColumn(), 'test') === false) { exit("Para lang sa test database.\n"); }
$pdo = db(); $pdo->beginTransaction();
q("INSERT INTO schools (name, school_code, level, region, division, district, current_sy) VALUES ('Malaking Paaralan (Sample)', '900009', 'k12', 'Region I', 'Pangasinan I', 'Sample', '2026-2027')");
$sid = (int)$pdo->lastInsertId();
$hash = password_hash('Sample-Pass-2026', PASSWORD_DEFAULT);
q("INSERT INTO users (username, password_hash, full_name, role, school_id, active) VALUES ('head_big', ?, 'Head Malaki', 'school_head', ?, 1)", [$hash, $sid]);
q("INSERT INTO users (username, password_hash, full_name, role, school_id, active) VALUES ('t_big', ?, 'Teacher Malaki', 'teacher', ?, 1)", [$hash, $sid]);
$tid = (int)$pdo->lastInsertId();
$areas = ['Filipino','English','Mathematics','Science','Araling Panlipunan','Values Education','TLE','Music and Arts'];
$lrn = 700000000000; $first = 0;
$days = [];
for ($d = 1; $d <= 30; $d++) { $dt = sprintf('2026-06-%02d', $d); if (date('N', strtotime($dt)) < 6) $days[] = $dt; }
for ($s = 0; $s < 40; $s++) {
    $g = (string)(7 + intdiv($s, 10));
    q('INSERT INTO sections (school_id, school_year, grade_level, name, adviser_id) VALUES (?,?,?,?,?)', [$sid, '2026-2027', $g, 'Sec' . ($s + 1), $tid]);
    $sec = (int)$pdo->lastInsertId(); if (!$first) $first = $sec;
    foreach ($days as $dt) q('INSERT INTO school_days (section_id, day) VALUES (?,?)', [$sec, $dt]);
    $studs = [];
    for ($i = 0; $i < 50; $i++) {
        $lrn++;
        q('INSERT INTO students (school_id, lrn, last_name, first_name, sex, birthdate) VALUES (?,?,?,?,?,?)', [$sid, (string)$lrn, 'Apelyido' . $lrn % 100000, 'Pangalan', $i % 2 ? 'F' : 'M', '2013-03-0' . (1 + $i % 9)]);
        $st = (int)$pdo->lastInsertId(); $studs[] = $st;
        q("INSERT INTO enrolments (student_id, section_id, school_year, status, entry_code, date_enrolled) VALUES (?,?,?,'enrolled','','2026-06-01')", [$st, $sec, '2026-2027']);
        if ($i % 5 === 0) q("INSERT INTO attendance (section_id, att_date, student_id, status) VALUES (?,?,?,'absent')", [$sec, $days[$i % count($days)], $st]);
    }
    foreach ($areas as $a) {
        q('INSERT INTO classes (school_id, teacher_id, school_year, subject, grade_level, section_label, section_id, learning_area) VALUES (?,?,?,?,?,?,?,?)', [$sid, $tid, '2026-2027', $a, $g, 'Sec' . ($s + 1), $sec, $a]);
        $cid = (int)$pdo->lastInsertId();
        $lids = [];
        foreach ($studs as $st) { q('INSERT INTO learners (class_id, last_name, first_name, student_id) VALUES (?,?,?,?)', [$cid, 'x', 'y', $st]); $lids[] = (int)$pdo->lastInsertId(); }
        for ($t = 1; $t <= 3; $t++) foreach (['ww', 'pt', 'ex'] as $c) {
            q('INSERT INTO items (class_id, term, component, title, max_score) VALUES (?,?,?,?,100)', [$cid, $t, $c, strtoupper($c)]);
            $it = (int)$pdo->lastInsertId();
            $vals = []; foreach ($lids as $k => $l) $vals[] = "($it,$l," . (60 + ($k * 7 + $t) % 40) . ')';
            $pdo->exec('INSERT INTO scores (item_id, learner_id, score) VALUES ' . implode(',', $vals));
        }
    }
}
$pdo->commit();
file_put_contents(__DIR__ . '/out/big.json', json_encode(['school' => $sid, 'section' => $first]));
echo "Tapos: 2,000 learner sa Malaking Paaralan (Sample).\n";
