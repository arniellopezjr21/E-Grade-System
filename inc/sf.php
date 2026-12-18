<?php
/** Mga shared na function ng School Forms: config, access, section, enrolment, header ng form. */
declare(strict_types=1);

function sf_config(): array
{
    static $c = null;
    if ($c === null) {
        $c = require __DIR__ . '/sf_config.php';
        // Ang mga threshold ay galing sa iisang settings table (grading_rules); ang file ay para sa mga label at listahan lang
        $r = grading_rules();
        $c['rules'] = $r;
        $c['passing'] = $r['passing'];
        $c['policy'] = $r['policy'];
        $c['descriptors'] = array_map(fn($d) => [$d[0], $d[1], $d[2]], $r['descriptors']);
        $c['actions'] = $r['actions'];
        $c['max_failed_for_remedial'] = $r['max_failed_for_remedial'];
    }
    return $c;
}

function sf_band(string $grade): string
{
    $n = (int)$grade;
    if ($grade === 'K' || $n <= 3) {
        return $grade;
    }
    return $n <= 6 ? '4-6' : ($n <= 10 ? '7-10' : '11-12');
}

function is_shs(string $grade): bool
{
    return in_array($grade, ['11', '12'], true);
}

/** Learning areas ng isang grade: [['name' => ..., 'components' => [...]], ...] */
function learning_areas_for(string $grade): array
{
    $out = [];
    foreach (sf_config()['learning_areas'][sf_band($grade)] ?? [] as $a) {
        $out[] = is_array($a) ? ['name' => $a[0], 'components' => $a[1]] : ['name' => $a, 'components' => []];
    }
    return $out;
}

/** Listahan para sa dropdown ng learning area (kasama ang mga bahagi ng MAPEH). */
function learning_area_options(string $grade): array
{
    $out = [];
    foreach (learning_areas_for($grade) as $a) {
        $out[] = $a['name'];
        foreach ($a['components'] as $c) {
            $out[] = $c;
        }
    }
    if (is_shs($grade)) {
        $out = sf_config()['shs_suggestions'];
    }
    return $out;
}

function sf_descriptor(?float $grade): string
{
    if ($grade === null) {
        return '';
    }
    $g = (int)round($grade);
    foreach (sf_config()['descriptors'] as [$lo, $hi, $label]) {
        if ($g >= $lo && $g <= $hi) {
            return $label;
        }
    }
    return '';
}

/** Petsa ng simula/tapos ng school year at ang unang Biyernes (cut-off ng enrolment at edad). */
function sy_info(int $schoolId, string $sy): array
{
    static $cache = [];
    $k = $schoolId . '|' . $sy;
    if (!isset($cache[$k])) {
        $row = q('SELECT start_date, end_date FROM school_years WHERE school_id = ? AND school_year = ?', [$schoolId, $sy])->fetch();
        $y = (int)substr($sy, 0, 4);
        $start = $row['start_date'] ?? date('Y-m-d', strtotime("first monday of june $y"));
        $end = $row['end_date'] ?? ($y + 1) . '-03-31';
        $d = new DateTimeImmutable($start);
        $ff = (int)$d->format('N') === 5 ? $d : $d->modify('next friday');
        $cache[$k] = ['start' => $start, 'end' => $end, 'first_friday' => $ff->format('Y-m-d'), 'is_set' => (bool)$row];
    }
    return $cache[$k];
}

/** Mga buwan ng school year: 'YYYY-MM' => 'June 2026' */
function sy_months(array $syInfo): array
{
    $out = [];
    $d = new DateTimeImmutable(substr($syInfo['start'], 0, 7) . '-01');
    $end = substr($syInfo['end'], 0, 7);
    for ($i = 0; $i < 14 && $d->format('Y-m') <= $end; $i++) {
        $out[$d->format('Y-m')] = $d->format('F Y');
        $d = $d->modify('+1 month');
    }
    return $out;
}

