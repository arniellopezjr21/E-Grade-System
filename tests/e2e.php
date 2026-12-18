<?php
/**
 * End-to-end test. Patakbuhin pagkatapos ng seed:
 *   php tests/seed.php && php tests/e2e.php
 * Nagbubukas ito ng lokal na server, nagla-login bilang bawat role, at binubuksan ang bawat page at Excel export.
 * Sinusuri: walang PHP error, tamang mga kabuuan (SF2, SF4, SF5, SF6), at naka-block ang maling role.
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit('CLI lang.'); }
$root = dirname(__DIR__);
$config = getenv('EGRADE_CONFIG') ?: __DIR__ . '/config.test.php';
$ids = json_decode((string)file_get_contents(__DIR__ . '/out/ids.json'), true);
$cfg = require $config;
$pdo = new PDO("mysql:host={$cfg['db_host']};port={$cfg['db_port']};dbname={$cfg['db_name']};charset=utf8mb4", $cfg['db_user'], $cfg['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
if (strpos($cfg['db_name'], 'test') === false) { exit("Para lang sa test database.\n"); }
$port = 8765;
$base = "http://127.0.0.1:$port/";
$server = proc_open(['php', '-S', "127.0.0.1:$port", '-t', $root], [1 => ['file', __DIR__ . '/out/server.log', 'w'], 2 => ['file', __DIR__ . '/out/server.log', 'a']], $pipes, $root, ['EGRADE_CONFIG' => $config, 'PATH' => getenv('PATH')]);
register_shutdown_function(function () use ($server) { proc_terminate($server); });
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) { usleep(100000); }

$pass = 0;
$fails = [];
function check(string $name, bool $ok, string $detail = ''): void
{
    global $pass, $fails;
    if ($ok) { $pass++; } else { $fails[] = $name . ($detail !== '' ? ' -> ' . $detail : ''); echo "  FAIL: $name" . ($detail !== '' ? " -> $detail" : '') . "\n"; }
}

final class Client
{
    private string $jar;
    public int $status = 0;
    public string $type = '';
    public function __construct(private string $base) { $this->jar = tempnam(sys_get_temp_dir(), 'jar'); }
    public function request(string $path, ?array $post = null, array $headers = []): string
    {
        $ch = curl_init($this->base . $path);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar, CURLOPT_FOLLOWLOCATION => false, CURLOPT_HTTPHEADER => $headers]);
        if ($post !== null) { curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post)); }
        $body = (string)curl_exec($ch);
        $this->status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $this->type = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        curl_close($ch);
        return $body;
    }
    public function get(string $path): string { return $this->request($path); }
    public function csrf(string $page = 'index.php'): string
    {
        preg_match('/name="csrf" value="([a-f0-9]+)"/', $this->get($page), $m);
        return $m[1] ?? '';
    }
    public function post(string $path, array $fields, bool $withCsrf = true): string
    {
        if ($withCsrf) { $fields['csrf'] = $this->csrf(); }
        return $this->request($path, $fields);
    }
    public function upload(string $path, array $fields, string $field, string $file, string $name): string
    {
        $fields['csrf'] = $this->csrf();
        $ch = curl_init($this->base . $path);
        $fields[$field] = new CURLFile($file, 'application/octet-stream', $name);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar, CURLOPT_POSTFIELDS => $fields]);
        $body = (string)curl_exec($ch);
        $this->status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        return $body;
    }
    public function login(string $user, string $pw): bool
    {
        $this->request('login.php', ['csrf' => $this->csrf('login.php'), 'username' => $user, 'password' => $pw]);
        return $this->status === 302;
    }
}
function has_php_error(string $body): ?string
{
    return preg_match('/(<b>(Warning|Notice|Deprecated|Fatal error|Parse error)<\/b>|Uncaught |Stack trace:|(Warning|Notice|Deprecated|Fatal error): )[^\n]{0,200}/', $body, $m) ? strip_tags($m[0]) : null;
}
/** Teksto ng page: walang tag at pinag-isa ang mga puwang. */
function text_of(string $html): string
{
    $html = preg_replace('/<(script|style)\b.*?<\/\1>/s', ' ', $html);
    $text = html_entity_decode(strip_tags(str_replace('<', ' <', $html)), ENT_QUOTES);
    return trim(preg_replace('/\s+/', ' ', str_replace("\u{00A0}", ' ', $text)));
}
/** Teksto ng lahat ng sheet ng xlsx, o null kapag hindi wastong file. */
function xlsx_text(string $bin): ?string
{
    if (substr($bin, 0, 2) !== 'PK') { return null; }
    $tmp = tempnam(sys_get_temp_dir(), 'xl');
    file_put_contents($tmp, $bin);
    $zip = new ZipArchive();
    if ($zip->open($tmp) !== true) { return null; }
    // Basahin ang bawat cell nang sunod-sunod; ang mga text ay nasa sharedStrings.
    $shared = [];
    $ss = $zip->getFromName('xl/sharedStrings.xml');
    if ($ss !== false && preg_match_all('#<si>(.*?)</si>#s', $ss, $m)) { foreach ($m[1] as $si) { $shared[] = text_of($si); } }
    $out = '';
    for ($n = 1; ($xml = $zip->getFromName("xl/worksheets/sheet$n.xml")) !== false; $n++) {
        preg_match_all('#<c\b([^>]*?)(?:/>|>(.*?)</c>)#s', $xml, $cells, PREG_SET_ORDER);
        foreach ($cells as $cell) {
            $inner = $cell[2] ?? '';
            if (!preg_match('#<v>(.*?)</v>#s', $inner, $v)) { $val = text_of($inner); }
            elseif (strpos($cell[1], 't="s"') !== false) { $val = $shared[(int)$v[1]] ?? ''; }
            else { $val = html_entity_decode($v[1], ENT_QUOTES); }
            if ($val !== '') { $out .= ' ' . $val; }
        }
    }
    $zip->close();
    unlink($tmp);
    return $out;
}

$users = ['admin', 'head_a', 'adviser1', 'adviser2', 'teacher3', 'college1', 'head_c', 'adviser_c'];
$c = [];
foreach ($users as $name) {
    $c[$name] = new Client($base);
    check("login $name", $c[$name]->login($name, $ids['password']));
}
$g7 = $ids['g7']; $g11 = $ids['g11']; $A = $ids['A']; $C = $ids['C'];
$m1 = $ids['M']['1'];

/* ---------- 1. Bawat page para sa mga role na dapat makakita: 200 at walang PHP error ---------- */
echo "1. Mga page at Excel export\n";
$sectionForms = ['sf1' => "section=$g7", 'sf2' => "section=$g7&month=2026-06", 'sf3' => "section=$g7", 'sf5' => "section=$g7", 'sf8' => "section=$g7",
    'sf9' => "section=$g7&student=$m1", 'sf10' => "section=$g7&student=$m1"];
$schoolForms = ['sf4' => "school=$A&sy=2026-2027&month=2026-06", 'sf6' => "school=$A&sy=2026-2027", 'sf7' => "school=$A&sy=2026-2027"];
$access = sf_access();
function sf_access(): array { return (require dirname(__DIR__) . '/inc/sf_config.php')['access']; }
$roleUser = ['admin' => 'admin', 'head' => 'head_a', 'adviser' => 'adviser1'];
$pages = [];
foreach ($sectionForms + $schoolForms as $form => $qs) {
    foreach ($access[$form] as $role) {
        if (isset($schoolForms[$form]) && $role === 'adviser') { continue; }
        $pages[] = [$roleUser[$role], "$form.php?$qs", true];
    }
}
foreach (['sf5a' => "section=$g11&semester=1", 'sf5a ' => "section=$g11&semester=2", 'sf5b' => "section=$g11"] as $form => $qs) {
    $pages[] = ['head_a', trim($form) . ".php?$qs", true];
    $pages[] = ['adviser2', trim($form) . ".php?$qs", true];
}
$pages[] = ['adviser1', "sf9.php?section=$g7&all=1", true];
$pages[] = ['adviser1', "sf9.php?section=$g7", false];
$pages[] = ['adviser1', "sf10.php?section=$g7", false];
foreach (['index.php', 'classes.php', 'classes.php?add=1', 'school_forms.php', "school_forms.php?section=$g7", "advisory_students.php?section=$g7",
             "advisory_students.php?section=$g7&status=1", "advisory_sheet.php?section=$g7", "student.php?section=$g7", "student.php?section=$g7&id=$m1", "advisory_import.php?section=$g7",
             "advisory_attendance.php?section=$g7&month=2026-06", "advisory_attendance.php?section=$g7&month=2026-07", "advisory_health.php?section=$g7",
             "advisory_books.php?section=$g7", "advisory_values.php?section=$g7&term=2", "advisory_remedial.php?section=$g7", "sf10_edit.php?section=$g7&student=$m1", 'password.php'] as $p) {
    $pages[] = ['adviser1', $p, false];
}
foreach (['index.php', 'schools.php', 'schools.php?add=1', "schools.php?edit=$A", 'users.php', 'users.php?add=1', 'users.php?edit=2', 'sections.php', 'sections.php?add=1',
             "sections.php?edit=$g7", 'personnel.php', 'personnel.php?add=1', 'personnel.php?edit=2', 'migrate.php', 'advisory.php', 'school_forms.php', 'classes.php',
             "class.php?id={$ids['old']}&view=grades", "class.php?id={$ids['col']}&view=grades"] as $p) {
    $pages[] = ['admin', $p, false];
}
foreach (['index.php', 'sections.php', 'personnel.php', 'advisory.php', 'school_forms.php', "advisory_students.php?section=$g11"] as $p) { $pages[] = ['head_a', $p, false]; }
foreach (['learners', 'items', 'scores', 'grades', 'link'] as $v) { $pages[] = ['teacher3', "class.php?id={$ids['old']}&view=$v", false]; }
foreach (['index.php', 'classes.php', "class.php?id={$ids['col']}&view=grades", "class.php?id={$ids['col']}&view=scores"] as $p) { $pages[] = ['college1', $p, false]; }
$pages[] = ['teacher3', 'school_forms.php', false];
$pages[] = ['teacher3', 'advisory.php', false];
$c['adviser1']->get('advisory.php');
check('adviser na may isang section: diretso sa section niya', $c['adviser1']->status === 302);

foreach ($pages as [$who, $path, $xlsx]) {
    $body = $c[$who]->get($path);
    check("$who GET $path = 200", $c[$who]->status === 200, 'status ' . $c[$who]->status);
    $err = has_php_error($body);
    check("$who GET $path walang PHP error", $err === null, (string)$err);
    check("$who GET $path may laman", strlen($body) > 800 && strpos($body, '</html>') !== false);
    if ($xlsx) {
        $bin = $c[$who]->get($path . '&format=xlsx');
        $txt = xlsx_text($bin);
        check("$who XLSX $path", $c[$who]->status === 200 && $txt !== null && strpos($c[$who]->type, 'spreadsheetml') !== false, 'status ' . $c[$who]->status . ' type ' . $c[$who]->type . ' ' . substr(text_of($bin), 0, 150));
        check("$who XLSX $path may pamagat ng form", $txt !== null && stripos($txt, 'School Form') !== false);
    }
}

