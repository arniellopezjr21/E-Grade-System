<?php
/**
 * Pag-compute ng marka. Iisa lang ang computation sa buong system:
 *   compute_learner()  - mula sa items at scores ng isang learner (class record)
 *   compute_deped()    - K-12, DepEd Order No. 015, s. 2026 (tatlong term)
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
function grade_from_totals(array $tot, array $set): array
{
    $terms = [];
    $detail = [];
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
            $pct = $x['score'] / $x['max'] * 100;
            $detail[$t][$c] = $pct;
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
    $final = null;
    if (!in_array(null, $terms, true) && $terms) {
        $final = (int)round(array_sum($terms) / count($terms));
    }
    return ['terms' => $terms, 'final' => $final, 'detail' => $detail];
}

/** K-12: DepEd Order No. 015, s. 2026. */
function compute_deped(array $tot, array $set): array
{
    $r = grade_from_totals($tot, $set);
    $r['remarks'] = $r['final'] === null ? '' : ($r['final'] >= $set['passing'] ? 'Passed' : 'Failed');
    return $r;
}

/** College: Prelim, Midterm, Finals. */
function compute_college(array $tot, array $set): array
{
    $r = grade_from_totals($tot, $set);
    $r['remarks'] = $r['final'] === null ? '' : ($r['final'] >= $set['passing'] ? 'Passed' : 'Failed');
    return $r;
}

/**
 * Marka ng isang learner sa isang klase.
 * $items: listahan ng items ng klase; $scores: item_id => score ng learner na ito.
 */
function compute_learner(string $level, array $items, array $scores, array $set): array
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
    return $level === 'college' ? compute_college($tot, $set) : compute_deped($tot, $set);
}
