<?php
/**
 * Seed ng test database (PEKENG datos lang). Patakbuhin mula sa command line:
 *   EGRADE_CONFIG=tests/config.test.php php tests/seed.php
 * BINUBURA nito ang lahat ng table sa database na nasa config, kaya test database lang ang gamitin.
 *
 * Laman: 1 K-12 na paaralan (2 section, 40 learner, 3 term ng marka, 1 buwan ng attendance, health,
 * aklat, personnel), 1 pang K-12 na paaralan at 1 College para sa pagsubok ng access.
 * Sinusubok din nito ang upgrade: base schema muna na may lumang datos, saka ang migration 002.
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit('CLI lang.'); }
putenv('EGRADE_CONFIG=' . (getenv('EGRADE_CONFIG') ?: __DIR__ . '/config.test.php'));
require dirname(__DIR__) . '/inc/bootstrap.php';
require dirname(__DIR__) . '/inc/migrate_lib.php';
require dirname(__DIR__) . '/inc/sf.php';
require dirname(__DIR__) . '/inc/who.php';

if (strpos($CONFIG['db_name'], 'test') === false) { exit("Tumanggi: ang pangalan ng database ay dapat may 'test'.\n"); }
$pdo = db();
$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) { $pdo->exec("DROP TABLE `$t`"); }
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

const PW = 'Sample-Pass-2026';
$hash = password_hash(PW, PASSWORD_DEFAULT);
$ins = function (string $table, array $row): int {
    q("INSERT INTO `$table` (" . implode(',', array_keys($row)) . ') VALUES (?' . str_repeat(',?', count($row) - 1) . ')', array_values($row));
    return (int)db()->lastInsertId();
};

/* ---- 1. Lumang install: base schema + datos ---- */
run_sql_file($pdo, dirname(__DIR__) . '/install/migrations/001_base.sql');
$A = $ins('schools', ['name' => 'Paaralang Sampaguita (Sample)', 'school_code' => '900001', 'level' => 'k12', 'region' => 'Region I',
    'division' => 'Pangasinan I', 'district' => 'Sample District', 'address' => 'Brgy. Sample', 'head_name' => 'Maria L. Santos', 'current_sy' => '2026-2027']);
$B = $ins('schools', ['name' => 'Sample College', 'school_code' => '', 'level' => 'college', 'current_sy' => '2026-2027']);
$C = $ins('schools', ['name' => 'Paaralang Ilang-Ilang (Sample)', 'school_code' => '900002', 'level' => 'k12', 'region' => 'Region I',
    'division' => 'Pangasinan I', 'district' => 'Sample District', 'head_name' => 'Jose P. Ramos', 'current_sy' => '2026-2027']);
$user = fn(string $un, string $name, string $role, ?int $school) => $ins('users', ['username' => $un, 'password_hash' => $hash, 'full_name' => $name, 'role' => $role, 'school_id' => $school]);
$admin = $user('admin', 'Sample SuperAdmin', 'superadmin', null);
$adv1 = $user('adviser1', 'Ana R. Cruz', 'teacher', $A);
$adv2 = $user('adviser2', 'Ben T. Reyes', 'teacher', $A);
$tch3 = $user('teacher3', 'Carla M. Dizon', 'teacher', $A);
$colT = $user('college1', 'Dan S. Lim', 'teacher', $B);
$advC = $user('adviser_c', 'Elsa V. Gomez', 'teacher', $C);

$mkItems = function (int $classId) use ($ins): array {
    $ids = [];
    foreach ([1, 2, 3] as $t) {
        foreach (['ww' => 2, 'pt' => 2, 'ex' => 1] as $comp => $n) {
            for ($i = 1; $i <= $n; $i++) {
                $ids[$t][] = $ins('items', ['class_id' => $classId, 'term' => $t, 'component' => $comp, 'title' => strtoupper($comp) . " $i", 'max_score' => 100, 'item_date' => '2026-06-15']);
            }
        }
    }
    return $ids;
};
// Lumang klase na walang section (mga pangalang na-type lang), at isang College na klase
$old = $ins('classes', ['school_id' => $A, 'teacher_id' => $tch3, 'school_year' => '2025-2026', 'subject' => 'Science 6 (lumang klase)', 'grade_level' => '6', 'section_label' => 'Mabini']);
$oldItems = $mkItems($old);
foreach ([['Abad', 'Lito', 'M', 90], ['Bello', 'Nena', 'F', 70]] as [$ln, $fn, $sx, $pct]) {
    $lid = $ins('learners', ['class_id' => $old, 'last_name' => $ln, 'first_name' => $fn, 'sex' => $sx]);
    foreach ($oldItems as $t => $its) { foreach ($its as $it) { $ins('scores', ['item_id' => $it, 'learner_id' => $lid, 'score' => $pct]); } }
}
$col = $ins('classes', ['school_id' => $B, 'teacher_id' => $colT, 'school_year' => '2026-2027', 'subject' => 'Educ 101', 'grade_level' => 'BSEd 1', 'section_label' => 'A', 'semester' => 1]);
$colItems = $mkItems($col);
$lid = $ins('learners', ['class_id' => $col, 'last_name' => 'Castro', 'first_name' => 'Omar', 'sex' => 'M']);
foreach ($colItems as $its) { foreach ($its as $it) { $ins('scores', ['item_id' => $it, 'learner_id' => $lid, 'score' => 88]); } }

