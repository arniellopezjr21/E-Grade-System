<?php
/**
 * Pag-compute ng marka. Iisa lang ang computation sa buong system:
 *   compute_learner()  - mula sa items at scores ng isang learner (class record)
 *   compute_deped()    - K-12: PS, WS, Initial Grade at transmutation ng DepEd Order No. 8, s. 2015; tatlong term (DO 015, s. 2026)
 *   compute_college()  - College (Prelim, Midterm, Finals)
 * Ang School Forms ay tumatawag din dito; walang pangalawang formula.
 */
declare(strict_types=1);

const COMPONENTS = ['ww', 'pt', 'ex'];

/** Default na patakaran; napapalitan kada paaralan sa "Mga Paaralan" (schools.settings). */
function grading_defaults(string $level): array
{
    if ($level === 'college') {
        return [
            'terms' => [1 => 'Prelim', 2 => 'Midterm', 3 => 'Finals'],
            'components' => ['ww' => 'Class Standing', 'pt' => 'Performance / Projects', 'ex' => 'Major Exam'],
            'weights' => ['ww' => 30, 'pt' => 30, 'ex' => 40],
            'transmute' => false,
            'passing' => 75,
        ];
    }
    return [
        'terms' => [1 => 'Term 1', 2 => 'Term 2', 3 => 'Term 3'],
        'components' => ['ww' => 'Written/Oral Work', 'pt' => 'Performance Tasks', 'ex' => 'Examinations'],
        'weights' => ['ww' => 40, 'pt' => 40, 'ex' => 20],
        'transmute' => true,
        'passing' => 75,
    ];
}

/** Patakaran ng isang paaralan: default + mga binago sa settings (JSON). */
function grading_settings(string $level, ?string $settingsJson): array
{
    $set = grading_defaults($level);
    $custom = $settingsJson ? json_decode($settingsJson, true) : null;
    if (is_array($custom)) {
        foreach (COMPONENTS as $c) {
            if (isset($custom['weights'][$c]) && is_numeric($custom['weights'][$c])) {
                $set['weights'][$c] = (float)$custom['weights'][$c];
            }
        }
        if (isset($custom['transmute'])) {
            $set['transmute'] = (bool)$custom['transmute'];
        }
        if (isset($custom['passing']) && is_numeric($custom['passing'])) {
            $set['passing'] = (int)$custom['passing'];
        }
    }
    return $set;
}

/**
 * Mga preset ng bigat ayon sa pangkat ng subject (DepEd Order No. 8, s. 2015).
 * Bawat isa: [pangalan, ww, pt, ex].
 */
function weight_presets(): array
{
    return [
        'lang' => ['Languages, Araling Panlipunan, EsP / Values Education', 30, 50, 20],
        'mathsci' => ['Mathematics, Science', 40, 40, 20],
        'mapeh' => ['MAPEH, EPP, TLE', 20, 60, 20],
        'shs_core' => ['SHS: Core Subjects', 25, 50, 25],
        'shs_acad' => ['SHS Academic Track: iba pang subject', 25, 45, 30],
        'shs_acad_wi' => ['SHS Academic Track: Work Immersion, Research, Exhibit, Performance', 35, 40, 25],
        'shs_tvl' => ['SHS TVL / Sports / Arts and Design: iba pang subject', 20, 60, 20],
    ];
}

/** Hula ng preset mula sa pangalan ng subject o learning area; null kapag hindi matukoy. */
function preset_for_subject(string $name, string $grade = ''): ?string
{
    $n = mb_strtolower($name);
    if (in_array($grade, ['11', '12'], true)) {
        return 'shs_core';
    }
    if (preg_match('/math|science|agham|sipnayan/', $n)) {
        return 'mathsci';
    }
    if (preg_match('/mapeh|music|arts|physical|p\.e\.|health|epp|tle|technology and livelihood|edukasyong pantahanan|sining|musika/', $n)) {
        return 'mapeh';
    }
    if (preg_match('/filipino|english|mother tongue|araling|values|pagpapakatao|esp|gmrc|makabansa|language|reading|wika/', $n)) {
        return 'lang';
    }
    return null;
}

