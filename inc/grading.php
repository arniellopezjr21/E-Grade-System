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
 * Ranggo mula sa pinakamataas: magkapareho ang marka = magkapareho ang ranggo, at nilalaktawan ang kasunod (1, 2, 2, 4).
 * $grades: id => marka (ang null ay walang ranggo). Ibinabalik: id => ranggo.
 */
function rank_grades(array $grades): array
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
            $cur = $pos;
            $prev = $g;
        }
        $rank[$id] = $cur;
    }
    return $rank;
}

/** Antas ng kahusayan ayon sa DepEd Order No. 8, s. 2015: [paglalarawan, daglat]. */
function do8_descriptor(?float $grade): array
{
    if ($grade === null) { return ['', '']; }
    if ($grade >= 90) { return ['Outstanding', 'O']; }
    if ($grade >= 85) { return ['Very Satisfactory', 'VS']; }
    if ($grade >= 80) { return ['Satisfactory', 'S']; }
    if ($grade >= 75) { return ['Fairly Satisfactory', 'FS']; }
    return ['Did Not Meet Expectations', 'DNME'];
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
            $pct = $x['score'] / $x['max'] * 100;   // PS = kabuuang iskor / kabuuang HPS x 100
            $detail[$t][$c] = $pct;
            $detail[$t]['ws'][$c] = $pct * $set['weights'][$c] / 100;   // WS = PS x bigat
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
    $final = null;
    if (!in_array(null, $terms, true) && $terms) {
        $final = (int)round(array_sum($terms) / count($terms));
    }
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