/* ---- 2. Upgrade gaya ng sa live site ---- */
$ran = run_pending_migrations($pdo);
echo 'Migration na pinatakbo: ' . implode(', ', array_keys($ran)) . "\n";
if (array_slice(array_keys($ran), 0, 1) !== ['002_school_forms'] || in_array('001_base', array_keys($ran), true)) { exit("MALI: inaasahang 002 pataas lang ang tatakbo.\n"); }

/* ---- 3. Datos ng School Forms ---- */
$headA = $user('head_a', 'Maria L. Santos', 'school_head', $A);
$headC = $user('head_c', 'Jose P. Ramos', 'school_head', $C);
q('INSERT INTO school_years (school_id, school_year, start_date, end_date) VALUES (?,?,?,?), (?,?,?,?)',
    [$A, '2026-2027', '2026-06-01', '2027-03-31', $C, '2026-2027', '2026-06-01', '2027-03-31']);
$g7 = $ins('sections', ['school_id' => $A, 'school_year' => '2026-2027', 'grade_level' => '7', 'name' => 'Rizal', 'adviser_id' => $adv1, 'curriculum' => 'MATATAG']);
$g11 = $ins('sections', ['school_id' => $A, 'school_year' => '2026-2027', 'grade_level' => '11', 'name' => 'Bonifacio', 'adviser_id' => $adv2, 'track' => 'Academic', 'strand' => 'STEM']);
$secC = $ins('sections', ['school_id' => $C, 'school_year' => '2026-2027', 'grade_level' => '7', 'name' => 'Luna', 'adviser_id' => $advC]);

$lastM = ['Aquino', 'Bautista', 'Castillo', 'Domingo', 'Estrada', 'Flores', 'Garcia', 'Hernandez', 'Ilagan', 'Javier', 'Katigbak'];
$lastF = ['Lacson', 'Mendoza', 'Navarro', 'Ocampo', 'Panganiban', 'Quizon', 'Ramos', 'Salazar', 'Tolentino', 'Umali', 'Villanueva'];
$firstM = ['Andres', 'Bernardo', 'Carlos', 'Diego', 'Emilio', 'Felipe', 'Gabriel', 'Hector', 'Isidro', 'Julio', 'Kiko'];
$firstF = ['Luz', 'Maria', 'Nena', 'Ofelia', 'Pilar', 'Queenie', 'Rosa', 'Sonia', 'Teresa', 'Ursula', 'Vilma'];
$seq = 0;
$mkStudent = function (int $school, string $ln, string $fn, string $sx, string $bd) use ($ins, &$seq): int {
    $seq++;
    return $ins('students', ['school_id' => $school, 'lrn' => sprintf('9%05d%06d', $school, $seq), 'last_name' => $ln, 'first_name' => $fn, 'middle_name' => 'Sample',
        'sex' => $sx, 'birthdate' => $bd, 'birth_place' => 'Pangasinan', 'mother_tongue' => 'Pangasinan', 'religion' => 'Roman Catholic',
        'addr_street' => 'Purok ' . ($seq % 7 + 1), 'addr_barangay' => 'Sample', 'addr_city' => 'Anda', 'addr_province' => 'Pangasinan',
        'father_name' => "$ln, Pedro, Sample", 'mother_maiden_name' => 'Reyes, Ana, Sample', 'contact_no' => sprintf('0917000%04d', $seq), 'learning_modality' => 'Face-to-Face']);
};
$enrol = fn(int $st, int $sec, array $x = []) => $ins('enrolments', $x + ['student_id' => $st, 'section_id' => $sec, 'school_year' => '2026-2027', 'status' => 'enrolled', 'date_enrolled' => '2026-06-01']);