/** Patakaran ng isang klase: patakaran ng paaralan, pero ang bigat ay sa klase kapag itinakda ('{"ww":30,"pt":50,"ex":20}'). */
function class_grading(array $set, ?string $weightsJson): array
{
    $w = $weightsJson ? json_decode($weightsJson, true) : null;
    if (is_array($w) && isset($w['ww'], $w['pt'], $w['ex']) && abs($w['ww'] + $w['pt'] + $w['ex'] - 100) < 0.01) {
        $set['weights'] = ['ww' => (float)$w['ww'], 'pt' => (float)$w['pt'], 'ex' => (float)$w['ex']];
        $set['weights_custom'] = true;
    }
    return $set;
}

/** Marka ng pinagsamang subject (hal. MAPEH): average ng mga bahagi, bilog sa buong numero; null kapag may kulang. */
function average_grade(array $parts): ?int
{
    if (!$parts || in_array(null, $parts, true)) {
        return null;
    }
    return (int)round(array_sum($parts) / count($parts));
}

/**
 * Ranggo mula sa pinakamataas. Magkapareho ang marka = magkapareho ang ranggo.
 * $mode 'skip' (default): nilalaktawan ang kasunod (1, 1, 3). $mode 'dense': hindi nilalaktawan (1, 1, 2).
 * Batayan: walang DepEd Order na nagtatakda ng paraan sa tabla; setting ito (rank_tie) ayon sa bilin ng may-ari.
 * $grades: id => marka (ang null ay walang ranggo). Ibinabalik: id => ranggo.
 */
function rank_grades(array $grades, string $mode = 'skip'): array
{
    $vals = array_filter($grades, fn($g) => $g !== null);
    arsort($vals);
    $rank = [];
    $pos = 0;
    $prev = null;
    $cur = 0;
    foreach ($vals as $id => $g) {
        $pos++;
        if ($prev === null || abs($g - $prev) > 1e-9) {
            $cur = $mode === 'dense' ? $cur + 1 : $pos;
            $prev = $g;
        }
        $rank[$id] = $cur;
    }
    return $rank;
}

/** Ranggo sa loob ng bawat pangkat (hal. kada kasarian). $groupOf: id => pangkat. Ibinabalik: id => ranggo sa pangkat niya. */
function rank_within(array $grades, array $groupOf, string $mode = 'skip'): array
{
    $by = [];
    foreach ($grades as $id => $g) { $by[$groupOf[$id] ?? ''][$id] = $g; }
    $out = [];
    foreach ($by as $list) { $out += rank_grades($list, $mode); }
    return $out;
}

/** Antas ng kahusayan ayon sa DepEd Order No. 8, s. 2015 (default na talahanayan): [paglalarawan, daglat]. */
function do8_descriptor(?float $grade): array
{
    return descriptor_for($grade, rule_defaults());
}

/** Transmutation table ng DepEd (initial grade 60 = 75). */
function transmute(float $initial): int
{
    $initial = max(0.0, min(100.0, $initial));
    if ($initial >= 60) {
        return (int)min(100, 75 + floor(round(($initial - 60) / 1.6, 6)));
    }
    return (int)(60 + floor(round($initial / 4, 6)));
}

/**
 * Ubod ng computation. $tot[term][component] = ['score' => kabuuang iskor, 'max' => kabuuang
 * pinakamataas na iskor, 'n' => bilang ng naitalang iskor].
 * Ang term na walang item o walang kahit isang iskor ay null (hindi zero).
 * Ang Final Grade ay lumalabas lang kapag kumpleto ang tatlong term.
 */