function age_on(?string $birthdate, string $on): ?int
{
    if (!$birthdate) {
        return null;
    }
    return (new DateTimeImmutable($birthdate))->diff(new DateTimeImmutable($on))->y;
}

function load_section(int $id): ?array
{
    $s = q('SELECT se.*, sc.name AS school_name, sc.school_code, sc.level AS school_level, sc.region, sc.division,
                   sc.district, sc.head_name, sc.settings AS school_settings, u.full_name AS adviser_name
            FROM sections se JOIN schools sc ON sc.id = se.school_id LEFT JOIN users u ON u.id = se.adviser_id
            WHERE se.id = ?', [$id])->fetch();
    return $s ?: null;
}

/** Papel ng user sa section: 'admin', 'head', 'adviser', o null kung walang karapatan. */
function section_role(array $section, array $u): ?string
{
    if ($section['school_level'] !== 'k12') {
        return null;
    }
    if (is_admin($u)) {
        return 'admin';
    }
    if (is_school_head($u) && (int)$u['school_id'] === (int)$section['school_id']) {
        return 'head';
    }
    if ((int)$section['adviser_id'] === (int)$u['id']) {
        return 'adviser';
    }
    // Ang teacher na gumawa ng section ang nag-aasikaso nito habang wala pang nakatalagang adviser
    if (empty($section['adviser_id']) && !empty($section['created_by']) && (int)$section['created_by'] === (int)$u['id'] && (int)$u['school_id'] === (int)$section['school_id']) {
        return 'adviser';
    }
    return null;
}

/** Section na puwedeng pamahalaan ng user (adviser, school head, SuperAdmin), o 403/404. */
function require_section(int $id, ?array $roles = null): array
{
    $u = require_login();
    $s = load_section($id);
    if (!$s) {
        abort(404, 'Walang ganitong section.');
    }
    $role = section_role($s, $u);
    if ($role === null || ($roles !== null && !in_array($role, $roles, true))) {
        abort(403, 'Wala kang pahintulot sa section na ito.');
    }
    $s['my_role'] = $role;
    return $s;
}

/** Section para sa isang SF form, ayon sa 'access' sa sf_config. */
function require_section_for_form(string $form, int $id): array
{
    return require_section($id, sf_config()['access'][$form]);
}

/** Paaralan para sa school-level na form (SF4, SF6, SF7). */
function require_school_for_form(string $form, int $schoolId): array
{
    $u = require_login();
    $sc = q('SELECT * FROM schools WHERE id = ?', [$schoolId])->fetch();
    if (!$sc || $sc['level'] !== 'k12') {
        abort(404, 'Walang ganitong K-12 na paaralan.');
    }
    $role = is_admin($u) ? 'admin' : (is_school_head($u) && (int)$u['school_id'] === $schoolId ? 'head' : null);
    if ($role === null || !in_array($role, sf_config()['access'][$form], true)) {
        abort(403, 'Wala kang pahintulot sa form na ito.');
    }
    return $sc;
}

/** Mga section na nakikita ng user (para sa mga listahan at filter). */
function sections_for_user(array $u, ?string $sy = null, ?int $schoolId = null): array
{
    $sql = "SELECT se.*, sc.name AS school_name, u.full_name AS adviser_name,
                   (SELECT COUNT(*) FROM enrolments e WHERE e.section_id = se.id) AS learner_count
            FROM sections se JOIN schools sc ON sc.id = se.school_id LEFT JOIN users u ON u.id = se.adviser_id
            WHERE sc.level = 'k12'";
    $p = [];
    if (is_admin($u)) {
        if ($schoolId) {
            $sql .= ' AND se.school_id = ?';
            $p[] = $schoolId;
        }
    } elseif (is_school_head($u)) {
        $sql .= ' AND se.school_id = ?';
        $p[] = (int)$u['school_id'];
    } else {
        $sql .= ' AND (se.adviser_id = ? OR (se.adviser_id IS NULL AND se.created_by = ? AND se.school_id = ?))';
        array_push($p, (int)$u['id'], (int)$u['id'], (int)$u['school_id']);
    }
    if ($sy) {
        $sql .= ' AND se.school_year = ?';
        $p[] = $sy;
    }
    $rows = q($sql . ' ORDER BY se.school_year DESC, sc.name, se.name', $p)->fetchAll();
    usort($rows, fn($a, $b) => [$b['school_year'], $a['school_name'], grade_sort($a['grade_level']), $a['name']]
        <=> [$a['school_year'], $b['school_name'], grade_sort($b['grade_level']), $b['name']]);
    return $rows;
}

function grade_sort(string $g): int
{
    return $g === 'K' ? 0 : (int)$g;
}

function section_title(array $s): string
{
    return grade_label($s['grade_level']) . ' - ' . $s['name'];
}

/** Mga learner ng section kasama ang enrolment: lalaki muna, tapos babae, ayon sa apelyido. */
function section_learners(int $sectionId): array
{
    return q("SELECT st.*, e.id AS enrol_id, e.status, e.entry_code, e.date_enrolled, e.effective_date, e.remarks AS enrol_remarks
              FROM enrolments e JOIN students st ON st.id = e.student_id
              WHERE e.section_id = ?
              ORDER BY st.sex = 'F', st.last_name, st.first_name, st.middle_name", [$sectionId])->fetchAll();
}

function enrol_exited(array $e): bool
{
    return in_array($e['status'], ['transferred_out', 'dropped', 'nls'], true);
}

/** Kabilang ba ang learner sa klase sa petsang ito? */
function enrol_active_on(array $e, string $date): bool
{
    if ($e['date_enrolled'] > $date) {
        return false;
    }
    return !(enrol_exited($e) && $e['effective_date'] !== null && $e['effective_date'] <= $date);
}

/** Code at detalye para sa REMARKS ng SF1/SF2 (hal. "T/O 09/15/2026 - lumipat sa ..."). */
function enrol_remark(array $e): string
{
    $codes = sf_config()['enrol_status'];
    $parts = [];
    if ($e['entry_code'] !== '') {
        $parts[] = $e['entry_code'] . ' ' . fmt_date($e['date_enrolled']);
    }
    if (enrol_exited($e)) {
        $parts[] = $codes[$e['status']][1] . ' ' . fmt_date($e['effective_date']);
    }
    $txt = implode('; ', $parts);
    if ($e['enrol_remarks'] !== '') {
        $txt .= ($txt !== '' ? ' - ' : '') . $e['enrol_remarks'];
    }
    return $txt;
}

/** M/F/T na bilang mula sa listahan gamit ang filter. */
function count_mf(array $rows, ?callable $filter = null): array
{
    $c = ['M' => 0, 'F' => 0, 'T' => 0];
    foreach ($rows as $r) {
        if ($filter === null || $filter($r)) {
            $c[$r['sex']]++;
            $c['T']++;
        }
    }
    return $c;
}

/* ---------- Pag-print ---------- */

/** Bar sa itaas ng print view: bumalik, i-print, i-download. */
function sf_print_bar(string $form, array $params, string $note = ''): void
{
    $qs = http_build_query($params + ['format' => 'xlsx']);
    echo '<div class="print-bar no-print">';
    echo '<a class="btn btn-light" href="school_forms.php?' . h(http_build_query(array_intersect_key($params, ['section' => 1, 'school' => 1, 'sy' => 1, 'month' => 1]))) . '">&larr; School Forms</a>';
    echo '<button class="btn" type="button" onclick="window.print()">I-print / I-save bilang PDF</button>';
    echo '<a class="btn btn-gold" href="' . h($form) . '.php?' . h($qs) . '">I-download (Excel)</a>';
    if ($note !== '') {
        echo '<span class="muted small">' . h($note) . '</span>';
    }
    echo '</div>';
}

/** Babala sa itaas ng print view kapag may kulang na datos. Hindi kasama sa print. */
function sf_warnings(array $missing): void
{
    if (!$missing) {
        return;
    }
    echo '<div class="warn-box no-print"><strong>Kulang pa:</strong><ul>';
    foreach (array_slice($missing, 0, 40) as $m) {
        echo '<li>' . h($m) . '</li>';
    }
    if (count($missing) > 40) {
        echo '<li>... at ' . (count($missing) - 40) . ' pa.</li>';
    }
    echo '</ul></div>';
}

/** Mga field ng header ng form: label => value. */
function sf_header_pairs(array $school, ?array $section = null, array $extra = []): array
{
    $p = [
        'School Name' => $school['school_name'] ?? $school['name'],
        'School ID' => $school['school_code'],
        'Region' => $school['region'],
        'Division' => $school['division'],
        'District' => $school['district'],
    ];
    if ($section) {
        $p['School Year'] = $section['school_year'];
        $p['Grade Level'] = grade_label($section['grade_level']);
        $p['Section'] = $section['name'];
    }
    return $p + $extra;
}

function sf_title_block(string $title, string $sub, array $pairs): void
{
    echo '<h1 class="sf-title">' . h($title) . '</h1>';
    echo '<p class="sf-sub">' . h($sub) . '</p>';
    echo '<div class="sf-head">';
    foreach ($pairs as $label => $value) {
        echo '<div class="f"><b>' . h($label) . '</b><span>' . h($value) . '</span></div>';
    }
    echo '</div>';
}

function sf_signature(array $blocks): void
{
    echo '<div class="sig">';
    foreach ($blocks as [$lead, $name, $cap]) {
        echo '<div><div>' . h($lead) . '</div><div class="line">' . h($name) . '</div><div class="cap">' . h($cap) . '</div></div>';
    }
    echo '</div>';
}

/* ---------- Ugnayan ng subject class at section ---------- */

/**
 * Hinihila ang mga learner ng section papunta sa learner list ng subject class.
 * Ang dati nang learner na kapareho ng pangalan ay ikinakabit lang (hindi dinodoble).
 * Ibinabalik ang [nadagdag, naikabit].
 */
function sync_class_with_section(int $classId, int $sectionId): array
{
    $students = q("SELECT st.id, st.last_name, st.first_name, st.middle_name, st.sex
                   FROM enrolments e JOIN students st ON st.id = e.student_id
                   WHERE e.section_id = ? AND e.status NOT IN ('transferred_out','dropped','nls')", [$sectionId])->fetchAll();
    $existing = q('SELECT id, student_id, last_name, first_name FROM learners WHERE class_id = ?', [$classId])->fetchAll();
    $byStudent = [];
    $byName = [];
    foreach ($existing as $l) {
        if ($l['student_id']) {
            $byStudent[(int)$l['student_id']] = true;
        } else {
            $byName[mb_strtolower($l['last_name'] . '|' . $l['first_name'])] = (int)$l['id'];
        }
    }
    $added = 0;
    $linked = 0;
    foreach ($students as $s) {
        if (isset($byStudent[(int)$s['id']])) {
            continue;
        }
        $key = mb_strtolower($s['last_name'] . '|' . $s['first_name']);
        if (isset($byName[$key])) {
            q('UPDATE learners SET student_id = ?, middle_name = ?, sex = ? WHERE id = ?', [$s['id'], $s['middle_name'], $s['sex'], $byName[$key]]);
            unset($byName[$key]);
            $linked++;
        } else {
            q('INSERT INTO learners (class_id, student_id, last_name, first_name, middle_name, sex) VALUES (?,?,?,?,?,?)',
                [$classId, $s['id'], $s['last_name'], $s['first_name'], $s['middle_name'], $s['sex']]);
            $added++;
        }
    }
    return [$added, $linked];
}

/** Pagkatapos magdagdag ng learner sa section: i-update ang lahat ng naka-link na subject class. */
function sync_section_classes(int $sectionId): void
{
    foreach (q('SELECT id FROM classes WHERE section_id = ?', [$sectionId])->fetchAll(PDO::FETCH_COLUMN) as $cid) {
        sync_class_with_section((int)$cid, $sectionId);
    }
}

/** Pamagat at mga tab ng "Aking Advisory" para sa isang section. */
function advisory_nav(array $section, string $current): void
{
    $id = (int)$section['id'];
    $tabNames = ['advisory_students.php' => 'Learners', 'advisory_subjects.php' => 'Subjects', 'advisory_attendance.php' => 'Attendance', 'advisory_health.php' => 'Health', 'advisory_books.php' => 'Mga Aklat',
        'advisory_values.php' => 'Core Values', 'advisory_reading.php' => 'Reading', 'advisory_behavior.php' => 'Behavior', 'advisory_remedial.php' => 'Remedial'];
    breadcrumb([[$section['school_name'], 'advisory.php?list=1'], [section_title($section), 'advisory_students.php?section=' . $id], [$tabNames[$current] ?? '', null]]);
    echo '<div class="head-row"><div><h1>' . h(section_title($section)) . '</h1><p class="muted" style="margin:0">SY ' . h($section['school_year'])
        . ' · Adviser: ' . h($section['adviser_name'] ?? 'wala pa') . ' · ' . h($section['school_name']) . '</p></div>'
        . '<div class="actions"><a class="btn btn-gold" href="school_forms.php?section=' . $id . '">School Forms</a><a class="btn btn-light" href="advisory.php?list=1">&larr; Mga section</a></div></div>';
    $tabs = [
        'advisory_students.php' => 'Learners', 'advisory_subjects.php' => 'Subjects', 'advisory_attendance.php' => 'Attendance', 'advisory_health.php' => 'Health',
        'advisory_books.php' => 'Mga Aklat', 'advisory_values.php' => 'Core Values', 'advisory_reading.php' => 'Reading', 'advisory_behavior.php' => 'Behavior', 'advisory_remedial.php' => 'Remedial',
    ];
    $links = [];
    foreach ($tabs as $page => $label) {
        $links[$page . '?section=' . $id] = $label;
    }
    tabs($links, $current . '?section=' . $id);
}

/** Mga learner ng maraming section sa isang query: [section_id => [hanay, ...]]. */
function learners_by_section(array $sectionIds): array
{
    $out = array_fill_keys($sectionIds, []);
    if (!$sectionIds) {
        return $out;
    }
    foreach (q('SELECT st.id, st.last_name, st.first_name, st.middle_name, st.name_ext, st.sex, e.section_id, e.status, e.entry_code,
                       e.date_enrolled, e.effective_date, e.remarks AS enrol_remarks
                FROM enrolments e JOIN students st ON st.id = e.student_id WHERE e.section_id IN (' . in_marks($sectionIds) . ")
                ORDER BY st.sex = 'F', st.last_name, st.first_name", $sectionIds) as $r) {
        $out[(int)$r['section_id']][] = $r;
    }
    return $out;
}

/** Mga section ng isang paaralan at school year, nakaayos ayon sa grade. */
function school_sections(int $schoolId, string $sy): array
{
    $rows = q('SELECT se.*, u.full_name AS adviser_name FROM sections se LEFT JOIN users u ON u.id = se.adviser_id
               WHERE se.school_id = ? AND se.school_year = ?', [$schoolId, $sy])->fetchAll();
    usort($rows, fn($a, $b) => [grade_sort($a['grade_level']), $a['name']] <=> [grade_sort($b['grade_level']), $b['name']]);
    return $rows;
}

/** School year para sa school-level na form: mula sa ?sy= o ang kasalukuyan ng paaralan. */
function sf_school_year(array $school): string
{
    $sy = get_str('sy', 9);
    return valid_sy($sy) ? $sy : ($school['current_sy'] ?: default_sy());
}

function pct2(?float $n): string
{
    return $n === null ? '' : number_format($n, 2, '.', '');
}