// Grade 7 - Rizal: 11 lalaki (M1..M11), 11 babae (F1..F11)
$M = [];
$F = [];
for ($i = 1; $i <= 11; $i++) {
    $M[$i] = $mkStudent($A, $lastM[$i - 1], $firstM[$i - 1], 'M', sprintf('2013-%02d-15', $i));
    $F[$i] = $mkStudent($A, $lastF[$i - 1], $firstF[$i - 1], 'F', sprintf('2013-%02d-20', $i));
}
foreach ($M as $i => $id) {
    $x = [];
    if ($i === 4) { $x = ['status' => 'transferred_out', 'effective_date' => '2026-06-22', 'remarks' => 'Lumipat sa Sample Public School (P)']; }
    if ($i === 5) { $x = ['status' => 'dropped', 'effective_date' => '2026-06-25', 'remarks' => 'a.4. Family problems']; }
    $enrol($id, $g7, $x);
}
foreach ($F as $i => $id) {
    $x = [];
    if ($i === 1) { $x = ['status' => 'transferred_in', 'entry_code' => 'T/I', 'date_enrolled' => '2026-06-15', 'effective_date' => '2026-06-15', 'remarks' => 'Mula sa Sample Private School (PR)']; }
    if ($i === 2) { $x = ['status' => 'late_enrolee', 'entry_code' => 'LE', 'date_enrolled' => '2026-06-10', 'effective_date' => '2026-06-10', 'remarks' => 'Nagkasakit']; }
    $enrol($id, $g7, $x);
}
// Grade 11 - Bonifacio: 9 lalaki, 9 babae
$M11 = [];
$F11 = [];
for ($i = 1; $i <= 9; $i++) {
    $M11[$i] = $mkStudent($A, $lastM[$i - 1], $firstM[10 - $i] . ' II', 'M', sprintf('2009-%02d-10', $i));
    $F11[$i] = $mkStudent($A, $lastF[$i - 1], $firstF[10 - $i] . ' Mae', 'F', sprintf('2009-%02d-12', $i));
    $enrol($M11[$i], $g11);
    $enrol($F11[$i], $g11);
}
$cStudent = $mkStudent($C, 'Zamora', 'Zeny', 'F', '2013-03-03');
$enrol($cStudent, $secC);

// Araw ng klase: lahat ng Lunes-Biyernes ng Hunyo 2026 maliban sa Hunyo 12 (holiday) = 21 araw
foreach ([$g7, $g11, $secC] as $sec) {
    for ($d = 1; $d <= 30; $d++) {
        $date = sprintf('2026-06-%02d', $d);
        if ((int)date('N', strtotime($date)) <= 5 && $d !== 12) { q('INSERT INTO school_days (section_id, day) VALUES (?,?)', [$sec, $date]); }
    }
}
$mark = fn(int $sec, int $st, array $days, string $status) => array_map(fn($d) => q('INSERT INTO attendance (section_id, student_id, att_date, status) VALUES (?,?,?,?)', [$sec, $st, sprintf('2026-06-%02d', $d), $status]), $days);
$mark($g7, $M[1], [15, 16, 17, 18, 19], 'absent');   // 5 magkakasunod
$mark($g7, $M[2], [2, 3], 'absent');
$mark($g7, $M[3], [8, 9, 10], 'tardy');
$mark($g7, $F[3], [30], 'absent');
$mark($g11, $F11[1], [1, 2, 3], 'absent');

/* ---- Mga subject class at marka ---- */
// Profile: porsiyento ng iskor kada learning area ('*' = lahat ng iba). 100 ang pinakamataas ng bawat gawain.
$profiles = [
    'adv' => ['*' => 92], 'bench' => ['*' => 72], 'conn' => ['*' => 62],
    'rem1' => ['*' => 72, 'Mathematics' => 50],
    'rem2' => ['*' => 72, 'Mathematics' => 50, 'Science' => 50],
    'ret3' => ['*' => 60, 'Mathematics' => 50, 'Science' => 50, 'English' => 50],
    'emerg' => ['*' => 16],
    'mapeh' => ['*' => 72, 'Music and Arts' => 50, 'Physical Education and Health' => 66],
    'inc' => ['*' => 72],
];
$g7Profile = [];
foreach ([1 => 'adv', 2 => 'adv', 3 => 'bench', 4 => 'bench', 5 => 'bench', 6 => 'bench', 7 => 'conn', 8 => 'rem1', 9 => 'ret3', 10 => 'mapeh', 11 => 'inc'] as $i => $p) { $g7Profile[$M[$i]] = $p; }
foreach ([1 => 'adv', 2 => 'adv', 3 => 'adv', 4 => 'bench', 5 => 'bench', 6 => 'conn', 7 => 'rem2', 8 => 'emerg', 9 => 'bench', 10 => 'conn', 11 => 'adv'] as $i => $p) { $g7Profile[$F[$i]] = $p; }
$exited = [$M[4] => true, $M[5] => true];