/* ---------- 2. Access: maling role = 403 ---------- */
echo "2. Access blocking\n";
$deny = [];
foreach ($sectionForms as $form => $qs) {
    foreach (['adviser2', 'teacher3', 'college1', 'head_c', 'adviser_c'] as $who) { $deny[] = [$who, "$form.php?$qs"]; $deny[] = [$who, "$form.php?$qs&format=xlsx"]; }
    if (!in_array('admin', $access[$form], true)) { $deny[] = ['admin', "$form.php?$qs"]; $deny[] = ['admin', "$form.php?$qs&format=xlsx"]; }
}
foreach ($schoolForms as $form => $qs) {
    foreach (['adviser1', 'teacher3', 'college1', 'head_c', 'adviser_c'] as $who) { $deny[] = [$who, "$form.php?$qs"]; $deny[] = [$who, "$form.php?$qs&format=xlsx"]; }
}
foreach (['sf5a', 'sf5b'] as $form) { foreach (['adviser1', 'admin', 'teacher3', 'head_c'] as $who) { $deny[] = [$who, "$form.php?section=$g11"]; } }
foreach (['advisory_sheet', 'advisory_students', 'advisory_import', 'advisory_attendance', 'advisory_health', 'advisory_books', 'advisory_values', 'advisory_remedial', 'student'] as $p) {
    foreach (['adviser2', 'teacher3', 'college1', 'head_c', 'adviser_c'] as $who) { $deny[] = [$who, "$p.php?section=$g7"]; }
}
foreach (['adviser2', 'teacher3', 'head_c'] as $who) { $deny[] = [$who, "sf10_edit.php?section=$g7&student=$m1"]; $deny[] = [$who, "school_forms.php?section=$g7"]; }
foreach (['schools.php', 'users.php', 'migrate.php'] as $p) { foreach (['head_a', 'adviser1', 'teacher3', 'college1'] as $who) { $deny[] = [$who, $p]; } }
foreach (['sections.php', 'personnel.php'] as $p) { foreach (['adviser1', 'teacher3', 'college1'] as $who) { $deny[] = [$who, $p]; } }
foreach (['school_forms.php', 'advisory.php'] as $p) { $deny[] = ['college1', $p]; }
foreach (['adviser1', 'head_a', 'college1', 'adviser2'] as $who) { $deny[] = [$who, "class.php?id={$ids['old']}"]; }
$deny[] = ['teacher3', "class.php?id={$ids['col']}"];
$deny[] = ['head_c', "sections.php?edit=$g7"];
$deny[] = ['head_c', 'personnel.php?edit=2'];
foreach ($deny as [$who, $path]) {
    $body = $c[$who]->get($path);
    check("$who GET $path = 403", $c[$who]->status === 403, 'status ' . $c[$who]->status);
    check("$who GET $path walang datos", strpos($body, 'Aquino') === false && substr($body, 0, 2) !== 'PK');
}
// SF5A/5B sa section na hindi SHS
$c['adviser1']->get("sf5a.php?section=$g7");
check('SF5A sa Grade 7 = 404', $c['adviser1']->status === 404);
// Ang student ng ibang section ay hindi mabubuksan sa pamamagitan ng sariling section
$c['adviser2']->get("sf9.php?section=$g11&student=$m1");
check('adviser2: learner ng ibang section sa SF9 = 404', $c['adviser2']->status === 404);
$c['adviser2']->get("sf10.php?section=$g11&student=$m1");
check('adviser2: learner ng ibang section sa SF10 = 404', $c['adviser2']->status === 404);
// Walang login
$anon = new Client($base);
$anon->get("sf1.php?section=$g7");
check('walang login = redirect sa login', $anon->status === 302);

// Mga POST ng maling role
$before = (int)$pdo->query('SELECT COUNT(*) FROM attendance')->fetchColumn();
$c['adviser2']->post('advisory_attendance.php', ['section' => $g7, 'month' => '2026-06', 'action' => 'mark', 'student' => $m1, 'day' => '2026-06-01', 'status' => 'absent']);
check('adviser2 POST attendance sa ibang section = 403', $c['adviser2']->status === 403, 'status ' . $c['adviser2']->status);
$c['teacher3']->post('student.php', ['section' => $g7, 'lrn' => '111111111111', 'last_name' => 'Hack', 'first_name' => 'Er', 'sex' => 'M', 'status' => 'enrolled', 'date_enrolled' => '2026-06-01']);
check('teacher3 POST student sa section = 403', $c['teacher3']->status === 403);
$c['head_c']->post('sections.php', ['id' => $g7, 'school_id' => $C, 'school_year' => '2026-2027', 'grade_level' => '7', 'name' => 'Nakaw']);
check('head_c POST edit ng section ng ibang paaralan = 403', $c['head_c']->status === 403);
$c['head_a']->post('users.php', ['username' => 'bagong_head', 'full_name' => 'X', 'role' => 'school_head', 'school_id' => $A, 'password' => 'Sample-Pass-2026', 'active' => 1]);
check('head_a POST gumawa ng user = 403 (SuperAdmin lang)', $c['head_a']->status === 403);
$c['adviser1']->post('advisory_attendance.php', ['section' => $g7, 'month' => '2026-06', 'action' => 'mark', 'student' => $m1, 'day' => '2026-06-01', 'status' => 'absent'], false);
check('POST na walang CSRF token = 419', $c['adviser1']->status === 419, 'status ' . $c['adviser1']->status);
$c['adviser1']->post('advisory_attendance.php', ['section' => $g7, 'month' => '2026-06', 'action' => 'mark', 'student' => $ids['M11']['1'], 'day' => '2026-06-01', 'status' => 'absent']);
check('adviser1: attendance ng learner na wala sa section = tinanggihan', $c['adviser1']->status === 302 || $c['adviser1']->status === 422, 'status ' . $c['adviser1']->status);
$c['adviser1']->post('advisory_attendance.php', ['section' => $g7, 'month' => '2026-06', 'action' => 'mark', 'student' => $m1, 'day' => '2026-06-12', 'status' => 'absent']);
check('adviser1: attendance sa holiday = tinanggihan', $c['adviser1']->status === 302 || $c['adviser1']->status === 422);
check('walang nabago sa attendance pagkatapos ng mga maling POST', (int)$pdo->query('SELECT COUNT(*) FROM attendance')->fetchColumn() === $before);
check('walang nagawang user o section ng maling role', (int)$pdo->query("SELECT COUNT(*) FROM users WHERE username = 'bagong_head'")->fetchColumn() === 0
    && (int)$pdo->query("SELECT COUNT(*) FROM sections WHERE name = 'Nakaw'")->fetchColumn() === 0
    && (int)$pdo->query("SELECT COUNT(*) FROM students WHERE lrn = '111111111111'")->fetchColumn() === 0);

/* ---------- 3. Mga kabuuan ---------- */
echo "3. Mga kabuuan\n";
$has = function (string $name, string $text, string $needle): void { check($name, strpos($text, $needle) !== false, "hinahanap: \"$needle\""); };
// SF2, Grade 7 - Rizal, Hunyo 2026 (21 araw ng klase). Kinuwenta nang mano-mano; tingnan ang README ng tests.
$sf2 = text_of($c['adviser1']->get("sf2.php?section=$g7&month=2026-06"));
$has('SF2 araw ng klase', $sf2, 'No. of Days of Classes: 21');
$has('SF2 enrolment 1st Friday', $sf2, 'Enrolment as of (1st Friday of the School Year) 11 9 20');
$has('SF2 late enrolment', $sf2, 'Late Enrollment during the month (beyond cut-off) 0 1 1');
$has('SF2 registered', $sf2, 'Registered Learners as of end of the month 9 11 20');
$has('SF2 % enrolment', $sf2, 'Percentage of Enrolment as of end of the month 81.82 122.22 100.00');
$has('SF2 ADA', $sf2, 'Average Daily Attendance 10.14 10.19 20.33');
$has('SF2 % attendance', $sf2, 'Percentage of Attendance for the month 112.70 92.64 101.67');
$has('SF2 5 magkakasunod', $sf2, 'Number of students absent for 5 consecutive days 1 0 1');
$has('SF2 drop out', $sf2, 'Drop out 1 0 1');
$has('SF2 transferred out', $sf2, 'Transferred out 1 0 1');
$has('SF2 transferred in', $sf2, 'Transferred in 0 1 1');
$has('SF2 pangalan ng 5 araw na absent', $sf2, 'Absent for 5 consecutive days: Aquino, Andres');
$has('SF1 xlsx petsa ay mm/dd/yyyy na teksto', (string)xlsx_text($c['adviser1']->get("sf1.php?section=$g7&format=xlsx")), '01/15/2013');
$sf2x = (string)xlsx_text($c['adviser1']->get("sf2.php?section=$g7&month=2026-06&format=xlsx"));
$has('SF2 xlsx ADA', $sf2x, 'Average Daily Attendance 10.14 10.19 20.33');
// SF4
$sf4 = text_of($c['head_a']->get("sf4.php?school=$A&sy=2026-2027&month=2026-06"));
$has('SF4 Rizal', $sf4, 'Grade 7 Rizal Ana R. Cruz 9 11 20 10.14 10.19 20.33 112.70 92.64 101.67 0 0 0 1 0 1 1 0 1 0 0 0 1 0 1 1 0 1 0 0 0 0 1 1 0 1 1');
$has('SF4 Bonifacio', $sf4, 'Grade 11 Bonifacio Ben T. Reyes 9 9 18 9.00 8.86 17.86 100.00 98.41 99.21');
$has('SF4 kabuuan', $sf4, 'TOTAL 18 20 38 19.14 19.05 38.19 106.35 95.24 100.50 0 0 0 1 0 1 1 0 1 0 0 0 1 0 1 1 0 1 0 0 0 0 1 1 0 1 1');
$sf4x = (string)xlsx_text($c['head_a']->get("sf4.php?school=$A&sy=2026-2027&month=2026-06&format=xlsx"));
$has('SF4 xlsx kabuuan', $sf4x, 'TOTAL 18 20 38 19.14 19.05 38.19');
// SF5, Grade 7
$sf5 = text_of($c['adviser1']->get("sf5.php?section=$g7"));
$has('SF5 promoted', $sf5, 'PROMOTED 6 9 15');
$has('SF5 remedial', $sf5, 'CONDITIONAL 1 1 2');
$has('SF5 retained', $sf5, 'RETAINED 1 1 2');
$has('SF5 Outstanding', $sf5, 'Outstanding (90-100) 2 4 6');
$has('SF5 Very Satisfactory', $sf5, 'Very Satisfactory (85-89) 0 0 0');
$has('SF5 Satisfactory', $sf5, 'Satisfactory (80-84) 4 4 8');
$has('SF5 Fairly Satisfactory', $sf5, 'Fairly Satisfactory (75-79) 1 2 3');
$has('SF5 Did Not Meet Expectations', $sf5, 'Did Not Meet Expectations (74 and below) 1 1 2');
$has('SF5 isang bagsak', $sf5, 'Hernandez, Hector, Sample 81 CONDITIONAL Mathematics');
$has('SF5 tatlong bagsak', $sf5, 'Ilagan, Isidro, Sample 74 RETAINED English, Mathematics, Science');
$has('SF5 MAPEH ay average ng mga bahagi (pasado)', $sf5, 'Javier, Julio, Sample 81 PROMOTED');
$has('SF5 kulang na marka = blangko, hindi zero', $sf5, 'Katigbak, Kiko, Sample Science (incomplete)');
$has('SF5 babala sa kulang', $sf5, 'Kulang pa: Science, Term 3: 1 mag-aaral ang wala pang marka (Katigbak)');
check('SF5 hindi kasama ang T/O at DRP', strpos($sf5, 'Domingo, Diego') === false && strpos($sf5, 'Estrada, Emilio') === false);
$has('SF5 bilang ng learner', $sf5, '20 <=== COMBINED');
// SF6
$sf6 = text_of($c['head_a']->get("sf6.php?school=$A&sy=2026-2027"));
$has('SF6 promoted', $sf6, 'PROMOTED 6 9 15 8 9 17 14 18 32');
$has('SF6 remedial', $sf6, 'CONDITIONAL 1 1 2 1 0 1 2 1 3');
$has('SF6 retained', $sf6, 'RETAINED 1 1 2 0 0 0 1 1 2');
$has('SF6 Outstanding', $sf6, 'Outstanding (90-100) 2 4 6 0 0 0 2 4 6');
$has('SF6 Very Satisfactory', $sf6, 'Very Satisfactory (85-89) 0 0 0 8 9 17 8 9 17');
$has('SF6 Satisfactory', $sf6, 'Satisfactory (80-84) 4 4 8 1 0 1 5 4 9');
$has('SF6 kabuuan', $sf6, 'TOTAL 8 11 19 9 9 18 17 20 37');
$sf6x = (string)xlsx_text($c['admin']->get("sf6.php?school=$A&sy=2026-2027&format=xlsx"));
$has('SF6 xlsx promoted', $sf6x, 'PROMOTED 6 9 15 8 9 17 14 18 32');
// SF5A
$sf5a = text_of($c['adviser2']->get("sf5a.php?section=$g11&semester=1"));
$has('SF5A sem 1', $sf5a, 'COMPLETE 8 9 17 INCOMPLETE 1 0 1');
$sf5a2 = text_of($c['adviser2']->get("sf5a.php?section=$g11&semester=2"));
$has('SF5A sem 2', $sf5a2, 'COMPLETE 9 9 18 INCOMPLETE 0 0 0 REGULAR 8 9 17 IRREGULAR 1 0 1');
$sf5b = text_of($c['adviser2']->get("sf5b.php?section=$g11"));
$has('SF5B bilang', $sf5b, '17 <=== COMBINED');
// SF9 at SF10
$sf9 = text_of($c['adviser1']->get("sf9.php?section=$g7&student=$m1"));
$has('SF9 marka', $sf9, 'Filipino 95 95 95 95 Passed');
$has('SF9 MAPEH at mga bahagi', $sf9, 'MAPEH 95 95 95 95 Passed Music and Arts 95 95 95 95 Physical Education and Health 95 95 95 95');
$has('SF9 general average', $sf9, 'General Average 95 PROMOTED');
$has('SF9 award', $sf9, 'Award: With High Honors');
$has('SF9 attendance', $sf9, 'No. of school days 21 21 No. of days present 16 16 No. of days absent 5 5');
$has('SF9 core values', $sf9, "Expresses one's spiritual beliefs while respecting the spiritual beliefs of others SO AO AO");
$m10 = text_of($c['adviser1']->get("sf9.php?section=$g7&student={$ids['M']['10']}"));
$has('SF9 MAPEH: 72 at 78 = 75, pasado', $m10, 'MAPEH 75 75 75 75 Passed Music and Arts 72 72 72 72 Physical Education and Health 78 78 78 78');
$m11 = text_of($c['adviser1']->get("sf9.php?section=$g7&student={$ids['M']['11']}"));
check('SF9 kulang na term = blangko (walang 0)', (bool)preg_match('/Science 82 82 Araling Panlipunan/', $m11), substr($m11, (int)strpos($m11, 'Science'), 60));
$has('SF9 walang general average kapag kulang', $m11, 'General Average Descriptors');
$sf10 = text_of($c['adviser1']->get("sf10.php?section=$g7&student=$m1"));
$has('SF10 record mula sa ibang paaralan', $sf10, 'Sample Elementary School');
$has('SF10 block ng system', $sf10, 'Classified as Grade: Grade 7 Section: Rizal School Year: 2026-2027 Name of Adviser/Teacher: Ana R. Cruz');
check('SF10 nakaayos ayon sa school year', strpos($sf10, '2025-2026') < strpos($sf10, '2026-2027'));
$sf10r = text_of($c['adviser1']->get("sf10.php?section=$g7&student={$ids['M']['8']}"));
$has('SF10 remedial: (72 + 80) / 2 = 76', $sf10r, 'Mathematics 72 80 76 Passed');
// SF1, SF3, SF7, SF8
$sf1 = text_of($c['adviser1']->get("sf1.php?section=$g7"));
$has('SF1 lalaki', $sf1, '11 <=== TOTAL MALE');
$has('SF1 babae', $sf1, '11 <=== TOTAL FEMALE');
$has('SF1 BoSY/EoSY', $sf1, 'MALE 11 9 FEMALE 9 11 TOTAL 20 20');
$has('SF1 remark ng T/O', $sf1, 'T/O 06/22/2026 - Lumipat sa Sample Public School (P)');
$has('SF1 remark ng LE', $sf1, 'LE 06/10/2026 - Nagkasakit');
$has('SF1 edad sa 1st Friday', $sf1, 'Aquino, Andres, Sample M 01/15/2013 13');
$sf3 = text_of($c['adviser1']->get("sf3.php?section=$g7"));
$has('SF3 kabuuan', $sf3, 'TOTAL LEARNERS | TOTAL COPIES 22 3 22 0');
$sf7 = text_of($c['head_a']->get("sf7.php?school=$A"));
$has('SF7 teaching load', $sf7, 'Filipino 7 - Rizal M-F 7:30 AM 8:15 AM 450');
$has('SF7 advisory mula sa sections', $sf7, 'Adviser: Grade 7 - Rizal');
$has('SF7 buod ng pondo', $sf7, 'Administrative Aide Contractual Local School Board 0 1');
$sf8 = text_of($c['adviser1']->get("sf8.php?section=$g7"));
$has('SF8 kabuuang nasukat', $sf8, 'TOTAL ASSESSED 9 11 20');