function grade_from_totals(array $tot, array $set, array $overrides = []): array
{
    $terms = [];
    $detail = [];
    $auto = [];
    foreach (array_keys($set['terms']) as $t) {
        $sum = 0.0;
        $wsum = 0.0;
        $n = 0;
        $detail[$t] = [];
        foreach (COMPONENTS as $c) {
            $x = $tot[$t][$c] ?? null;
            if (!$x || $x['max'] <= 0) {
                $detail[$t][$c] = null;
                continue;
            }
            $pct = percentage_score((float)$x['score'], (float)$x['max']);   // DO 8 s.2015: PS = kabuuang iskor / kabuuang HPS x 100
            $detail[$t][$c] = $pct;
            $detail[$t]['ws'][$c] = weighted_score($pct, (float)$set['weights'][$c]);   // DO 8 s.2015: WS = PS x bigat
            $sum += $pct * $set['weights'][$c];
            $wsum += $set['weights'][$c];
            $n += (int)$x['n'];
        }
        if ($wsum <= 0 || $n === 0) {
            $terms[$t] = null;
            $detail[$t]['initial'] = null;
            continue;
        }
        $initial = $sum / $wsum;
        $detail[$t]['initial'] = $initial;
        $terms[$t] = $set['transmute'] ? transmute($initial) : (int)round($initial);
    }
    // Manual na marka: pinapalitan ang kinuwentang marka ng term; nakatala kung alin ang pinalitan
    $auto = $terms;
    $overridden = [];
    foreach ($overrides as $t => $g) {
        if (array_key_exists($t, $terms) && is_numeric($g)) {
            $terms[$t] = (int)$g;
            $overridden[] = (int)$t;
        }
    }
    $final = final_grade($terms);   // DO 8 s.2015: average ng mga marka kada term, bilog sa buong numero
    return ['terms' => $terms, 'final' => $final, 'detail' => $detail, 'auto' => $auto, 'overridden' => $overridden];
}

/** K-12: DepEd Order No. 015, s. 2026. */
function compute_deped(array $tot, array $set, array $overrides = []): array
{
    $r = grade_from_totals($tot, $set, $overrides);
    $r['remarks'] = $r['final'] === null ? '' : ($r['final'] >= $set['passing'] ? 'Passed' : 'Failed');
    return $r;
}

/** College: Prelim, Midterm, Finals. */
function compute_college(array $tot, array $set, array $overrides = []): array
{
    $r = grade_from_totals($tot, $set, $overrides);
    $r['remarks'] = $r['final'] === null ? '' : ($r['final'] >= $set['passing'] ? 'Passed' : 'Failed');
    return $r;
}

/**
 * Marka ng isang learner sa isang klase.
 * $items: listahan ng items ng klase; $scores: item_id => score ng learner na ito.
 */
function compute_learner(string $level, array $items, array $scores, array $set, array $overrides = []): array
{
    $tot = [];
    foreach ($items as $it) {
        $t = (int)$it['term'];
        $c = $it['component'];
        if (!isset($tot[$t][$c])) {
            $tot[$t][$c] = ['score' => 0.0, 'max' => 0.0, 'n' => 0];
        }
        $tot[$t][$c]['max'] += (float)$it['max_score'];
        if (isset($scores[$it['id']]) && $scores[$it['id']] !== '') {
            $tot[$t][$c]['score'] += (float)$scores[$it['id']];
            $tot[$t][$c]['n']++;
        }
    }
    return $level === 'college' ? compute_college($tot, $set, $overrides) : compute_deped($tot, $set, $overrides);
}

/**
 * Buod ng isang hanay ng marka (para sa Consolidator): bilang, mean, median, standard deviation (population),
 * ilan ang pumasa (>= $pass) at porsiyento nito. Hindi isinasama ang mga null (kulang pa ang marka).
 */
function grade_stats(array $values, float $pass = 75.0): array
{
    $v = array_values(array_map('floatval', array_filter($values, fn($x) => $x !== null && $x !== '')));
    $n = count($v);
    if ($n === 0) {
        return ['n' => 0, 'mean' => null, 'median' => null, 'sd' => null, 'passed' => 0, 'pass_pct' => null];
    }
    sort($v);
    $mean = array_sum($v) / $n;
    $median = $n % 2 ? $v[intdiv($n, 2)] : ($v[$n / 2 - 1] + $v[$n / 2]) / 2;
    $var = array_sum(array_map(fn($x) => ($x - $mean) ** 2, $v)) / $n;
    $passed = count(array_filter($v, fn($x) => $x >= $pass));
    return ['n' => $n, 'mean' => $mean, 'median' => $median, 'sd' => sqrt($var), 'passed' => $passed, 'pass_pct' => $passed / $n * 100];
}


/* =====================================================================================================
 * MGA PATAKARAN (rules). Lahat ng threshold ay nasa iisang settings table (grading_rules) at may default dito.
 * Ang bawat function ay walang database para masubok nang mag-isa (tests/grading_test.php).
 * ===================================================================================================== */