$mkClass = function (int $sec, string $grade, string $secName, int $teacher, string $area, ?int $sem, array $profileOf) use ($ins, $mkItems, $A, &$profiles, $exited): void {
    $cid = $ins('classes', ['school_id' => $A, 'teacher_id' => $teacher, 'school_year' => '2026-2027', 'subject' => "$area $grade", 'grade_level' => $grade, 'section_label' => $secName, 'semester' => $sem]);
    q('UPDATE classes SET section_id = ?, learning_area = ? WHERE id = ?', [$sec, $area, $cid]);
    sync_class_with_section($cid, $sec);   // dito hinihila ang mga learner ng section
    // Ang mga T/O at DRP ay hindi nahihila; idagdag sila para may Term 1 lang na marka
    foreach (array_keys($exited) as $st) {
        if (isset($profileOf[$st])) {
            $s = q('SELECT last_name, first_name, sex FROM students WHERE id = ?', [$st])->fetch();
            $ins('learners', ['class_id' => $cid, 'student_id' => $st] + $s);
        }
    }
    $items = $mkItems($cid);
    $rows = [];
    foreach (q('SELECT id, student_id FROM learners WHERE class_id = ?', [$cid]) as $l) {
        $st = (int)$l['student_id'];
        $prof = $profiles[$profileOf[$st]];
        $pct = $prof[$area] ?? $prof['*'];
        foreach ($items as $t => $its) {
            if (isset($exited[$st]) && $t > 1) { continue; }
            if ($profileOf[$st] === 'inc' && $area === 'Science' && $t === 3) { continue; }   // kulang ang Term 3
            foreach ($its as $it) { $rows[] = [$it, (int)$l['id'], $pct]; }
        }
    }
    foreach (array_chunk($rows, 400) as $chunk) {
        q('INSERT INTO scores (item_id, learner_id, score) VALUES ' . implode(',', array_fill(0, count($chunk), '(?,?,?)')), array_merge(...$chunk));
    }
};
$teachers = [$adv1, $tch3, $adv2];
foreach (['Filipino', 'English', 'Mathematics', 'Science', 'Araling Panlipunan', 'Values Education', 'TLE', 'Music and Arts', 'Physical Education and Health'] as $n => $area) {
    $mkClass($g7, '7', 'Rizal', $teachers[$n % 3], $area, null, $g7Profile);
}
$g11Profile = [];
foreach ($M11 as $i => $id) { $g11Profile[$id] = $i === 1 ? 'rem1' : 'bench'; }
foreach ($F11 as $id) { $g11Profile[$id] = 'bench'; }
$profiles['bench']['*'] = 80;                      // SHS: 80% = 87
$profiles['rem1'] = ['*' => 80, 'General Mathematics' => 50];
foreach ([['Effective Communication', 1], ['General Mathematics', 1], ['General Science', 2], ['Life and Career Skills', 2]] as $n => [$area, $sem]) {
    $mkClass($g11, '11', 'Bonifacio', $teachers[$n % 3], $area, $sem, $g11Profile);
}

