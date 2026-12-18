<?php
/** Excel (.xlsx) export gamit ang SimpleXLSXGen (MIT, isang file, walang Composer). */
declare(strict_types=1);

require_once __DIR__ . '/vendor/SimpleXLSXGen.php';

/** Nililinis ang datos para hindi mabasa bilang tag o formula ng library. */
function xt($v): string
{
    return str_replace(['<', '>'], ['‹', '›'], (string)($v ?? ''));
}

/**
 * Isang cell. $st: mga flag na pinagdikit:
 *  d = may border, h = header (bold, gitna, kulay), b = bold, c = gitna, r = kanan, w = wrap, t = pamagat
 */
function xc($v, string $st = 'd'): string
{
    $s = xt($v);
    $has = fn(string $f) => strpos($st, $f) !== false;
    if ($has('h')) {
        $ht = preg_match('/H(\d+)/', $st, $m) ? ' height="' . $m[1] . '"' : '';
        return '<style border="thin" bgcolor="#E6E6E6"' . $ht . '><b><center><middle><wraptext>' . $s . '</wraptext></middle></center></b></style>';
    }
    if ($has('g')) {   // banner ng bahagi (hal. SCHOLASTIC RECORD)
        return '<style border="thin" bgcolor="#D9D9D9"><b>' . $s . '</b></style>';
    }
    if ($has('t')) {
        return '<style font-size="14"><b><center>' . $s . '</center></b></style>';
    }
    if ($has('w')) {
        $s = '<wraptext>' . $s . '</wraptext>';
    }
    if ($has('c')) {
        $s = '<center>' . $s . '</center>';
    }
    if ($has('r')) {
        $s = '<right>' . $s . '</right>';
    }
    if ($has('b')) {
        $s = '<b>' . $s . '</b>';
    }
    if ($has('d')) {
        $ht = preg_match('/H(\d+)/', $st, $m) ? ' height="' . $m[1] . '"' : '';
        $s = '<style border="thin"' . $ht . '>' . $s . '</style>';
    } elseif (preg_match('/H(\d+)/', $st, $m)) {
        $s = '<style height="' . $m[1] . '">' . $s . '</style>';
    }
    return $s;
}

/** Isang hanay ng mga cell na pare-pareho ang style. */
function xrow(array $values, string $st = 'd'): array
{
    return array_map(fn($v) => xc($v, $st), $values);
}

/**
 * Mga unang hanay ng bawat form: pamagat, paliwanag, at header (School Name, School ID, ...).
 * Ang mga hanay ng header ay marker lang ('@pairs'); inilalatag ito ni xlsx_layout() ayon sa lapad ng mga column.
 */
function xlsx_header_rows(string $title, string $sub, array $pairs): array
{
    $rows = [[xc($title, 't')], ['<center><i>' . xt($sub) . '</i></center>'], []];
    foreach (array_chunk($pairs, 4, true) as $chunk) {
        $rows[] = ['@pairs', $chunk];
    }
    $rows[] = [];
    return $rows;
}

/** Papel at ayos ng bawat form kapag ipi-print mula sa Excel. 9 = A4, 5 = Legal. */
function xlsx_page_for(string $sheet): array
{
    $legal = ['SF1', 'SF3', 'SF4', 'SF6', 'SF7'];
    return ['paper' => in_array($sheet, $legal, true) ? 5 : 9, 'orientation' => $sheet === 'SF10' ? 'portrait' : 'landscape'];
}

/**
 * Inaayos ang mga hanay bago isulat: nakagitnang pamagat (merge sa buong lapad), header na naka-box
 * (label sa kaliwa, value sa kahon), at hinahanap ang mga header row ng table para ulitin sa bawat pahina.
 * Ibinabalik ang [rows, merges, titles].
 */