/** Default ng lahat ng threshold. Napapalitan sa "Mga Patakaran" (rules.php) at iniimbak sa table na grading_rules. */
function rule_defaults(): array
{
    return [
        // Pangalan ng patakarang nakalimbag sa ilalim ng pamagat ng mga School Form
        'policy' => 'DepEd Order No. 8, s. 2015',
        // DepEd Order No. 8, s. 2015: pasado ang 75 pataas
        'passing' => 75,
        // DepEd Order No. 8, s. 2015, talahanayan ng descriptor: [pinakamababa, pinakamataas, label, daglat]
        'descriptors' => [[90, 100, 'Outstanding', 'O'], [85, 89, 'Very Satisfactory', 'VS'], [80, 84, 'Satisfactory', 'S'],
            [75, 79, 'Fairly Satisfactory', 'FS'], [0, 74, 'Did Not Meet Expectations', 'DNME']],
        // DepEd Order No. 8, s. 2015 (promotion and retention): pasado lahat = promoted; bagsak sa hanggang 2 = remedial; 3 pataas = retained
        'max_failed_for_remedial' => 2,
        'actions' => ['promoted' => 'PROMOTED', 'remedial' => 'CONDITIONAL', 'retained' => 'RETAINED'],
        // DepEd Order No. 36, s. 2016 (Academic Excellence Award): [pinakamababa, pinakamataas, label], mula sa General Average
        'honors' => [[98, 100, 'With Highest Honors'], [95, 97, 'With High Honors'], [90, 94, 'With Honors']],
        // Pinakamababang Final Grade sa bawat learning area para maging karapat-dapat. Bilin ng may-ari (default 85); 0 = walang ganitong kondisyon.
        'honors_min_subject' => 85,
        // Tabla sa ranggo: 'skip' = 1,1,3 ; 'dense' = 1,1,2
        'rank_tie' => 'skip',
        // School Form 2 (DepEd Order No. 4, s. 2014), guideline ng form: i-flag ang 5 magkakasunod na araw na absent
        'sf2_consecutive_absences' => 5,
        // MPS: ilang porsiyento ng kabuuang aytem ang itinuturing na pumasa
        'mps_pass' => 75,
        // Phil-IRI (DepEd Order No. 14, s. 2018; Phil-IRI Manual 2018): pinakamababang % para sa bawat antas
        'philiri' => ['word_independent' => 97, 'word_instructional' => 90, 'comp_independent' => 80, 'comp_instructional' => 59],
    ];
}

/** Pinagsasama ang default at ang mga nakaimbak na halaga; itinatapon ang maling hugis para hindi masira ang computation. */
function rules_merge(array $stored): array
{
    $r = rule_defaults();
    foreach (['passing', 'max_failed_for_remedial', 'honors_min_subject', 'sf2_consecutive_absences', 'mps_pass'] as $k) {
        if (isset($stored[$k]) && is_numeric($stored[$k]) && $stored[$k] >= 0 && $stored[$k] <= 100) { $r[$k] = (int)$stored[$k]; }
    }
    if (is_string($stored['policy'] ?? null) && trim($stored['policy']) !== '') { $r['policy'] = mb_substr(trim($stored['policy']), 0, 80); }
    if (in_array($stored['rank_tie'] ?? '', ['skip', 'dense'], true)) { $r['rank_tie'] = $stored['rank_tie']; }
    foreach (['descriptors' => 3, 'honors' => 3] as $k => $min) {
        $rows = [];
        foreach ((array)($stored[$k] ?? []) as $row) {
            if (is_array($row) && count($row) >= $min && is_numeric($row[0]) && is_numeric($row[1]) && $row[0] <= $row[1] && trim((string)$row[2]) !== '') {
                $rows[] = [(int)$row[0], (int)$row[1], trim((string)$row[2]), trim((string)($row[3] ?? ''))];
            }
        }
        if ($rows) {
            usort($rows, fn($a, $b) => $b[0] <=> $a[0]);
            $r[$k] = $k === 'honors' ? array_map(fn($x) => array_slice($x, 0, 3), $rows) : $rows;
        }
    }
    foreach (array_keys($r['actions']) as $k) {
        if (isset($stored['actions'][$k]) && trim((string)$stored['actions'][$k]) !== '') { $r['actions'][$k] = trim((string)$stored['actions'][$k]); }
    }
    foreach (array_keys($r['philiri']) as $k) {
        if (isset($stored['philiri'][$k]) && is_numeric($stored['philiri'][$k])) { $r['philiri'][$k] = (float)$stored['philiri'][$k]; }
    }
    return $r;
}