/* ---------- 4. Mga gawain ng adviser (may bisa) ---------- */
echo "4. Pag-encode\n";
$a = $c['adviser1'];
$body = $a->post('student.php', ['section' => $g7, 'lrn' => '12345', 'last_name' => '', 'first_name' => 'Bago', 'sex' => 'M', 'status' => 'enrolled', 'date_enrolled' => '2026-06-01']);
check('maling LRN: ipinakita ang error nang inline', $a->status === 200 && strpos($body, 'Dapat eksaktong 12 numero ang LRN.') !== false && strpos($body, 'Ilagay ang apelyido.') !== false);
$dupe = $pdo->query('SELECT lrn FROM students WHERE id = ' . (int)$ids['M11']['1'])->fetchColumn();
$body = $a->post('student.php', ['section' => $g7, 'lrn' => $dupe, 'last_name' => 'Dobleng', 'first_name' => 'LRN', 'sex' => 'M', 'status' => 'enrolled', 'date_enrolled' => '2026-06-01']);
check('LRN na naka-enrol na: tinanggihan', $a->status === 200 && strpos($body, 'Naka-enrol na ang LRN na ito') !== false);
$a->post('student.php', ['section' => $g7, 'lrn' => '500000000001', 'last_name' => 'Bagong', 'first_name' => 'Lipat', 'sex' => 'F', 'birthdate' => '2013-05-05', 'status' => 'transferred_in', 'date_enrolled' => '2026-07-06', 'enrol_remarks' => 'Mula sa Sample School']);
check('nadagdag ang learner (T/I)', $a->status === 302, 'status ' . $a->status);
$newId = (int)$pdo->query("SELECT id FROM students WHERE lrn = '500000000001'")->fetchColumn();
check('hinila ang bagong learner sa mga naka-link na subject class', (int)$pdo->query("SELECT COUNT(*) FROM learners WHERE student_id = $newId")->fetchColumn() === 9);
$rows = "LRN\tLast Name\tFirst Name\tMiddle Name\tExt\tSex\tBirth Date\n500000000002\tImport\tUna\tX\t\tF\t03/04/2013\n500000000003\tImport\tDalawa\t\t\tLalaki\t2013-08-09\n";
$a->post('advisory_import.php', ['section' => $g7, 'rows' => $rows]);
check('import ng 2 hanay mula sa paste', $a->status === 302 && (int)$pdo->query("SELECT COUNT(*) FROM students WHERE last_name = 'Import'")->fetchColumn() === 2, 'status ' . $a->status);
$body = $a->post('advisory_import.php', ['section' => $g7, 'rows' => "500000000004\tOk\tIsa\t\t\tM\n12\tMali\tLrn\t\t\tM\n500000000004\tDoble\tLrn\t\t\tF\n"]);
check('import na may mali: walang na-save at may mensahe kada hanay', $a->status === 200 && strpos($body, 'Walang na-save.') !== false && strpos($body, 'Dapat eksaktong 12 numero ang LRN.') !== false
    && strpos($body, 'Nadoble ang LRN') !== false && (int)$pdo->query("SELECT COUNT(*) FROM students WHERE lrn = '500000000004'")->fetchColumn() === 0);
// SF1 sheet: i-edit ang isang hanay at magdagdag ng bago sa iisang save
$a->post('advisory_sheet.php', ['section' => $g7, 'payload' => json_encode([
    (string)$ids['F']['2'] => ['lrn' => $pdo->query('SELECT lrn FROM students WHERE id = ' . (int)$ids['F']['2'])->fetchColumn(), 'last_name' => 'Bautista', 'first_name' => 'Binago', 'sex' => 'f', 'birthdate' => '02/03/2013', 'religion' => 'Sample'],
    'n1' => ['lrn' => '500000000009', 'last_name' => 'Sheet', 'first_name' => 'Bago', 'sex' => 'M', 'birthdate' => '2013-09-09'],
    'n2' => ['lrn' => '', 'last_name' => '', 'first_name' => ''],
])]);
check('SF1 sheet: na-save ang edit at ang bagong hanay', $a->status === 302
    && $pdo->query('SELECT CONCAT(first_name, sex, birthdate) FROM students WHERE id = ' . (int)$ids['F']['2'])->fetchColumn() === 'BinagoF2013-02-03'
    && (int)$pdo->query("SELECT COUNT(*) FROM enrolments e JOIN students s ON s.id = e.student_id WHERE s.lrn = '500000000009' AND e.section_id = $g7 AND e.status = 'enrolled'")->fetchColumn() === 1, 'status ' . $a->status);
$body = $a->post('advisory_sheet.php', ['section' => $g7, 'payload' => json_encode(['n1' => ['lrn' => '123', 'last_name' => 'Mali', 'first_name' => 'Lrn', 'sex' => 'M'], 'n2' => ['lrn' => '500000000010', 'last_name' => 'Ok', 'first_name' => 'Sana', 'sex' => 'F']])]);
check('SF1 sheet na may mali: walang na-save, may mensahe sa cell', $a->status === 200 && strpos($body, 'Dapat eksaktong 12 numero ang LRN.') !== false && strpos($body, 'value="Sana"') !== false
    && (int)$pdo->query("SELECT COUNT(*) FROM students WHERE lrn = '500000000010'")->fetchColumn() === 0);