/* ---- Health, aklat, personnel, core values ---- */
$k = 0;
foreach (array_merge(array_values($M), array_values($F)) as $st) {
    $k++;
    $s = q('SELECT sex, birthdate FROM students WHERE id = ?', [$st])->fetch();
    $h = 1.40 + ($k % 6) * 0.03;
    $w = 30 + ($k % 9) * 4;
    $z = who_assess($s['sex'], $s['birthdate'], '2026-06-20', $w, $h);
    $ins('health_records', ['student_id' => $st, 'section_id' => $g7, 'measured_on' => '2026-06-20', 'weight_kg' => $w, 'height_m' => $h,
        'bmi' => $z['bmi'], 'bmi_category' => $z['bmi_category'], 'hfa_category' => $z['hfa_category']]);
}
$b1 = $ins('books', ['school_id' => $A, 'grade_level' => '7', 'learning_area' => 'Mathematics', 'title' => 'Mathematics 7 Learner\'s Material']);
$b2 = $ins('books', ['school_id' => $A, 'grade_level' => '7', 'learning_area' => 'Science', 'title' => 'Science 7 Learner\'s Material']);
foreach (array_merge(array_values($M), array_values($F)) as $n => $st) {
    $ins('book_issuances', ['book_id' => $b1, 'student_id' => $st, 'section_id' => $g7, 'date_issued' => '2026-06-08', 'date_returned' => $n < 3 ? '2027-03-20' : null, 'code' => $n === 5 ? 'NEG' : '']);
    $ins('book_issuances', ['book_id' => $b2, 'student_id' => $st, 'section_id' => $g7, 'date_issued' => '2026-06-08']);
}
$p1 = $ins('personnel', ['school_id' => $A, 'user_id' => $headA, 'full_name' => 'Santos, Maria L.', 'employee_no' => 'S-0001', 'sex' => 'F', 'category' => 'teaching_related',
    'position' => 'Principal I', 'appointment' => 'Permanent', 'fund_source' => 'National', 'highest_degree' => 'MAEd', 'major' => 'Educational Management']);
$p2 = $ins('personnel', ['school_id' => $A, 'user_id' => $adv1, 'full_name' => 'Cruz, Ana R.', 'employee_no' => 'S-0002', 'sex' => 'F', 'category' => 'teaching',
    'position' => 'Teacher I', 'appointment' => 'Permanent', 'fund_source' => 'National', 'highest_degree' => 'BSEd', 'major' => 'Filipino', 'minor' => 'English']);
$ins('personnel', ['school_id' => $A, 'user_id' => $adv2, 'full_name' => 'Reyes, Ben T.', 'employee_no' => 'S-0003', 'sex' => 'M', 'category' => 'teaching',
    'position' => 'Teacher II', 'appointment' => 'Permanent', 'fund_source' => 'National', 'highest_degree' => 'BSEd', 'major' => 'Mathematics']);
$ins('personnel', ['school_id' => $A, 'full_name' => 'Torres, Gina P.', 'employee_no' => 'S-0004', 'sex' => 'F', 'category' => 'non_teaching',
    'position' => 'Administrative Aide', 'appointment' => 'Contractual', 'fund_source' => 'Local School Board', 'highest_degree' => 'BSBA']);
$ins('personnel_loads', ['personnel_id' => $p2, 'subject' => 'Filipino 7 - Rizal', 'days' => 'M-F', 'time_from' => '07:30', 'time_to' => '08:15', 'minutes_per_week' => 225]);
$ins('personnel_loads', ['personnel_id' => $p2, 'subject' => 'Science 7 - Rizal', 'days' => 'M-F', 'time_from' => '09:00', 'time_to' => '09:45', 'minutes_per_week' => 225]);
foreach ([1, 2, 3] as $t) {
    foreach (['md1', 'md2', 'mt1', 'mt2', 'mk1', 'mb1', 'mb2'] as $b) {
        q('INSERT INTO sf9_values (section_id, student_id, term, behavior, mark) VALUES (?,?,?,?,?)', [$g7, $M[1], $t, $b, $t === 1 ? 'SO' : 'AO']);
    }
}
q('INSERT INTO remedials (section_id, student_id, learning_area, date_from, date_to, remedial_mark) VALUES (?,?,?,?,?,?)', [$g7, $M[8], 'Mathematics', '2027-04-12', '2027-05-21', 80]);
q('INSERT INTO sf10_external (student_id, school_name, school_code, district, division, region, grade_level, section_name, school_year, adviser_name, general_average, grades) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
    [$M[1], 'Sample Elementary School', '100001', 'Sample District', 'Pangasinan I', 'Region I', '6', 'Mabini', '2025-2026', 'Lorna T. Abad', '91',
        json_encode([['Filipino', '90', '91', '92', '91', 'Passed'], ['English', '90', '90', '93', '91', 'Passed']])]);

file_put_contents(__DIR__ . '/out/ids.json', json_encode(['A' => $A, 'B' => $B, 'C' => $C, 'g7' => $g7, 'g11' => $g11, 'secC' => $secC, 'old' => $old, 'col' => $col,
    'M' => $M, 'F' => $F, 'M11' => $M11, 'cStudent' => $cStudent, 'password' => PW]));
echo 'Seed tapos: ' . q('SELECT COUNT(*) FROM students')->fetchColumn() . ' learner, ' . q('SELECT COUNT(*) FROM scores')->fetchColumn() . " iskor. Password ng lahat: " . PW . "\n";