/** Mga patakarang umiiral: default + laman ng table na grading_rules. Kapag wala pa ang table, default lang. */
function grading_rules(bool $fresh = false): array
{
    static $cache = null;
    if ($cache !== null && !$fresh) { return $cache; }
    $stored = [];
    try {
        foreach (q('SELECT name, value FROM grading_rules') as $row) { $stored[$row['name']] = json_decode((string)$row['value'], true); }
    } catch (Throwable $e) {
        $stored = [];
    }
    return $cache = rules_merge($stored);
}

/** DepEd Order No. 8, s. 2015: Percentage Score = kabuuang iskor / kabuuang Highest Possible Score x 100. Null kapag walang HPS. */
function percentage_score(float $sumScores, float $sumHps): ?float
{
    return $sumHps > 0 ? $sumScores / $sumHps * 100 : null;
}

/** DepEd Order No. 8, s. 2015: Weighted Score = Percentage Score x bigat ng bahagi (%). */
function weighted_score(float $ps, float $weightPct): float
{
    return $ps * $weightPct / 100;
}

/** DepEd Order No. 8, s. 2015: Initial Grade = WS ng Written Work + WS ng Performance Task + WS ng Quarterly Assessment. */
function initial_grade(array $ws): float
{
    return (float)array_sum($ws);
}

/** DepEd Order No. 8, s. 2015: Final Grade ng learning area = average ng mga marka kada term, bilog sa buong numero. Null kapag may kulang na term. */
function final_grade(array $termGrades): ?int
{
    if (!$termGrades || in_array(null, $termGrades, true)) { return null; }
    return (int)round(array_sum($termGrades) / count($termGrades));
}

/** DepEd Order No. 8, s. 2015: General Average = average ng Final Grade ng lahat ng learning area, bilog sa buong numero. Iisang learning area ang MAPEH. */
function general_average(array $finals): ?int
{
    return final_grade($finals);
}

/** Descriptor ng isang marka ayon sa talahanayan sa settings (default: DepEd Order No. 8, s. 2015). Ibinabalik: [label, daglat]. */
function descriptor_for(?float $grade, array $rules): array
{
    if ($grade === null) { return ['', '']; }
    $g = (int)round($grade);
    foreach ($rules['descriptors'] as $d) {
        if ($g >= $d[0] && $g <= $d[1]) { return [$d[2], $d[3] ?? '']; }
    }
    return ['', ''];
}

/**
 * DepEd Order No. 8, s. 2015 (promotion and retention): Final Grade na 75 pataas sa lahat = 'promoted';
 * bagsak sa hindi hihigit sa 2 learning area = 'remedial' (conditional, para sa remediation); 3 pataas = 'retained'.
 * Null kapag may learning area na wala pang Final Grade.
 */
function promotion_status(array $finals, array $rules): ?string
{
    if (!$finals || in_array(null, $finals, true)) { return null; }
    $failed = count(array_filter($finals, fn($f) => $f < $rules['passing']));
    return $failed === 0 ? 'promoted' : ($failed <= $rules['max_failed_for_remedial'] ? 'remedial' : 'retained');
}

/**
 * DepEd Order No. 36, s. 2016 (Academic Excellence Award): With Honors 90-94, With High Honors 95-97, With Highest Honors 98-100,
 * batay sa General Average. Dagdag na kondisyon mula sa settings: walang Final Grade na mas mababa sa honors_min_subject.
 * Ibinabalik ang label, o '' kapag walang karangalan.
 */
function honors_for(?int $generalAverage, array $finals, array $rules): string
{
    if ($generalAverage === null || !$finals || in_array(null, $finals, true)) { return ''; }
    if ($rules['honors_min_subject'] > 0 && min($finals) < $rules['honors_min_subject']) { return ''; }
    foreach ($rules['honors'] as [$lo, $hi, $label]) {
        if ($generalAverage >= $lo && $generalAverage <= $hi) { return $label; }
    }
    return '';
}