$a->post('advisory_sheet.php', ['section' => $g7, 'payload' => json_encode([(string)$ids['M11']['1'] => ['lrn' => '900001000023', 'last_name' => 'Nakaw', 'first_name' => 'X', 'sex' => 'M']])]);
check('SF1 sheet: hanay ng ibang section = 403', $a->status === 403, 'status ' . $a->status);
$c['adviser2']->post('advisory_sheet.php', ['section' => $g7, 'payload' => '{}']);
check('SF1 sheet: POST ng ibang adviser = 403', $c['adviser2']->status === 403);
$csrf = $a->csrf();
$json = $a->request('advisory_attendance.php', ['csrf' => $csrf, 'section' => $g7, 'month' => '2026-06', 'action' => 'mark', 'student' => $ids['M']['6'], 'day' => '2026-06-01', 'status' => 'tardy'], ['X-Requested-With: fetch']);
check('attendance toggle (AJAX)', $a->status === 200 && strpos($json, '"ok":true') !== false, $json);
$a->request('advisory_attendance.php', ['csrf' => $csrf, 'section' => $g7, 'month' => '2026-06', 'action' => 'mark', 'student' => $ids['M']['6'], 'day' => '2026-06-01', 'status' => 'present'], ['X-Requested-With: fetch']);
check('attendance ibinalik sa present', (int)$pdo->query('SELECT COUNT(*) FROM attendance')->fetchColumn() === $before);
$a->post('advisory_attendance.php', ['section' => $g7, 'month' => '2026-07', 'action' => 'weekdays']);
check('Hulyo: naitakda ang Lunes-Biyernes (23 araw)', (int)$pdo->query("SELECT COUNT(*) FROM school_days WHERE section_id = $g7 AND day LIKE '2026-07-%'")->fetchColumn() === 23);
$enrolId = (int)$pdo->query("SELECT id FROM enrolments WHERE student_id = $newId")->fetchColumn();
$body = $a->post('advisory_students.php', ['section' => $g7, 'enrol_id' => $enrolId, 'status' => 'dropped', 'effective_date' => '', 'remarks' => '']);
check('status na kulang ang petsa at dahilan: inline na error', $a->status === 200 && strpos($body, 'Ilagay ang petsa kung kailan ito nagkabisa.') !== false && strpos($body, 'Ilagay ang dahilan ng pag-drop.') !== false);
$a->post('advisory_students.php', ['section' => $g7, 'enrol_id' => $enrolId, 'status' => 'dropped', 'effective_date' => '2026-07-20', 'remarks' => 'b.1. Illness']);
check('status: dropped, nananatili ang T/I code', $pdo->query("SELECT CONCAT(status, '|', entry_code) FROM enrolments WHERE id = $enrolId")->fetchColumn() === 'dropped|T/I');
$a->post('advisory_health.php', ['section' => $g7, 'measured_on' => '2026-07-10', 'w' => [$ids['M']['1'] => '41'], 'h' => [$ids['M']['1'] => '1.50'], 'r' => [$ids['M']['1'] => '']]);
check('health: BMI 18.22 at kategorya', $pdo->query("SELECT CONCAT(bmi, '|', bmi_category, '|', hfa_category) FROM health_records WHERE measured_on = '2026-07-10'")->fetchColumn() === '18.22|Normal|Normal');
$body = $a->post('advisory_health.php', ['section' => $g7, 'measured_on' => '2026-07-11', 'w' => [$ids['M']['1'] => '41'], 'h' => [$ids['M']['1'] => '150'], 'r' => [$ids['M']['1'] => '']]);
check('health: tangkad na nasa cm ay tinanggihan', $a->status === 200 && strpos($body, 'Tangkad: sa metro') !== false);
$a->post('advisory_values.php', ['section' => $g7, 'term' => 2, 'v' => [$ids['F']['1'] => ['md1' => 'AO', 'mk1' => 'RO', 'xx' => 'AO']]]);
check('core values na-save (2, hindi 3)', (int)$pdo->query("SELECT COUNT(*) FROM sf9_values WHERE student_id = {$ids['F']['1']}")->fetchColumn() === 2);
// Subject teacher: i-link ang lumang klase? Hindi; gumawa ng bagong klase at i-link sa section
$t = $c['teacher3'];
$t->post('classes.php', ['subject' => 'Homeroom Guidance 7', 'school_year' => '2026-2027', 'grade_level' => '7', 'section_label' => '', 'semester' => '']);
check('teacher3 gumawa ng klase', $t->status === 302);
$newClass = (int)$pdo->query("SELECT id FROM classes WHERE subject = 'Homeroom Guidance 7'")->fetchColumn();
$body = $t->post('class.php', ['id' => $newClass, 'action' => 'save_link', 'section_id' => $g7, 'learning_area' => 'Filipino']);
check('dobleng learning area sa section: tinanggihan', $t->status === 200 && strpos($body, 'May ibang klase nang naka-link') !== false);
$body = $t->post('class.php', ['id' => $newClass, 'action' => 'save_link', 'section_id' => $ids['secC'], 'learning_area' => 'Filipino']);
check('link sa section ng ibang paaralan: tinanggihan', $t->status === 200 && strpos($body, 'Hindi makita ang section') !== false);
$t->post('class.php', ['id' => $newClass, 'action' => 'save_link', 'section_id' => $g7, 'learning_area' => 'TLE']);
// TLE ay may klase na rin; gamitin ang bagong grade 11 subject para sa matagumpay na link
$t->post('classes.php', ['subject' => 'Kasaysayan 11', 'school_year' => '2026-2027', 'grade_level' => '11', 'section_label' => '', 'semester' => '2']);
$c11 = (int)$pdo->query("SELECT id FROM classes WHERE subject = 'Kasaysayan 11'")->fetchColumn();
$t->post('class.php', ['id' => $c11, 'action' => 'save_link', 'section_id' => $g11, 'learning_area' => 'Pag-aaral ng Kasaysayan at Lipunang Pilipino']);
check('I-link sa section: nahila ang 18 learner', $t->status === 302 && (int)$pdo->query("SELECT COUNT(*) FROM learners WHERE class_id = $c11 AND student_id IS NOT NULL")->fetchColumn() === 18, 'status ' . $t->status);
$item = (int)$pdo->query("SELECT id FROM items WHERE class_id = {$ids['old']} AND term = 1 LIMIT 1")->fetchColumn();
$lrn = (int)$pdo->query("SELECT id FROM learners WHERE class_id = {$ids['old']} LIMIT 1")->fetchColumn();
$t->post('class.php', ['id' => $ids['old'], 'action' => 'save_scores', 'term' => 1, 'payload' => json_encode(["$item:$lrn" => '95', "$item:999999" => '50'])]);
check('lumang learner na walang student_id: gumagana pa rin ang iskor', (float)$pdo->query("SELECT score FROM scores WHERE item_id = $item AND learner_id = $lrn")->fetchColumn() === 95.0);
$t->post('class.php', ['id' => $ids['old'], 'action' => 'save_scores', 'term' => 1, 'payload' => json_encode(["$item:$lrn" => '150'])]);
check('iskor na lampas sa pinakamataas: hindi na-save', (float)$pdo->query("SELECT score FROM scores WHERE item_id = $item AND learner_id = $lrn")->fetchColumn() === 95.0);
$old = text_of($t->get("class.php?id={$ids['old']}&view=grades"));
$has('lumang klase: marka pa rin (transmutation 70% = 81)', $old, 'Bello, Nena 81 81 81 81');
$col = text_of($c['college1']->get("class.php?id={$ids['col']}&view=grades"));
$has('College: 88% = 88 (walang transmutation)', $col, 'Castro, Omar 88 88 88 88 1 Passed');
check('College: walang School Forms sa menu', strpos($c['college1']->get('index.php'), 'school_forms.php') === false);
// SuperAdmin: gumawa ng school head at section
$ad = $c['admin'];
$ad->post('users.php', ['username' => 'head_new', 'full_name' => 'Bagong Head', 'role' => 'school_head', 'school_id' => $C, 'password' => 'Sample-Pass-2026', 'active' => 1]);
check('SuperAdmin gumawa ng school head', $ad->status === 302 && $pdo->query("SELECT role FROM users WHERE username = 'head_new'")->fetchColumn() === 'school_head');
$body = $ad->post('users.php', ['username' => 'head_col', 'full_name' => 'X', 'role' => 'school_head', 'school_id' => $ids['B'], 'password' => 'Sample-Pass-2026', 'active' => 1]);
check('school head sa College: tinanggihan', $ad->status === 200 && strpos($body, 'Para lang sa K-12') !== false);
$ad->post('sections.php', ['school_id' => $A, 'school_year' => '2026-2027', 'grade_level' => '8', 'name' => 'Mabini', 'adviser_id' => 4]);
check('SuperAdmin gumawa ng section na may adviser', $ad->status === 302 && (int)$pdo->query("SELECT adviser_id FROM sections WHERE name = 'Mabini'")->fetchColumn() === 4);
$body = $ad->post('sections.php', ['school_id' => $A, 'school_year' => '2026-2027', 'grade_level' => '8', 'name' => 'Luna', 'adviser_id' => 6]);
check('adviser mula sa ibang paaralan: tinanggihan', $ad->status === 200 && strpos($body, 'Dapat aktibong teacher ng paaralang ito') !== false);
$body = $ad->post('migrate.php', []);
check('migrate.php: wala nang kailangang i-upgrade', strpos($body, 'Wala nang kailangang i-upgrade') !== false);

/* ---------- 5. Bilis: 2,000 learner sa isang paaralan (opsyonal: php tests/e2e.php --big) ---------- */
if (in_array('--big', $argv, true)) {
    echo "5. Bilis (paaralang may 2,000 learner)\n";
    $big = json_decode((string)file_get_contents(__DIR__ . '/out/big.json'), true);
    foreach (["sf4.php?school={$big['school']}&sy=2026-2027&month=2026-06", "sf6.php?school={$big['school']}&sy=2026-2027", "sf5.php?section={$big['section']}", "sf2.php?section={$big['section']}&month=2026-06", "sf9.php?section={$big['section']}&all=1", "sf1.php?section={$big['section']}"] as $path) {
        $who = strpos($path, 'sf5') === 0 || strpos($path, 'sf2') === 0 || strpos($path, 'sf9') === 0 ? 'head_big' : 'admin';
        if (!isset($c[$who])) { $c[$who] = new Client($base); $c[$who]->login($who, $ids['password']); }
        $t0 = microtime(true);
        $body = $c[$who]->get($path);
        $sec = microtime(true) - $t0;
        printf("   %-55s %.2fs %dKB\n", $path, $sec, strlen($body) / 1024);
        check("bilis $path", $c[$who]->status === 200 && has_php_error($body) === null && $sec < 5.0, sprintf('%.2fs status %d %s', $sec, $c[$who]->status, (string)has_php_error($body)));
    }
}

/* ---- Class record: bigat kada subject, manual na marka, lock, upload, mga ulat ---- */
echo "Class record (bigat, manual, lock, upload, ulat)\n";
$cr = (int)$pdo->query("SELECT c.id FROM classes c JOIN users u ON u.id = c.teacher_id WHERE u.username = 'adviser1' AND c.section_id = {$ids['g7']} ORDER BY c.id LIMIT 1")->fetchColumn();
$crL = (int)$pdo->query("SELECT id FROM learners WHERE class_id = $cr ORDER BY id LIMIT 1")->fetchColumn();
$crI = $pdo->query("SELECT id, max_score FROM items WHERE class_id = $cr AND term = 1 ORDER BY id LIMIT 2")->fetchAll(PDO::FETCH_ASSOC);
$A1 = $c['adviser1'];
$body = $A1->get("class.php?id=$cr&view=settings");
check('class record: tab na Ayos at Ulat', $A1->status === 200 && has_php_error($body) === null && strpos($body, 'I-lock ang Editing') !== false);
$A1->post('class.php', ['id' => $cr, 'action' => 'save_settings', 'weights_mode' => 'custom', 'w_ww' => '30', 'w_pt' => '50', 'w_ex' => '30', 'subject_teacher' => '']);
check('bigat na hindi 100% ang kabuuan: hindi na-save', $pdo->query("SELECT weights FROM classes WHERE id = $cr")->fetchColumn() === null);
$A1->post('class.php', ['id' => $cr, 'action' => 'save_settings', 'weights_mode' => 'custom', 'w_ww' => '30', 'w_pt' => '50', 'w_ex' => '20', 'subject_teacher' => 'G. Sample Guro',
    'sig_role' => ['Prepared by', 'Checked by', 'Approved by'], 'sig_name' => ['G. Sample Guro', 'Gng. Sample Checker', '']]);
$w = json_decode((string)$pdo->query("SELECT weights FROM classes WHERE id = $cr")->fetchColumn(), true);
check('bigat 30/50/20 na-save sa subject', $w == ['ww' => 30, 'pt' => 50, 'ex' => 20]);
$body = text_of($A1->get("class.php?id=$cr&view=grades"));
check('nakikita ang bigat sa header ng record', strpos($body, 'WW 30% · PT 50% · QA 20%') !== false, substr($body, 0, 300));
$A1->post('class.php', ['id' => $cr, 'action' => 'save_override', 'learner_id' => $crL, 'term' => 1, 'grade' => '101']);
check('manual na marka na 101: tinanggihan', (int)$pdo->query("SELECT COUNT(*) FROM grade_overrides WHERE class_id = $cr")->fetchColumn() === 0);
$A1->post('class.php', ['id' => $cr, 'action' => 'save_override', 'learner_id' => 999999, 'term' => 1, 'grade' => '90']);
check('manual na marka sa hindi kasaling learner: tinanggihan', (int)$pdo->query("SELECT COUNT(*) FROM grade_overrides WHERE class_id = $cr")->fetchColumn() === 0);
$A1->post('class.php', ['id' => $cr, 'action' => 'save_override', 'learner_id' => $crL, 'term' => 1, 'grade' => '97']);
check('manual na marka 97: na-save', (int)$pdo->query("SELECT grade FROM grade_overrides WHERE class_id = $cr AND learner_id = $crL AND term = 1")->fetchColumn() === 97);
$html = $A1->get("class.php?id=$cr&view=grades");
check('may markang "manual" ang pinalitang marka', strpos($html, 'tag tag-warn') !== false && strpos($html, 'data-man="97"') !== false);
$rep = text_of($A1->get("class_report.php?id=$cr&type=summary"));
check('Summary of Grades: may Rank, pangkat ng lalaki/babae, pirma, at 97*', $A1->status === 200 && strpos($rep, 'SUMMARY OF GRADES PER TERM WITH RANKING') !== false && strpos($rep, 'Rank') !== false
    && strpos($rep, 'MALE') !== false && strpos($rep, 'FEMALE') !== false && strpos($rep, '97*') !== false && strpos($rep, 'Checked by') !== false, substr($rep, 0, 400));
$rep = text_of($A1->get("class_report.php?id=$cr&type=summary&letters=1"));
check('Summary of Grades: letra', strpos($rep, 'O = Outstanding') !== false);
$rep = $A1->get("class_report.php?id=$cr&type=sheet&term=1");
check('Grading Sheet: HPS, PS, WS, Initial Grade', $A1->status === 200 && has_php_error($rep) === null && strpos($rep, 'HIGHEST POSSIBLE SCORE') !== false && strpos($rep, 'Initial Grade') !== false && strpos($rep, 'WRITTEN WORK (30%)') !== false);
$A1->post('class.php', ['id' => $cr, 'action' => 'clear_override', 'learner_id' => $crL, 'term' => 1]);
check('Relink: balik sa auto-calculation', (int)$pdo->query("SELECT COUNT(*) FROM grade_overrides WHERE class_id = $cr")->fetchColumn() === 0);
// Template at upload
$tpl = $A1->get("class.php?id=$cr&view=scores&term=1&template=1");
check('template ng iskor: xlsx na may [#id] ng gawain', strpos((string)xlsx_text($tpl), '[#' . $crI[0]['id'] . ']') !== false);
$before = $pdo->query("SELECT score FROM scores WHERE item_id = {$crI[1]['id']} AND learner_id = $crL")->fetchColumn();
$csv = tempnam(sys_get_temp_dir(), 'csv');
file_put_contents($csv, "ID,Mag-aaral,[#{$crI[0]['id']}] WW a,[#{$crI[1]['id']}] WW b\n$crL,Sample,1,\n999999,Wala,1,1\n");
$A1->upload('class.php', ['id' => $cr, 'action' => 'import_scores', 'term' => 1], 'file', $csv, 'iskor.csv');
check('upload: na-save ang iskor', (float)$pdo->query("SELECT score FROM scores WHERE item_id = {$crI[0]['id']} AND learner_id = $crL")->fetchColumn() === 1.0);
check('upload: hindi binura ang dating iskor sa blangkong cell', $pdo->query("SELECT score FROM scores WHERE item_id = {$crI[1]['id']} AND learner_id = $crL")->fetchColumn() === $before && $before !== false);
// Lock
$A1->post('class.php', ['id' => $cr, 'action' => 'toggle_lock']);
check('na-lock ang class record', (int)$pdo->query("SELECT locked FROM classes WHERE id = $cr")->fetchColumn() === 1);
$A1->post('class.php', ['id' => $cr, 'action' => 'save_scores', 'term' => 1, 'payload' => json_encode([$crI[0]['id'] . ':' . $crL => '2'])]);
check('naka-lock: hindi nabago ang iskor', (float)$pdo->query("SELECT score FROM scores WHERE item_id = {$crI[0]['id']} AND learner_id = $crL")->fetchColumn() === 1.0);
$nItems = (int)$pdo->query("SELECT COUNT(*) FROM items WHERE class_id = $cr")->fetchColumn();
$A1->post('class.php', ['id' => $cr, 'action' => 'add_item', 'term' => 1, 'component' => 'ww', 'title' => 'Bawal', 'max_score' => '10', 'item_date' => '']);
$A1->post('class.php', ['id' => $cr, 'action' => 'save_override', 'learner_id' => $crL, 'term' => 1, 'grade' => '90']);
$A1->post('class.php', ['id' => $cr, 'action' => 'delete_class']);
check('naka-lock: walang nadagdag na gawain, manual na marka, o nabura', (int)$pdo->query("SELECT COUNT(*) FROM items WHERE class_id = $cr")->fetchColumn() === $nItems
    && (int)$pdo->query("SELECT COUNT(*) FROM grade_overrides WHERE class_id = $cr")->fetchColumn() === 0 && (int)$pdo->query("SELECT COUNT(*) FROM classes WHERE id = $cr")->fetchColumn() === 1);