function xlsx_layout(array $rows, array $widths): array
{
    $n = 1;
    foreach ($rows as $r) { if (($r[0] ?? null) !== '@pairs') { $n = max($n, count($r)); } }
    $merges = [];
    $last = xcol($n);
    if ($n > 1 && isset($rows[0][0]) && strpos((string)$rows[0][0], 'font-size="14"') !== false) {
        $merges[] = 'A1:' . $last . '1';
        if (isset($rows[1][0]) && count($rows[1]) === 1) { $merges[] = 'A2:' . $last . '2'; }
    }
    // simula ng bawat isa sa 4 na bahagi ng lapad
    $w = [];
    for ($i = 1; $i <= $n; $i++) { $w[$i] = (float)($widths[$i] ?? 10); }
    $total = array_sum($w);
    $starts = [];
    if ($n >= 8) {
        $cum = 0; $k = 0;
        for ($i = 1; $i <= $n && $k < 4; $i++) {
            if ($cum >= $total * $k / 4 - 0.01 && (!$starts || $i >= end($starts) + 2)) { $starts[] = $i; $k++; }
            $cum += $w[$i];
        }
        if (count($starts) < 4) { $starts = []; }
    }
    // hati ng bawat bahagi: label (mga 40%) at kahon ng value. Kapag may isang hindi mahati, lahat ay "Label: Value" na kahon.
    $segs = [];
    $split = (bool)$starts;
    foreach ($starts as $j => $from) {
        $to = ($starts[$j + 1] ?? $n + 1) - 1;
        $seg = 0;
        for ($i = $from; $i <= $to; $i++) { $seg += $w[$i]; }
        $lab = $from; $acc = $w[$from];
        while ($lab < $to - 1 && $acc < $seg * 0.38) { $lab++; $acc += $w[$lab]; }
        $vEnd = ($to - $lab >= 3 && $j < 3) ? $to - 1 : $to;
        $vw = 0;
        for ($i = $lab + 1; $i <= $vEnd; $i++) { $vw += $w[$i]; }
        if ($acc < 12 || $vw < 14) { $split = false; }
        $segs[$j] = [$from, $lab, $vEnd, $to];
    }
    $titles = null;
    foreach ($rows as $ri => $r) {
        $rn = $ri + 1;
        if (($r[0] ?? null) === '@pairs') {
            $line = [];
            $j = 0;
            foreach ($r[1] as $label => $value) {
                if (!$starts) {   // makitid na sheet: simpleng "Label: Value"
                    $line[$j * 2] = xc($label . ': ' . $value, 'b');
                    $line[$j * 2 + 1] = '';
                    $j++;
                    continue;
                }
                [$from, $lab, $vEnd, $to] = $segs[$j];
                if (!$split) {   // hindi mahati nang maayos ang lapad: isang kahon na "Label: Value"
                    $text = $label . ': ' . $value;
                    $end = $j < 3 && $to > $from ? $to - 1 : $to;
                    $bw = 0;
                    for ($i = $from; $i <= $end; $i++) { $bw += $w[$i]; }
                    if ($bw < mb_strlen($text) * 1.2 + 2) { $end = $to; }
                    for ($i = $from; $i <= $end; $i++) { $line[$i - 1] = xc($i === $from ? $text : '', 'd'); }
                    if ($end > $from) { $merges[] = xcol($from) . $rn . ':' . xcol($end) . $rn; }
                    $j++;
                    continue;
                }
                $line[$from - 1] = '<right><b>' . xt($label) . ' </b></right>';
                for ($i = $lab + 1; $i <= $vEnd; $i++) { $line[$i - 1] = xc($i === $lab + 1 ? $value : '', 'dc'); }
                if ($lab > $from) { $merges[] = xcol($from) . $rn . ':' . xcol($lab) . $rn; }
                if ($vEnd > $lab + 1) { $merges[] = xcol($lab + 1) . $rn . ':' . xcol($vEnd) . $rn; }
                $j++;
            }
            $full = [];
            $max = $line ? max(array_keys($line)) : 0;
            for ($i = 0; $i <= $max; $i++) { $full[] = $line[$i] ?? ''; }
            $rows[$ri] = $full;
            continue;
        }
        $isHead = isset($r[0]) && is_string($r[0]) && strpos($r[0], 'bgcolor="#E6E6E6"') !== false;
        if ($titles === null && $isHead) { $titles = [$rn, $rn]; }
        elseif ($titles !== null && $titles[1] === $rn - 1 && $isHead) { $titles[1] = $rn; }
    }
    return [$rows, $merges, $titles];
}

