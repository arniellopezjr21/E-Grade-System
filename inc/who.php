<?php
/** BMI at height-for-age ayon sa WHO Growth Reference 2007 (5-19 taon), ang ginagamit ng DepEd sa SF8. */
declare(strict_types=1);

function who_table(): array
{
    static $t = null;
    return $t ??= require __DIR__ . '/who_data.php';
}

/** Z-score mula sa LMS. May pagwawasto ang WHO kapag lampas ng 3 SD (para sa BMI). */
function who_z(float $x, float $l, float $m, float $s): float
{
    $z = (pow($x / $m, $l) - 1) / ($l * $s);
    $sd = fn(float $n) => $m * pow(1 + $l * $s * $n, 1 / $l);
    if ($z > 3) {
        return 3 + ($x - $sd(3)) / ($sd(3) - $sd(2));
    }
    if ($z < -3) {
        return -3 + ($x - $sd(-3)) / ($sd(-2) - $sd(-3));
    }
    return $z;
}

/**
 * BMI, kategorya ng BMI at height-for-age ng isang learner.
 * Blangko ang kategorya kapag walang birthdate o wala sa saklaw ng reference (5 taon at 1 buwan hanggang 19 taon).
 */
function who_assess(string $sex, ?string $birthdate, string $measuredOn, float $weightKg, float $heightM): array
{
    $bmi = $heightM > 0 ? round($weightKg / ($heightM * $heightM), 2) : 0.0;
    $r = ['bmi' => $bmi, 'bmi_category' => '', 'hfa_category' => '', 'age_months' => null, 'bmi_z' => null, 'hfa_z' => null];
    if (!$birthdate || $heightM <= 0) {
        return $r;
    }
    $diff = (new DateTimeImmutable($birthdate))->diff(new DateTimeImmutable($measuredOn));
    $months = $diff->y * 12 + $diff->m;
    $r['age_months'] = $months;
    $t = who_table();
    if ($diff->invert || !isset($t['bmi'][$sex][$months], $t['hfa'][$sex][$months])) {
        return $r;
    }
    $zb = who_z($bmi, ...$t['bmi'][$sex][$months]);
    $zh = who_z($heightM * 100, ...$t['hfa'][$sex][$months]);
    $r['bmi_z'] = $zb;
    $r['hfa_z'] = $zh;
    $r['bmi_category'] = $zb < -3 ? 'Severely Wasted' : ($zb < -2 ? 'Wasted' : ($zb <= 1 ? 'Normal' : ($zb <= 2 ? 'Overweight' : 'Obese')));
    $r['hfa_category'] = $zh < -3 ? 'Severely Stunted' : ($zh < -2 ? 'Stunted' : ($zh <= 2 ? 'Normal' : 'Tall'));
    return $r;
}