check('naka-lock: naka-disable ang grid', strpos($A1->get("class.php?id=$cr&view=scores&term=1"), 'Naka-lock ang class record') !== false);
// Ibang teacher: bawal
$c['teacher3']->get("class_report.php?id=$cr&type=summary");
check('ibang teacher: bawal sa ulat ng klaseng hindi kanya', $c['teacher3']->status === 403);
$c['teacher3']->post('class.php', ['id' => $cr, 'action' => 'toggle_lock']);
check('ibang teacher: hindi ma-unlock ang klaseng hindi kanya', (int)$pdo->query("SELECT locked FROM classes WHERE id = $cr")->fetchColumn() === 1);
$A1->post('class.php', ['id' => $cr, 'action' => 'toggle_lock']);
check('na-unlock', (int)$pdo->query("SELECT locked FROM classes WHERE id = $cr")->fetchColumn() === 0);
// Ibalik ang default para hindi maapektuhan ang ibang pagsusuri
$A1->post('class.php', ['id' => $cr, 'action' => 'save_settings', 'weights_mode' => 'default', 'subject_teacher' => '']);
check('balik sa default na bigat ng paaralan', $pdo->query("SELECT weights FROM classes WHERE id = $cr")->fetchColumn() === null);

/* ---- Section: modal, tab na Subjects, import mula sa SF1 Excel ---- */
echo "Section workflow (modal, Subjects, SF1 Excel)\n";
$T3 = $c['teacher3'];
$T3->post('advisory.php?list=1', ['action' => 'save_section', 'id' => 0, 'school_id' => $ids['C'], 'name' => 'Del Pilar', 'grade_level' => '8', 'school_year' => '2026-2027', 'role' => 'subject']);
$t3 = $pdo->query("SELECT id, school_id FROM users WHERE username = 'teacher3'")->fetch(PDO::FETCH_ASSOC);
$sec = $pdo->query("SELECT * FROM sections WHERE name = 'Del Pilar'")->fetch(PDO::FETCH_ASSOC);
check('teacher: nakagawa ng section sa SARILING paaralan (hindi sa ipinasang school_id)', $sec && (int)$sec['school_id'] === (int)$t3['school_id'] && $sec['adviser_id'] === null && (int)$sec['created_by'] === (int)$t3['id'], json_encode($sec));
$ns = (int)($sec['id'] ?? 0);
$body = $T3->get("advisory_subjects.php?section=$ns");
check('gumawa ng section: may access sa tab na Subjects; may babala na walang learner', $T3->status === 200 && has_php_error($body) === null && strpos($body, 'Wala pang learner sa section na ito') !== false);
$A1->get("advisory_subjects.php?section=$ns");
check('ibang teacher: bawal sa section na hindi kanya', $A1->status === 403);
$A1->post('advisory.php?list=1', ['action' => 'save_section', 'id' => $ns, 'school_id' => $ids['A'], 'name' => 'Nakaw', 'grade_level' => '8', 'school_year' => '2026-2027']);
check('ibang teacher: hindi ma-edit ang section na hindi kanya', $A1->status === 403 && $pdo->query("SELECT name FROM sections WHERE id = $ns")->fetchColumn() === 'Del Pilar');
// SF1 Excel: header sa hanay 6, pinagsamang pangalan, sub-header sa susunod na hanay, petsa bilang serial number
require_once $root . '/inc/vendor/SimpleXLSXGen.php';
$xl = [['School Form 1 (SF 1) School Register'], [], ['School ID', '000000', '', 'School Name', 'Sample'], [], [],
    ['LRN', 'NAME (Last Name, First Name, Middle Name)', 'Sex (M/F)', 'BIRTH DATE (mm/dd/yyyy)', 'AGE', 'MOTHER TONGUE', 'ADDRESS', '', 'PARENTS', '', 'REMARKS'],
    ['', '', '', '', '', '', 'Barangay', 'Municipality/ City', "Father's Name (Last Name, First Name, Middle Name)", "Mother's Maiden Name", ''],
    ['900000000001', 'SAMPLEONE, ALPHA, BETA', 'M', '01/15/2013', 13, 'Pangasinan', 'Poblacion', 'Anda', 'SAMPLEONE, PEDRO', 'GAMMA, MARIA', ''],
    ['900000000002', 'SAMPLETWO, DELTA, -', 'F', 41300, 12, 'Ilocano', 'Awag', 'Anda', '', '', ''],
    ['12345', 'KULANG, LRN, X', 'M', '', '', '', '', '', '', '', ''],
    ['', '<=== TOTAL MALE', '', '', '', '', '', '', '', '', '']];
$xf = sys_get_temp_dir() . '/sf1_test.xlsx';
Shuchkin\SimpleXLSXGen::fromArray($xl)->saveAs($xf);
$body = text_of($T3->upload('advisory_sf1.php', ['section' => $ns, 'action' => 'upload'], 'file', $xf, 'SF1 Grade 8.xlsx'));
check('SF1 Excel: nakita ang header sa hanay 6-7 at may preview', strpos($body, 'Nakita ang header sa hanay 7') !== false && strpos($body, '2 ang ilalagay') !== false && strpos($body, '1 ang lalaktawan') !== false, substr($body, 200, 700));
check('SF1 Excel: preview muna, wala pang nailalagay', (int)$pdo->query("SELECT COUNT(*) FROM enrolments WHERE section_id = $ns")->fetchColumn() === 0);
$T3->post('advisory_sf1.php', ['section' => $ns, 'action' => 'confirm']);
$imp = $pdo->query("SELECT st.lrn, st.last_name, st.first_name, st.middle_name, st.sex, st.birthdate, st.addr_barangay, st.father_name FROM enrolments e JOIN students st ON st.id = e.student_id WHERE e.section_id = $ns ORDER BY st.lrn")->fetchAll(PDO::FETCH_ASSOC);
check('SF1 Excel: 2 learner ang nailagay na may tamang pangalan, kasarian, petsa at magulang', count($imp) === 2 && $imp[0]['last_name'] === 'SAMPLEONE' && $imp[0]['first_name'] === 'ALPHA' && $imp[0]['middle_name'] === 'BETA'
    && $imp[0]['birthdate'] === '2013-01-15' && $imp[0]['addr_barangay'] === 'Poblacion' && $imp[0]['father_name'] === 'SAMPLEONE, PEDRO' && $imp[1]['sex'] === 'F' && $imp[1]['middle_name'] === '' && $imp[1]['birthdate'] === '2013-01-26', json_encode($imp));
// Subjects
$T3->post('advisory_subjects.php', ['section' => $ns, 'action' => 'add_subject', 'learning_area' => 'Mathematics', 'subject_teacher' => 'G. Sample Math']);
$T3->post('advisory_subjects.php', ['section' => $ns, 'action' => 'add_subject', 'learning_area' => 'Filipino', 'use_adviser' => '1']);
$T3->post('advisory_subjects.php', ['section' => $ns, 'action' => 'add_subject', 'learning_area' => 'Mathematics']);
$T3->post('advisory_subjects.php', ['section' => $ns, 'action' => 'add_subject', 'learning_area' => 'Hindi Totoong Subject']);
$subs = $pdo->query("SELECT id, learning_area, weights, subject_teacher, teacher_id, (SELECT COUNT(*) FROM learners l WHERE l.class_id = c.id) n FROM classes c WHERE section_id = $ns ORDER BY learning_area")->fetchAll(PDO::FETCH_ASSOC);
check('Subjects: 2 lang (walang doble, walang wala sa listahan), may learners at preset na bigat', count($subs) === 2 && $subs[0]['learning_area'] === 'Filipino' && json_decode($subs[0]['weights'], true) == ['ww' => 30, 'pt' => 50, 'ex' => 20]
    && json_decode($subs[1]['weights'], true) == ['ww' => 40, 'pt' => 40, 'ex' => 20] && $subs[1]['subject_teacher'] === 'G. Sample Math' && (int)$subs[1]['n'] === 2 && (int)$subs[1]['teacher_id'] === (int)$t3['id'], json_encode($subs));
$body = $T3->get("advisory_subjects.php?section=$ns");
check('Subjects: may link sa Class Record', has_php_error($body) === null && strpos($body, 'class.php?id=' . $subs[1]['id']) !== false && strpos($body, 'WW 30% · PT 50% · QA 20%') !== false);
$body = $T3->get('class.php?id=' . $subs[1]['id'] . '&view=settings');
check('class record ng bagong subject: bukas sa gumawa', $T3->status === 200 && has_php_error($body) === null);
$A1->post('advisory_subjects.php', ['section' => $ns, 'action' => 'add_subject', 'learning_area' => 'Science']);
check('ibang teacher: hindi makapagdagdag ng subject', $A1->status === 403 && (int)$pdo->query("SELECT COUNT(*) FROM classes WHERE section_id = $ns")->fetchColumn() === 2);
$c['admin']->post('schools.php', []);   // walang epekto; tinitiyak lang na buhay ang page
$body = $c['admin']->get('schools.php?edit=' . $ids['A']);
check('profile ng paaralan: may Contact at Motto', strpos($body, 'name="contact"') !== false && strpos($body, 'name="motto"') !== false && has_php_error($body) === null);
$body = $c['head_a']->get('advisory.php');
check('listahan ng section: may modal na Bagong Section', strpos($body, 'id="secmodal"') !== false && has_php_error($body) === null);

/* ---- Consolidator ---- */
echo "Consolidator\n";
$body = $c['head_a']->get('consolidator.php');
$tx = text_of($body);
check('Consolidator: bukas sa School Head, may MPS/Mean/Median/SD at antas', $c['head_a']->status === 200 && has_php_error($body) === null && strpos($tx, 'CONSOLIDATED REPORT ON LEARNING OUTCOMES') !== false
    && strpos($tx, 'Median') !== false && strpos($tx, 'Level of Proficiency') !== false && strpos($tx, 'GENERAL AVERAGE AND STATUS PER SECTION') !== false);
$body = $c['head_a']->get('consolidator.php?term=1');
check('Consolidator: kada term', $c['head_a']->status === 200 && has_php_error($body) === null && strpos(text_of($body), 'Term 1 · per learning area') !== false);
$body = $c['head_a']->get("consolidator.php?school={$ids['A']}&section={$ids['g7']}");
check('Consolidator: General Average at status ng bawat learner', $c['head_a']->status === 200 && has_php_error($body) === null && strpos($body, 'PROMOTED') !== false && strpos($body, 'TRANSFERRED OUT') !== false);
$A1->get('consolidator.php');
check('Consolidator: bawal sa teacher', $A1->status === 403);
$c['head_c']->get("consolidator.php?school={$ids['A']}");
check('Consolidator: bawal sa School Head ng ibang paaralan', $c['head_c']->status === 403);
$c['head_c']->get("consolidator.php?section={$ids['g7']}");
check('Consolidator: hindi makita ang section ng ibang paaralan', $c['head_c']->status === 404 || $c['head_c']->status === 403);
$body = $c['admin']->get("consolidator.php?school={$ids['A']}");
check('Consolidator: bukas sa SuperAdmin', $c['admin']->status === 200 && has_php_error($body) === null);

