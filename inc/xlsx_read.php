<?php
/** Simpleng pagbasa ng .xlsx (unang sheet) at .csv papuntang array ng mga hanay. Walang Composer; ZipArchive at SimpleXML lang. */
declare(strict_types=1);

/** Ibinabalik ang mga hanay (0-based na column), o string na mensahe ng error. */
function sheet_read(string $path, string $name, int $maxRows = 3000)
{
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if ($ext === 'csv' || $ext === 'txt') {
        $rows = [];
        $fh = fopen($path, 'r');
        $first = (string)fgets($fh);
        rewind($fh);
        $sep = substr_count($first, "\t") > substr_count($first, ',') ? "\t" : (substr_count($first, ';') > substr_count($first, ',') ? ';' : ',');
        while (($r = fgetcsv($fh, 0, $sep, '"', '\\')) !== false && count($rows) < $maxRows) {
            $rows[] = array_map(fn($v) => trim(preg_replace('/^\xEF\xBB\xBF/', '', (string)$v)), $r);
        }
        fclose($fh);
        return $rows;
    }
    if ($ext !== 'xlsx') {
        return 'Excel (.xlsx) o CSV lang ang tinatanggap. Kung .xls ang file, i-save muna bilang .xlsx.';
    }
    if (!class_exists('ZipArchive')) {
        return 'Hindi mabasa ang .xlsx sa server na ito. I-save ang file bilang CSV at iyon ang i-upload.';
    }
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        return 'Hindi mabuksan ang file. Siguraduhing .xlsx ito at hindi sira.';
    }
    $strings = [];
    $ss = $zip->getFromName('xl/sharedStrings.xml');
    if ($ss !== false && strlen($ss) < 20000000) {
        $x = @simplexml_load_string($ss);
        if ($x) {
            foreach ($x->si as $si) {
                $t = isset($si->t) ? (string)$si->t : '';
                foreach ($si->r as $run) { $t .= (string)$run->t; }
                $strings[] = $t;
            }
        }
    }
    // unang sheet: ang may pinakamababang numero
    $sheet = null;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $n = $zip->getNameIndex($i);
        if (preg_match('#^xl/worksheets/sheet(\d+)\.xml$#', $n, $m) && ($sheet === null || (int)$m[1] < $sheet[0])) { $sheet = [(int)$m[1], $n]; }
    }
    $xml = $sheet ? $zip->getFromName($sheet[1]) : false;
    $zip->close();
    if ($xml === false || strlen($xml) > 30000000) {
        return 'Walang mabasang sheet sa file, o masyadong malaki ito.';
    }
    $x = @simplexml_load_string($xml);
    if (!$x || !isset($x->sheetData)) {
        return 'Hindi mabasa ang laman ng sheet.';
    }
    $rows = [];
    foreach ($x->sheetData->row as $row) {
        $rn = (int)$row['r'] - 1;
        if ($rn < 0) { $rn = count($rows); }
        if ($rn >= $maxRows) { break; }
        $line = [];
        foreach ($row->c as $c) {
            $ref = (string)$c['r'];
            $col = 0;
            if (preg_match('/^([A-Z]+)/', $ref, $m)) {
                foreach (str_split($m[1]) as $ch) { $col = $col * 26 + ord($ch) - 64; }
                $col--;
            } else {
                $col = count($line);
            }
            if ($col > 200) { continue; }
            $t = (string)$c['t'];
            if ($t === 's') { $v = $strings[(int)$c->v] ?? ''; }
            elseif ($t === 'inlineStr') { $v = (string)$c->is->t; foreach ($c->is->r as $run) { $v .= (string)$run->t; } }
            else { $v = (string)$c->v; }
            $line[$col] = trim($v);
        }
        if ($line) {
            $full = [];
            for ($i = 0, $mx = max(array_keys($line)); $i <= $mx; $i++) { $full[] = $line[$i] ?? ''; }
            $rows[$rn] = $full;
        }
    }
    ksort($rows);
    return $rows;   // may susi ayon sa numero ng hanay (0-based); maaaring may laktaw
}

/** Petsa mula sa cell ng Excel: serial number, mm/dd/yyyy, o yyyy-mm-dd. Ibinabalik ang Y-m-d o null. */
function sheet_date(string $v): ?string
{
    $v = trim($v);
    if ($v === '') { return null; }
    if (is_numeric($v) && $v > 10000 && $v < 80000) { return gmdate('Y-m-d', (int)round(((float)$v - 25569) * 86400)); }
    if (preg_match('#^(\d{1,2})[/-](\d{1,2})[/-](\d{4})$#', $v, $m) && checkdate((int)$m[1], (int)$m[2], (int)$m[3])) { return sprintf('%04d-%02d-%02d', $m[3], $m[1], $m[2]); }
    if (preg_match('#^(\d{4})-(\d{2})-(\d{2})#', $v, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1])) { return "$m[1]-$m[2]-$m[3]"; }
    return null;
}