/** Ipinapadala ang file sa browser at humihinto. $widths: numero ng column => lapad. */
function xlsx_send(string $filename, string $sheet, array $rows, array $widths = [], array $merges = [], $titleRows = 'auto'): void
{
    [$rows, $auto, $titles] = xlsx_layout($rows, $widths);
    if ($titleRows !== 'auto') { $titles = $titleRows ?: null; }   // [unang hanay, huling hanay] o false
    $x = Shuchkin\SimpleXLSXGen::fromArray($rows, mb_substr($sheet, 0, 31));
    $x->setDefaultFont('Arial')->setDefaultFontSize(9);
    $x->setPage(xlsx_page_for($sheet) + ['titles' => $titles]);
    foreach ($widths as $col => $w) {
        $x->setColWidth($col, $w);
    }
    foreach (array_merge($auto, $merges) as $m) {
        $x->mergeCells($m);
    }
    $x->downloadAs(preg_replace('/[^A-Za-z0-9._-]+/', '_', $filename));
    exit;
}

/**
 * Nagdaragdag ng isang hanay na binubuo ng mga pinagsamang cell.
 * $spans: listahan ng [teksto, bilang ng column, style]. Ang style na '' ay walang border; 'R' ay hilaw na markup.
 * $from: unang column (1 = A).
 */
function xspan(array &$rows, array &$merges, array $spans, int $from = 1): void
{
    $rn = count($rows) + 1;
    $line = array_fill(0, $from - 1, '');
    $col = $from;
    foreach ($spans as [$text, $n, $st]) {
        for ($i = 0; $i < $n; $i++) {
            if ($st === 'R') { $line[] = $i === 0 ? $text : ''; }   // R = hilaw na markup (nalinis na ng tumatawag)
            else { $line[] = ($st === '' && $text === '') ? '' : xc($i === 0 ? $text : '', $st); }
        }
        if ($n > 1 && !($st === '' && $text === '')) { $merges[] = xcol($col) . $rn . ':' . xcol($col + $n - 1) . $rn; }
        $col += $n;
    }
    $rows[] = $line;
}

/** Numero ng column (1 = A) papuntang letra. */
function xcol(int $n): string
{
    $s = '';
    while ($n > 0) {
        $n--;
        $s = chr(65 + $n % 26) . $s;
        $n = intdiv($n, 26);
    }
    return $s;
}

/** Mga merge para sa isang hanay ng header: bawat grupo ay $span na column, simula sa column $from. */
function xmerges(int $row, int $from, int $groups, int $span): array
{
    $out = [];
    for ($i = 0; $i < $groups; $i++) {
        $a = $from + $i * $span;
        $out[] = xcol($a) . $row . ':' . xcol($a + $span - 1) . $row;
    }
    return $out;
}

/** Maraming sheet sa isang file. $sheets: pangalan ng sheet => [mga hanay, mga lapad]. */
function xlsx_send_sheets(string $filename, array $sheets): void
{
    $x = null;
    $used = [];
    foreach ($sheets as $name => $def) {
        [$rows, $widths] = $def;
        [$rows, $auto] = xlsx_layout($rows, $widths);
        $auto = array_merge($auto, $def[2] ?? []);
        $name = mb_substr(preg_replace('/[\[\]\*\?\/\\\\:]/', ' ', (string)$name), 0, 28);
        $base = $name;
        for ($i = 2; isset($used[mb_strtolower($name)]); $i++) { $name = mb_substr($base, 0, 25) . ' ' . $i; }
        $used[mb_strtolower($name)] = true;
        if ($x === null) {
            $x = Shuchkin\SimpleXLSXGen::fromArray($rows, $name);
            $x->setDefaultFont('Arial')->setDefaultFontSize(9);
        } else {
            $x->addSheet($rows, $name);
        }
        $x->setPage(['paper' => 9, 'orientation' => 'portrait', 'titles' => null]);
        foreach ($widths as $col => $w) { $x->setColWidth($col, $w); }
        foreach ($auto as $m) { $x->mergeCells($m); }
    }
    $x->downloadAs(preg_replace('/[^A-Za-z0-9._-]+/', '_', $filename));
    exit;
}