/* ---- Kaligtasan ng datos: Recycle Bin, export/import ng section, backup ---- */
echo "Kaligtasan ng datos (Recycle Bin, JSON, backup)\n";
$cnt = fn(string $sql) => (int)$pdo->query($sql)->fetchColumn();
$nSc = $cnt("SELECT COUNT(*) FROM scores WHERE learner_id = $crL");
$A1->post('class.php', ['id' => $cr, 'action' => 'delete_learner', 'learner_id' => $crL]);
check('binurang learner: wala na sa klase pero nasa Recycle Bin', $cnt("SELECT COUNT(*) FROM learners WHERE id = $crL") === 0 && $cnt("SELECT COUNT(*) FROM recycle_bin WHERE kind = 'learner'") === 1 && $nSc > 0);
$binL = $cnt("SELECT id FROM recycle_bin WHERE kind = 'learner'");
$c['teacher3']->post('recycle.php', ['bin_id' => $binL, 'action' => 'restore']);
check('Recycle Bin: hindi maibalik ng ibang teacher', $c['teacher3']->status === 403 && $cnt("SELECT COUNT(*) FROM learners WHERE id = $crL") === 0);
$c['head_c']->post('recycle.php', ['bin_id' => $binL, 'action' => 'restore']);
check('Recycle Bin: hindi maibalik ng School Head ng ibang paaralan', $c['head_c']->status === 403);
$A1->post('recycle.php', ['bin_id' => $binL, 'action' => 'purge']);
check('Recycle Bin: hindi mabura nang tuluyan ng teacher', $A1->status === 403 && $cnt("SELECT COUNT(*) FROM recycle_bin WHERE id = $binL") === 1);
$body = $A1->get('recycle.php');
check('Recycle Bin: nakikita ng nagbura', $A1->status === 200 && has_php_error($body) === null && strpos($body, 'Ibalik') !== false);
$A1->post('recycle.php', ['bin_id' => $binL, 'action' => 'restore']);
check('naibalik ang learner at lahat ng iskor niya', $cnt("SELECT COUNT(*) FROM learners WHERE id = $crL AND class_id = $cr") === 1 && $cnt("SELECT COUNT(*) FROM scores WHERE learner_id = $crL") === $nSc && $cnt("SELECT COUNT(*) FROM recycle_bin WHERE id = $binL") === 0);
// Buong class record
$nIt = $cnt("SELECT COUNT(*) FROM items WHERE class_id = $cr");
$nAll = $cnt("SELECT COUNT(*) FROM scores s JOIN items i ON i.id = s.item_id WHERE i.class_id = $cr");
$A1->post('class.php', ['id' => $cr, 'action' => 'delete_class']);
check('binurang class record: nasa Recycle Bin', $cnt("SELECT COUNT(*) FROM classes WHERE id = $cr") === 0 && $cnt("SELECT COUNT(*) FROM recycle_bin WHERE kind = 'class'") === 1);
$c['head_a']->post('recycle.php', ['bin_id' => $cnt("SELECT id FROM recycle_bin WHERE kind = 'class'"), 'action' => 'restore']);
check('naibalik ng School Head ang class record, mga gawain at iskor', $cnt("SELECT COUNT(*) FROM classes WHERE id = $cr AND section_id = {$ids['g7']}") === 1 && $cnt("SELECT COUNT(*) FROM items WHERE class_id = $cr") === $nIt
    && $cnt("SELECT COUNT(*) FROM scores s JOIN items i ON i.id = s.item_id WHERE i.class_id = $cr") === $nAll && $nAll > 0);
// Section
$c['head_a']->post('sections.php', ['id' => $ns, 'action' => 'delete']);
check('binurang section: nasa Recycle Bin; nananatili ang mga class record', $cnt("SELECT COUNT(*) FROM sections WHERE id = $ns") === 0 && $cnt("SELECT COUNT(*) FROM enrolments WHERE section_id = $ns") === 0
    && $cnt("SELECT COUNT(*) FROM classes WHERE id = {$subs[1]['id']} AND section_id IS NULL") === 1);
