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
        return '<style border="thin" bgcolor="#E6E6E6"><b><center><middle><wraptext>' . $s . '</wraptext></middle></center></b></style>';
    }
    if ($has('t')) {
        return '<style font-size="14"><b>' . $s . '</b></style>';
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
        $s = '<style border="thin">' . $s . '</style>';
    }
    return $s;
}

/** Isang hanay ng mga cell na pare-pareho ang style. */
function xrow(array $values, string $st = 'd'): array
{
    return array_map(fn($v) => xc($v, $st), $values);
}

/** Mga unang hanay ng bawat form: pamagat, paliwanag, at header (School Name, School ID, ...). */
function xlsx_header_rows(string $title, string $sub, array $pairs): array
{
    $rows = [[xc($title, 't')], [xc($sub, '')], []];
    foreach (array_chunk($pairs, 4, true) as $chunk) {
        $r = [];
        foreach ($chunk as $label => $value) {
            $r[] = xc($label . ':', 'b');
            $r[] = xc($value, '');
            $r[] = '';
        }
        $rows[] = $r;
    }
    $rows[] = [];
    return $rows;
}

/** Ipinapadala ang file sa browser at humihinto. $widths: numero ng column => lapad. */
function xlsx_send(string $filename, string $sheet, array $rows, array $widths = [], array $merges = []): void
{
    $x = Shuchkin\SimpleXLSXGen::fromArray($rows, mb_substr($sheet, 0, 31));
    $x->setDefaultFont('Arial')->setDefaultFontSize(9);
    foreach ($widths as $col => $w) {
        $x->setColWidth($col, $w);
    }
    foreach ($merges as $m) {
        $x->mergeCells($m);
    }
    $x->downloadAs(preg_replace('/[^A-Za-z0-9._-]+/', '_', $filename));
    exit;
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
    foreach ($sheets as $name => [$rows, $widths]) {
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
        foreach ($widths as $col => $w) { $x->setColWidth($col, $w); }
    }
    $x->downloadAs(preg_replace('/[^A-Za-z0-9._-]+/', '_', $filename));
    exit;
}