/** School Form 2 (DepEd Order No. 4, s. 2014): Average Daily Attendance = kabuuan ng pumasok kada araw / bilang ng school days. */
function sf2_ada(array $dailyPresent, int $schoolDays): ?float
{
    return $schoolDays > 0 ? array_sum($dailyPresent) / $schoolDays : null;
}

/** School Form 2: Percentage of Enrolment = registered learners sa dulo ng buwan / enrolment as of 1st Friday ng school year x 100. */
function sf2_pct_enrolment(int $registered, int $enrolFirstFriday): ?float
{
    return $enrolFirstFriday > 0 ? $registered / $enrolFirstFriday * 100 : null;
}

/** School Form 2: Percentage of Attendance for the month = Average Daily Attendance / registered learners x 100. */
function sf2_pct_attendance(?float $ada, int $registered): ?float
{
    return $ada !== null && $registered > 0 ? $ada / $registered * 100 : null;
}

/**
 * School Form 2: may N magkakasunod na school day na absent? $absentByDay: listahan ng true/false ayon sa pagkakasunod ng school days.
 * Ibinabalik ang pinakamahabang sunod-sunod na absent.
 */
function longest_absence_run(array $absentByDay): int
{
    $run = 0;
    $max = 0;
    foreach ($absentByDay as $a) {
        $run = $a ? $run + 1 : 0;
        $max = max($max, $run);
    }
    return $max;
}

/** School Form 8: Body Mass Index = timbang (kg) / tangkad (m) squared. Ang kategorya ay mula sa WHO Growth Reference 2007 (inc/who.php, inc/who_data.php). */
function bmi_value(float $kg, float $m): ?float
{
    return $m > 0 ? $kg / ($m * $m) : null;
}

/**
 * Mean Percentage Score = mean ng raw score / kabuuang bilang ng aytem x 100. (Walang DepEd Order na binabanggit dito; karaniwang formula ng NAT at mga division.)
 * $rawTotals: raw score ng bawat learner. Ibinabalik din ang mean, median, SD (population) at ilan ang umabot sa $passPct ng kabuuang aytem.
 */
function mps_stats(array $rawTotals, float $totalItems, float $passPct = 75.0): array
{
    $v = array_values(array_map('floatval', array_filter($rawTotals, fn($x) => $x !== null && $x !== '')));
    $n = count($v);
    if ($n === 0 || $totalItems <= 0) {
        return ['n' => 0, 'mean' => null, 'median' => null, 'sd' => null, 'mps' => null, 'passed' => 0, 'pass_pct' => null];
    }
    $st = grade_stats($v, $totalItems * $passPct / 100);
    return ['n' => $n, 'mean' => $st['mean'], 'median' => $st['median'], 'sd' => $st['sd'], 'mps' => $st['mean'] / $totalItems * 100, 'passed' => $st['passed'], 'pass_pct' => $st['pass_pct']];
}

/**
 * Phil-IRI (DepEd Order No. 14, s. 2018; Phil-IRI Manual 2018). Antas sa pagbasa ng salita at sa pag-unawa:
 * Word Reading: 97-100% Independent, 90-96% Instructional, 89% pababa Frustration.
 * Comprehension: 80-100% Independent, 59-79% Instructional, 58% pababa Frustration.
 * Kabuuang antas: Independent kapag parehong Independent; Frustration kapag alinman ay Frustration; kung hindi, Instructional.
 */
function philiri_level(?float $wordPct, ?float $compPct, array $rules): string
{
    if ($wordPct === null || $compPct === null) { return ''; }
    $p = $rules['philiri'];
    $w = $wordPct >= $p['word_independent'] ? 2 : ($wordPct >= $p['word_instructional'] ? 1 : 0);
    $c = $compPct >= $p['comp_independent'] ? 2 : ($compPct >= $p['comp_instructional'] ? 1 : 0);
    return ['Frustration', 'Instructional', 'Independent'][min($w, $c)];
}

/** School Form 9 (DepEd Order No. 8, s. 2015), Observed Values: AO Always, SO Sometimes, RO Rarely, NO Not Observed; isang marka kada term. */
function value_marks(): array
{
    return ['AO' => 'Always Observed', 'SO' => 'Sometimes Observed', 'RO' => 'Rarely Observed', 'NO' => 'Not Observed'];
}

function valid_value_mark(string $mark): bool
{
    return isset(value_marks()[strtoupper(trim($mark))]);
}