$c['head_a']->post('recycle.php', ['bin_id' => $cnt("SELECT id FROM recycle_bin WHERE kind = 'section'"), 'action' => 'restore']);
check('naibalik ang section, mga learner nito, at ang kabit ng mga subject', $cnt("SELECT COUNT(*) FROM sections WHERE id = $ns") === 1 && $cnt("SELECT COUNT(*) FROM enrolments WHERE section_id = $ns") === 2 && $cnt("SELECT COUNT(*) FROM classes WHERE section_id = $ns") === 2);
// Learner na inalis sa section
$en = $pdo->query("SELECT id, student_id FROM enrolments WHERE section_id = $ns LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$T3->post('advisory_students.php', ['section' => $ns, 'enrol_id' => $en['id'], 'action' => 'remove']);
check('inalis sa section: nasa Recycle Bin', $cnt("SELECT COUNT(*) FROM enrolments WHERE id = {$en['id']}") === 0 && $cnt("SELECT COUNT(*) FROM recycle_bin WHERE kind = 'enrolment'") === 1);
$T3->post('recycle.php', ['bin_id' => $cnt("SELECT id FROM recycle_bin WHERE kind = 'enrolment'"), 'action' => 'restore']);
check('naibalik ang learner sa section', $cnt("SELECT COUNT(*) FROM enrolments WHERE id = {$en['id']}") === 1);
// Export at import (pagsasanib na hindi nakakasira)
$json = $c['head_a']->get("section_data.php?section={$ids['g7']}&export=1");
$ex = json_decode($json, true);
check('export ng section: wastong JSON na may learners, subjects at iskor', is_array($ex) && $ex['app'] === 'egrade-section' && count($ex['students']) > 20 && count($ex['classes']) >= 9 && !empty($ex['classes'][0]['items']));
$A1->get("section_data.php?section=$ns&export=1");
check('export: bawal sa hindi sakop na section', $A1->status === 403);
$before = $cnt("SELECT COUNT(*) FROM scores s JOIN items i ON i.id = s.item_id JOIN classes c ON c.id = i.class_id WHERE c.section_id = {$ids['g7']}");
$pick = $pdo->query("SELECT s.item_id, s.learner_id, s.score FROM scores s JOIN items i ON i.id = s.item_id WHERE i.class_id = $cr ORDER BY s.item_id, s.learner_id LIMIT 2")->fetchAll(PDO::FETCH_ASSOC);
$pdo->exec("DELETE FROM scores WHERE item_id = {$pick[0]['item_id']} AND learner_id = {$pick[0]['learner_id']}");
$pdo->exec("UPDATE scores SET score = 3 WHERE item_id = {$pick[1]['item_id']} AND learner_id = {$pick[1]['learner_id']}");
$jf = sys_get_temp_dir() . '/section_test.json';
file_put_contents($jf, $json);
$body = text_of($c['head_a']->upload('section_data.php', ['section' => $ids['g7']], 'file', $jf, 'section.json'));
check('import: naibalik ang nawawalang iskor lang', strpos($body, 'Tapos ang pagsasanib') !== false && $cnt("SELECT COUNT(*) FROM scores s JOIN items i ON i.id = s.item_id JOIN classes c ON c.id = i.class_id WHERE c.section_id = {$ids['g7']}") === $before
    && (float)$pdo->query("SELECT score FROM scores WHERE item_id = {$pick[0]['item_id']} AND learner_id = {$pick[0]['learner_id']}")->fetchColumn() === (float)$pick[0]['score'], substr($body, 0, 500));
check('import: hindi pinalitan ang iskor na nasa system na', (float)$pdo->query("SELECT score FROM scores WHERE item_id = {$pick[1]['item_id']} AND learner_id = {$pick[1]['learner_id']}")->fetchColumn() === 3.0);
check('import: walang nadobleng learner, gawain o subject', $cnt("SELECT COUNT(*) FROM items WHERE class_id = $cr") === $nIt && $cnt("SELECT COUNT(*) FROM classes WHERE section_id = {$ids['g7']}") === count($ex['classes']) && strpos($body, '0 bagong learner ng paaralan · 0 na in-enrol sa section · 0 subject · 0 gawain · 0 learner sa class record · 1 iskor') !== false, substr($body, 0, 600));
$pdo->exec("UPDATE scores SET score = {$pick[1]['score']} WHERE item_id = {$pick[1]['item_id']} AND learner_id = {$pick[1]['learner_id']}");
file_put_contents($jf, '{"app":"iba"}');
$body = text_of($c['head_a']->upload('section_data.php', ['section' => $ids['g7']], 'file', $jf, 'x.json'));
check('import: tinatanggihan ang hindi wastong file', strpos($body, 'Hindi ito wastong export') !== false);
// Backup
$A1->get('backup.php');
check('Backup: bawal sa teacher', $A1->status === 403);
$c['head_a']->get('index.php');
check('kusang backup kada araw sa pagbukas ng Dashboard', $cnt("SELECT COUNT(*) FROM backups WHERE kind = 'daily'") === 1);
$c['head_a']->get('index.php');
check('isang beses lang kada araw', $cnt("SELECT COUNT(*) FROM backups WHERE kind = 'daily'") === 1);
$c['admin']->post('backup.php', ['action' => 'backup_now']);
$bk = $cnt("SELECT id FROM backups WHERE kind = 'manual'");
check('Backup ngayon: naimbak', $bk > 0);
$gz = $c['admin']->post('backup.php', ['action' => 'download', 'backup_id' => $bk]);
$sqlText = (string)@gzdecode($gz);
check('backup: SQL na may datos ng mga table, walang sarili nitong table', strpos($sqlText, 'INSERT INTO `schools`') !== false && strpos($sqlText, 'INSERT INTO `scores`') !== false && strpos($sqlText, '`backups`') === false);
$body = $c['admin']->get('backup.php');
check('page ng Backup', $c['admin']->status === 200 && has_php_error($body) === null && strpos($body, 'Backup ngayon') !== false);

/* ---- Mga tala ng learner: pagbasa, pag-uugali, buod ---- */
echo "Mga tala ng learner (Reading, Behavior, Record)\n";
$g7 = $ids['g7']; $st1 = $ids['M']['1']; $st2 = $ids['F']['1']; $other = $ids['M11']['1'];
$body = $A1->get("advisory_reading.php?section=$g7");
check('Reading: bukas sa adviser', $A1->status === 200 && has_php_error($body) === null && strpos($body, 'READING PROFILE (Phil-IRI)') !== false);
$A1->post('advisory_reading.php', ['section' => $g7, 'lang' => 'english', 'level' => ['pre' => [$st1 => 'Frustration', $other => 'Independent'], 'post' => [$st1 => 'Independent']],
    'word' => ['pre' => [$st1 => '82.5'], 'post' => [$st1 => '98']], 'comp' => ['pre' => [$st1 => '60'], 'post' => [$st1 => '90']]]);
$rr = $pdo->query("SELECT period, level, word_pct FROM reading_records WHERE section_id = $g7 ORDER BY period")->fetchAll(PDO::FETCH_ASSOC);
check('Reading: na-save ang pre at post; hindi kasama ang learner ng ibang section', count($rr) === 2 && $rr[0]['level'] === 'Independent' && $rr[1]['level'] === 'Frustration' && (float)$rr[1]['word_pct'] === 82.5, json_encode($rr));
$A1->post('advisory_reading.php', ['section' => $g7, 'lang' => 'english', 'level' => ['pre' => [$st2 => 'Independent']], 'word' => ['pre' => [$st2 => '150']], 'comp' => ['pre' => [$st2 => '']]]);
check('Reading: tinatanggihan ang lampas 100%', $cnt("SELECT COUNT(*) FROM reading_records WHERE student_id = $st2") === 0);
$A1->post('advisory_behavior.php', ['section' => $g7, 'student_id' => $st1, 'log_date' => date('Y-m-d'), 'category' => 'positive', 'note' => 'Tumulong sa kaklase (sample).', 'action_taken' => 'Pinuri sa klase']);
$A1->post('advisory_behavior.php', ['section' => $g7, 'student_id' => $other, 'log_date' => date('Y-m-d'), 'category' => 'note', 'note' => 'Hindi dapat ma-save']);
$A1->post('advisory_behavior.php', ['section' => $g7, 'student_id' => $st1, 'log_date' => '2099-01-01', 'category' => 'note', 'note' => 'Petsa sa hinaharap']);
check('Behavior: isang tala lang ang na-save (tama ang learner at petsa)', $cnt("SELECT COUNT(*) FROM behavior_logs WHERE section_id = $g7") === 1);
$logId = $cnt("SELECT id FROM behavior_logs WHERE section_id = $g7");
$body = $A1->get("advisory_behavior.php?section=$g7");
check('Behavior: nakalista ang tala', has_php_error($body) === null && strpos($body, 'Tumulong sa kaklase (sample).') !== false);
$c['teacher3']->post('advisory_behavior.php', ['section' => $g7, 'action' => 'delete', 'log_id' => $logId]);
check('Behavior: bawal sa ibang teacher', $c['teacher3']->status === 403 && $cnt("SELECT COUNT(*) FROM behavior_logs WHERE id = $logId") === 1);
$body = $A1->get("learner_record.php?section=$g7&student=$st1");
$tx = text_of($body);
check('Buod ng learner: marka, attendance, kalusugan, pagbasa, values at behavior', $A1->status === 200 && has_php_error($body) === null && strpos($tx, "LEARNER'S RECORD") !== false && strpos($tx, 'GENERAL AVERAGE') !== false
    && strpos($tx, 'ATTENDANCE') !== false && strpos($tx, 'HEALTH AND NUTRITION') !== false && strpos($tx, 'Frustration') !== false && strpos($tx, 'Tumulong sa kaklase (sample).') !== false && strpos($tx, 'OBSERVED VALUES') !== false, substr($tx, 0, 300));
$A1->get("learner_record.php?section=$g7&student=$other");
check('Buod ng learner: hindi makita ang learner ng ibang section', $A1->status === 404);
$c['teacher3']->get("learner_record.php?section=$g7&student=$st1");
check('Buod ng learner: bawal sa ibang teacher', $c['teacher3']->status === 403);
$A1->post('advisory_behavior.php', ['section' => $g7, 'action' => 'delete', 'log_id' => $logId]);
check('Behavior: nabura ng adviser', $cnt("SELECT COUNT(*) FROM behavior_logs WHERE id = $logId") === 0);

// Mga Patakaran sa Grading (rules.php): iisang settings table, SuperAdmin lang
$AD = $c['admin'];
$body = $AD->get('rules.php');
check('Rules: bukas sa SuperAdmin, default ay DO 8 s. 2015', $AD->status === 200 && has_php_error($body) === null && strpos($body, 'value="Outstanding"') !== false && strpos($body, 'value="CONDITIONAL"') !== false);
foreach (['adviser1', 'head_a', 'teacher3'] as $who) {
    $c[$who]->get('rules.php');
    $g = $c[$who]->status;
    $c[$who]->post('rules.php', ['action' => 'reset']);
    check("Rules: bawal sa $who (GET at POST)", $g === 403 && $c[$who]->status === 403);
}
$ruleForm = fn(array $over = []) => array_merge(['action' => 'save', 'policy' => 'Sample Policy 2030', 'passing' => '75',
    'd_lo' => ['90', '80', '75', '65', '0'], 'd_hi' => ['100', '89', '79', '74', '64'], 'd_label' => ['Advancing', 'Benchmarking', 'Connecting', 'Developing', 'Emerging'], 'd_abbr' => ['A', 'B', 'C', 'D', 'E'],
    'max_failed_for_remedial' => '2', 'action_promoted' => 'PROMOTED', 'action_remedial' => 'FOR REMEDIATION', 'action_retained' => 'RETAINED',
    'h_lo' => ['98', '95', '90'], 'h_hi' => ['100', '97', '94'], 'h_label' => ['With Highest Honors', 'With High Honors', 'With Honors'],
    'honors_min_subject' => '85', 'rank_tie' => 'dense', 'sf2_consecutive_absences' => '3', 'mps_pass' => '75',
    'p_word_independent' => '97', 'p_word_instructional' => '90', 'p_comp_independent' => '80', 'p_comp_instructional' => '59'], $over);
$AD->post('rules.php', $ruleForm(), false);
check('Rules: walang CSRF = hindi nase-save', $cnt('SELECT COUNT(*) FROM grading_rules') === 0);
$body = $AD->post('rules.php', $ruleForm(['d_lo' => ['90', '80', '75', '66', '0']]));
check('Rules: descriptor na may puwang ay tinanggihan', $cnt('SELECT COUNT(*) FROM grading_rules') === 0 && strpos($body, 'may puwang') !== false);
$body = $AD->post('rules.php', $ruleForm(['h_lo' => ['98', '94', '90']]));
check('Rules: honors na nagsasapawan ay tinanggihan', $cnt('SELECT COUNT(*) FROM grading_rules') === 0 && strpos($body, 'nagsasapawan') !== false);
$AD->post('rules.php', $ruleForm());
check('Rules: na-save sa iisang table', $cnt('SELECT COUNT(*) FROM grading_rules') === 11 && $pdo->query("SELECT value FROM grading_rules WHERE name = 'rank_tie'")->fetchColumn() === '"dense"');
$sf5r = text_of($A1->get("sf5.php?section=$g7"));
check('Rules: sinusunod agad ng SF5 (label, descriptor at pangalan ng patakaran)', strpos($sf5r, 'FOR REMEDIATION') !== false && strpos($sf5r, 'Advancing (90-100)') !== false
    && strpos($sf5r, 'Emerging (64 and below)') !== false && strpos($sf5r, 'Sample Policy 2030') !== false && strpos($sf5r, 'Outstanding') === false, substr($sf5r, 0, 300));
$AD->post('rules.php', $ruleForm(['passing' => '90']));
$sf5p = text_of($A1->get("sf5.php?section=$g7"));
$AD->post('rules.php', $ruleForm(['passing' => '60']));
$sf5q = text_of($A1->get("sf5.php?section=$g7"));
preg_match('/RETAINED (\d+) (\d+) (\d+)/', $sf5p, $m90); preg_match('/RETAINED (\d+) (\d+) (\d+)/', $sf5q, $m60);
check('Rules: nagbabago ang bilang ng retained kapag binago ang passing grade', $m90 && $m60 && (int)$m90[3] > (int)$m60[3], json_encode([$m90, $m60]));
$AD->post('rules.php', ['action' => 'reset']);
$sf5r = text_of($A1->get("sf5.php?section=$g7"));
check('Rules: naibalik sa default', $cnt('SELECT COUNT(*) FROM grading_rules') === 0 && strpos($sf5r, 'CONDITIONAL') !== false && strpos($sf5r, 'Outstanding (90-100)') !== false);

// Status na NLS (No Longer in School): tinatanggap, kailangan ng dahilan, at hindi na binibilang na naka-enrol
$nlsEnrol = (int)$pdo->query("SELECT id FROM enrolments WHERE section_id = $g7 AND student_id = $st2")->fetchColumn();
$body = $A1->post('advisory_students.php', ['section' => $g7, 'enrol_id' => $nlsEnrol, 'status' => 'nls', 'effective_date' => '2026-07-21', 'remarks' => '']);
check('NLS: kailangan ng dahilan', strpos($body, 'Ilagay ang dahilan.') !== false && $pdo->query("SELECT status FROM enrolments WHERE id = $nlsEnrol")->fetchColumn() !== 'nls');
$A1->post('advisory_students.php', ['section' => $g7, 'enrol_id' => $nlsEnrol, 'status' => 'nls', 'effective_date' => '2026-07-21', 'remarks' => 'Lumipat ng tirahan (sample)']);
check('NLS: na-save ang status', $pdo->query("SELECT status FROM enrolments WHERE id = $nlsEnrol")->fetchColumn() === 'nls');
$body = $A1->get("sf2.php?section=$g7&month=2026-07");
check('NLS: bukas pa rin ang SF2 at may tatak na NLS', $A1->status === 200 && has_php_error($body) === null && strpos(text_of($body), 'NLS') !== false);

// Nakabinbing upgrade: ang naka-login na hindi SuperAdmin ay hindi dapat makulong (may logout sa maintenance page at sa login.php)
$migRows = $pdo->query('SELECT * FROM migrations')->fetchAll(PDO::FETCH_ASSOC);
$lastMig = end($migRows);
$migKey = array_key_first($lastMig);
$T = new Client($base);
$T->login('teacher3', $ids['password']);
$pdo->prepare("DELETE FROM migrations WHERE `$migKey` = ?")->execute([$lastMig[$migKey]]);
try {
    $body = $T->get('index.php');
    check('Upgrade: maintenance page (503) na may logout form at CSRF', $T->status === 503 && strpos($body, 'Ina-update ang system') !== false
        && strpos($body, 'action="logout.php"') !== false && preg_match('/name="csrf" value="[a-f0-9]+"/', $body) === 1
        && strpos($body, 'Naka-login ka bilang') !== false && strpos($body, 'wala pang 5 minuto') !== false);
    $body = $T->get('login.php');
    check('Upgrade: login.php ay hindi na nagre-redirect sa naka-login na hindi admin', $T->status === 200
        && strpos(text_of($body), 'Naka-login ka bilang') !== false && strpos(text_of($body), 'Mag-logout para makapag-login ang SuperAdmin.') !== false && strpos($body, 'action="logout.php"') !== false);
    preg_match('/name="csrf" value="([a-f0-9]+)"/', $T->get('index.php'), $m);
    $T->request('logout.php', ['csrf' => $m[1] ?? '']);
    $body = $T->get('login.php');
    check('Upgrade: gumana ang logout mula sa maintenance page; lumabas ang login form', $T->status === 200 && strpos($body, 'name="password"') !== false);
    $T->login('admin', $ids['password']);
    $T->get('index.php');
    check('Upgrade: ang SuperAdmin ay dinadala sa migrate.php', $T->status === 302);
    $T->get('login.php');
    check('Upgrade: ang naka-login na SuperAdmin sa login.php ay nire-redirect pa rin', $T->status === 302);
} finally {
    $cols = array_keys($lastMig);
    $pdo->prepare('INSERT INTO migrations (`' . implode('`,`', $cols) . '`) VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')')->execute(array_values($lastMig));
}
$c['teacher3']->get('login.php');
check('Walang nakabinbing upgrade: dating asal ng login.php (redirect sa index)', $c['teacher3']->status === 302);

// UI refresh: paghahanap (parehong access sa server), card grid ng mga klase, breadcrumb at banner
$g11Lrn = $pdo->query("SELECT st.lrn FROM enrolments e JOIN students st ON st.id = e.student_id WHERE e.section_id = {$ids['g11']} ORDER BY st.id LIMIT 1")->fetchColumn();
$body = $c['adviser2']->get('search.php?q=' . $g11Lrn);
check('Search: nakikita ng adviser ang learner ng sarili niyang section', $c['adviser2']->status === 200 && has_php_error($body) === null && strpos($body, 'learner_record.php?section=' . $ids['g11']) !== false);
$body = $A1->get('search.php?q=' . $g11Lrn);
check('Search: hindi nakikita ng ibang adviser ang learner na iyon', $A1->status === 200 && strpos($body, 'learner_record.php') === false && strpos(text_of($body), 'Walang nakita') !== false);
$body = $A1->get('search.php?q=Bonifacio');
check('Search: walang link sa section na hindi hawak (sariling klase lang ang lumalabas)', strpos($body, 'advisory_students.php?section=' . $ids['g11']) === false && strpos($body, 'school_forms.php?section=' . $ids['g11']) === false);
$body = $c['college1']->get('search.php?q=Mathematics');
check('Search: hindi nakikita ng ibang teacher ang klase ng iba', strpos($body, 'class.php?id=') === false);
$body = $AD->get('search.php?q=Mathematics');
check('Search: nakikita ng SuperAdmin ang mga klase', strpos($body, 'class.php?id=') !== false);
$body = $A1->get('search.php?q=' . urlencode('%'));
check('Search: kulang sa 2 letra ay walang resulta; hindi wildcard ang %', strpos($body, 'learner_record.php') === false && strpos($body, 'class.php?id=') === false);
$body = $A1->get('search.php?q=' . urlencode('<script>alert(1)</script>'));
check('Search: nililinis ang tina-type', strpos($body, '<script>alert(1)</script>') === false);
$anonS = new Client($base); $anonS->get('search.php?q=Aquino');
check('Search: kailangang naka-login', $anonS->status === 302);
$body = $A1->get('classes.php');
check('Mga Klase: card grid na may banner at % ng iskor', has_php_error($body) === null && strpos($body, 'id="classgrid"') !== false && strpos($body, 'class="hero') !== false && strpos($body, 'role="progressbar"') !== false && strpos($body, 'Filipino 7') !== false && strpos($body, 'Mathematics 7') === false);
$myClass = (int)$pdo->query("SELECT id FROM classes WHERE teacher_id = (SELECT id FROM users WHERE username = 'adviser1') AND section_id = $g7 ORDER BY id LIMIT 1")->fetchColumn();
$body = $A1->get("class.php?id=$myClass&view=scores&term=1");
check('Class Record: may breadcrumb (Paaralan, Section, Subject, Term)', strpos($body, 'class="crumbs') !== false && strpos(text_of($body), 'Grade 7 - Rizal') !== false && strpos($body, 'aria-current="page">Term 1<') !== false, substr(text_of($body), 0, 200));
foreach (['index.php', 'advisory.php?list=1', 'school_forms.php', 'search.php'] as $pg) {
    $body = $A1->get($pg);
    check("Banner at search box sa $pg", has_php_error($body) === null && strpos($body, 'class="hero') !== false && strpos($body, 'action="search.php"') !== false && strpos($body, 'theme-toggle') !== false);
}
foreach (['schools.php', 'consolidator.php'] as $pg) {
    $body = $AD->get($pg);
    check("Banner sa $pg", $AD->status === 200 && has_php_error($body) === null && strpos($body, 'class="hero') !== false);
}

// Dashboard: stat cards kada role, "Kulang pa", at kabuuan kada paaralan
$body = $A1->get('index.php'); $tx = text_of($body);
check('Dashboard (adviser): learners, sections, kulang ang iskor, attendance at listahan ng Kulang pa', has_php_error($body) === null && strpos($tx, 'Mga learner') !== false
    && strpos($tx, 'Mga section') !== false && strpos($tx, 'Klaseng kulang ang iskor') !== false && strpos($tx, 'Attendance') !== false && strpos($body, 'id="kulang"') !== false && strpos($body, 'id="perschool"') === false, substr($tx, 0, 400));
check('Dashboard (adviser): walang link sa klase ng iba', preg_match_all('/class\.php\?id=(\d+)/', $body, $mm) >= 0
    && !array_diff(array_unique($mm[1]), $pdo->query("SELECT id FROM classes WHERE teacher_id = (SELECT id FROM users WHERE username = 'adviser1')")->fetchAll(PDO::FETCH_COLUMN)));
$body = $c['head_a']->get('index.php');
check('Dashboard (School Head): may kabuuan kada paaralan, sariling paaralan lang', has_php_error($body) === null && strpos($body, 'id="perschool"') !== false && strpos($body, 'Sample College') === false
    && strpos($body, 'class.php?id=') === false);
$body = $AD->get('index.php');
check('Dashboard (SuperAdmin): lahat ng paaralan', has_php_error($body) === null && strpos($body, 'id="perschool"') !== false && strpos($body, 'Paaralang Sampaguita') !== false);
$body = $c['college1']->get('index.php');
check('Dashboard (College): walang section o attendance, may Kulang pa', has_php_error($body) === null && strpos(text_of($body), 'Mga section') === false && strpos($body, 'id="kulang"') !== false);

// Class Record: autosave kada cell (JSON), lock, access, at progress bar
$it = $pdo->query("SELECT id, max_score FROM items WHERE class_id = $myClass AND term = 1 ORDER BY id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$lr = (int)$pdo->query("SELECT id FROM learners WHERE class_id = $myClass ORDER BY id LIMIT 1")->fetchColumn();
$key = $it['id'] . ':' . $lr;
$fetchHdr = ['X-Requested-With: fetch'];
$auto = function (Client $cl, array $payload, bool $csrf = true) use ($myClass, $fetchHdr) {
    $f = ['id' => $myClass, 'action' => 'save_scores', 'term' => 1, 'payload' => json_encode($payload)];
    if ($csrf) { $f['csrf'] = $cl->csrf(); }
    return json_decode($cl->request("class.php?id=$myClass", $f, $fetchHdr), true);
};
$scoreNow = fn() => $pdo->query("SELECT score FROM scores WHERE item_id = {$it['id']} AND learner_id = $lr")->fetchColumn();
$j = $auto($A1, [$key => '11']);
check('Autosave: na-save ang isang cell at JSON ang sagot (may % ng term)', $A1->status === 200 && is_array($j) && $j['saved'] === 1 && $j['bad'] === [] && isset($j['pct']) && (float)$scoreNow() === 11.0, json_encode($j));
$j = $auto($A1, [$key => (string)((float)$it['max_score'] + 1)]);
check('Autosave: lampas sa pinakamataas ay hindi sine-save at ibinabalik bilang bad', is_array($j) && $j['saved'] === 0 && $j['bad'] === [$key] && (float)$scoreNow() === 11.0, json_encode($j));
$auto($A1, [$key => '12'], false);
check('Autosave: walang CSRF = tinanggihan', $A1->status === 419 && (float)$scoreNow() === 11.0);
$auto($c['adviser2'], [$key => '13']);
check('Autosave: klase ng iba = 403', $c['adviser2']->status === 403 && (float)$scoreNow() === 11.0);
$A1->post("class.php?id=$myClass", ['id' => $myClass, 'action' => 'toggle_lock']);
$j = $auto($A1, [$key => '14']);
check('Autosave: naka-lock = 423 at walang nabago', $A1->status === 423 && isset($j['error']) && (float)$scoreNow() === 11.0);
$body = $A1->get("class.php?id=$myClass&view=scores&term=1");
check('Naka-lock: walang autosave script at naka-disable ang mga cell', strpos($body, 'id="savestate"') === false && strpos($body, 'disabled') !== false);
$A1->post("class.php?id=$myClass", ['id' => $myClass, 'action' => 'toggle_lock']);
$body = $A1->get("class.php?id=$myClass&view=scores&term=1");
check('Mga Iskor: progress bar kada term, sticky na grid at autosave', has_php_error($body) === null && strpos($body, 'id="termprogress"') !== false && substr_count($body, 'role="progressbar"') >= 3
    && strpos($body, 'grid-scroll') !== false && strpos($body, 'id="savestate"') !== false && strpos($body, 'I-save ang mga iskor') !== false);
$A1->post("class.php?id=$myClass", ['id' => $myClass, 'action' => 'save_scores', 'term' => 1, 'payload' => json_encode([$key => '15'])]);
check('Mga Iskor: gumagana pa rin ang karaniwang Save button', $A1->status === 302 && (float)$scoreNow() === 15.0);
$body = $A1->get("class.php?id=$myClass&view=learners");
check('Kumpirmasyon sa pagbura: may pangalan at laki', preg_match('/data-confirm="Burahin ang [^"]+ \(\d+ learner, \d+ gawain\)\? Mapupunta ito sa Recycle Bin\."/', $body) === 1
    && preg_match('/data-confirm="Alisin si [^"]+ \(\d+ iskor\) sa [^"]+\? Mapupunta ito sa Recycle Bin\."/', $body) === 1);
$body = $A1->get("class.php?id=$myClass&view=grades");
check('Mga Marka: may kulay ang mababa at mataas na marka', has_php_error($body) === null && (strpos($body, 'grade-low') !== false || strpos($body, 'grade-high') !== false));

// Mobile at PWA: manifest, service worker na static lang ang ini-cache, at naka-grupong drawer
$mf = json_decode((string)$anon->get('manifest.json'), true);
check('PWA: manifest.json na may theme color at mga icon', $anon->status === 200 && is_array($mf) && $mf['theme_color'] === '#1447e6' && $mf['display'] === 'standalone' && count($mf['icons']) >= 2);
foreach ($mf['icons'] ?? [] as $ic) { $anon->get($ic['src']); check('PWA: may file ang icon ' . $ic['src'], $anon->status === 200 && strpos($anon->type, 'image/png') === 0); }
$sw = (string)$anon->get('sw.js');
check('PWA: service worker ay para sa static na file lang', $anon->status === 200 && strpos($sw, "addEventListener('fetch'") !== false && strpos($sw, 'STATIC.test(url.pathname)') !== false
    && preg_match('/cache\.(add|addAll)\(/', $sw) === 0 && preg_match('/assets\\\\\/\[\^\?\]\+\\\\\.\(css\|js\|png\|svg\|ico\|woff2\?\)\|manifest\\\\\.json\)\$/', $sw) === 1);
// Ang pattern ng service worker ay hindi dapat tumama sa anumang page
preg_match('#var STATIC = /(.+)/;#', $sw, $pm);
$swRe = '#' . str_replace('#', '\#', $pm[1] ?? 'x^') . '#';
$hitsPage = false;
foreach (['/index.php', '/class.php', '/sf9.php', '/learner_record.php', '/search.php', '/', '/backup.php', '/assets/../index.php'] as $pth) { if (preg_match($swRe, $pth)) { $hitsPage = true; } }
check('PWA: walang page (.php) na tinatamaan ng cache pattern; tinatamaan ang CSS/JS', !$hitsPage && preg_match($swRe, '/assets/style.css') === 1 && preg_match($swRe, '/egrade/assets/app.js') === 1 && preg_match($swRe, '/manifest.json') === 1);
$body = $A1->get('index.php');
check('Layout: manifest, theme-color, favicon at naka-grupong drawer', strpos($body, 'rel="manifest"') !== false && strpos($body, 'name="theme-color" content="#1447e6"') !== false && strpos($body, 'rel="icon"') !== false
    && strpos($body, '<h4>PANGUNAHIN</h4>') !== false && strpos($body, '<h4>SCHOOL FORMS</h4>') !== false && strpos($body, 'DATOS AT KALIGTASAN') !== false);
$body = $c['college1']->get('index.php');
check('Layout: walang grupong SCHOOL FORMS para sa College', strpos($body, '<h4>SCHOOL FORMS</h4>') === false && strpos($body, '<h4>PANGUNAHIN</h4>') !== false);

// Logo ng paaralan, login page, "Ano ang bago"
$schoolA = $pdo->query("SELECT * FROM schools WHERE id = $A")->fetch(PDO::FETCH_ASSOC);
$sf = json_decode((string)$schoolA['settings'], true) ?: [];
$schoolForm = ['id' => $A, 'name' => $schoolA['name'], 'school_code' => $schoolA['school_code'], 'level' => $schoolA['level'], 'region' => $schoolA['region'], 'division' => $schoolA['division'], 'district' => $schoolA['district'],
    'address' => $schoolA['address'], 'contact' => $schoolA['contact'], 'motto' => 'Sample motto', 'head_name' => $schoolA['head_name'], 'current_sy' => $schoolA['current_sy'],
    'ww' => $sf['weights']['ww'] ?? 40, 'pt' => $sf['weights']['pt'] ?? 40, 'ex' => $sf['weights']['ex'] ?? 20, 'passing' => $sf['passing'] ?? 75, 'transmute' => 1, 'start_date' => '', 'end_date' => ''];
$png = dirname(__DIR__) . '/assets/icons/favicon-32.png';
$notImg = tempnam(sys_get_temp_dir(), 'bad'); file_put_contents($notImg, '<?php echo 1; ?>');
$body = $AD->upload('schools.php', $schoolForm, 'logo', $notImg, 'logo.png');
check('Logo: hindi larawan = tinanggihan', strpos($body, 'PNG o JPG lang') !== false && $cnt("SELECT COUNT(*) FROM school_logos WHERE school_id = $A") === 0);
$A1->upload('schools.php', $schoolForm, 'logo', $png, 'logo.png');
check('Logo: SuperAdmin lang ang puwedeng mag-upload', $A1->status === 403 && $cnt("SELECT COUNT(*) FROM school_logos WHERE school_id = $A") === 0);
$AD->upload('schools.php', $schoolForm, 'logo', $png, 'logo.png');
check('Logo: na-save ang PNG', $cnt("SELECT COUNT(*) FROM school_logos WHERE school_id = $A AND mime = 'image/png'") === 1);
$img = $anon->get("logo.php?school=$A");
check('Logo: naibibigay bilang larawan kahit hindi naka-login (para sa login page)', $anon->status === 200 && strpos($anon->type, 'image/png') === 0 && $img === file_get_contents($png));
$anon->get('logo.php?school=999999');
check('Logo: 404 kapag wala', $anon->status === 404);
$body = $anon->get('login.php?s=' . urlencode($schoolA['school_code']));
check('Login: pangalan at logo ng paaralan', $anon->status === 200 && strpos($body, htmlspecialchars($schoolA['name'])) !== false && strpos($body, "logo.php?school=$A") !== false && strpos($body, 'name="password"') !== false);
$body = $A1->get("class_report.php?id=$myClass&type=summary");
check('Ulat: may letterhead na may logo at pangalan ng paaralan', has_php_error($body) === null && strpos($body, 'class="letterhead"') !== false && strpos($body, "logo.php?school=$A") !== false);
$body = $A1->get("sf5.php?section=$g7");
check('SF5: hindi ginalaw ang opisyal na layout (walang letterhead)', strpos($body, 'class="letterhead"') === false);
$AD->post('schools.php', $schoolForm + ['remove_logo' => 1]);
check('Logo: naaalis', $cnt("SELECT COUNT(*) FROM school_logos WHERE school_id = $A") === 0);
$body = $A1->get('whatsnew.php');
check('Ano ang bago: may listahan at kasalukuyang bersyon', $A1->status === 200 && has_php_error($body) === null && strpos($body, 'v' . trim((string)shell_exec("grep -o \"APP_VERSION', '[0-9.]*\" " . escapeshellarg(dirname(__DIR__) . '/inc/bootstrap.php') . " | grep -o '[0-9.]*$'"))) !== false && strpos($body, 'Kasalukuyan') !== false);
$body = $A1->get('index.php');
check('Ano ang bago: may paalala sa ibang page at link sa footer', strpos($body, 'id="whatsnew"') !== false && strpos($body, 'href="whatsnew.php"') !== false);
$anonW = new Client($base); $anonW->get('whatsnew.php');
check('Ano ang bago: kailangang naka-login', $anonW->status === 302);

echo "\n" . ($fails ? count($fails) . ' ANG BUMAGSAK, ' : '') . "$pass ang pumasa.\n";
exit($fails ? 1 : 0);
