<?php
/** Mga maliliit na helper: escaping, CSRF, flash, redirect, petsa. */
declare(strict_types=1);

function h($v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

/** Tawagin sa simula ng bawat POST handler. Humihinto kapag mali ang token. */
function require_post_csrf(): void
{
    if (!is_post()) {
        abort(405, 'POST lang ang tinatanggap dito.');
    }
    $sent = (string)($_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    if ($sent === '' || !hash_equals(csrf_token(), $sent)) {
        abort(419, 'Nag-expire ang form. Bumalik, i-refresh ang page, at subukan muli.');
    }
}

function abort(int $code, string $message): void
{
    http_response_code($code);
    if (function_exists('page_header') && !headers_sent()) {
        page_header('Hindi pinapayagan');
        echo '<div class="card"><h2>' . h($code === 404 ? 'Hindi makita' : 'Hindi pinapayagan') . '</h2><p>' . h($message)
            . '</p><p><a class="btn" href="index.php">Bumalik sa Dashboard</a></p></div>';
        page_footer();
    } else {
        echo h($message);
    }
    exit;
}

function flash(string $msg, string $type = 'ok'): void
{
    $_SESSION['flash'][] = [$type, $msg];
}

function take_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function post_str(string $key, int $max = 255): string
{
    $v = $_POST[$key] ?? '';
    return is_string($v) ? mb_substr(trim($v), 0, $max) : '';
}

function get_str(string $key, int $max = 100): string
{
    $v = $_GET[$key] ?? '';
    return is_string($v) ? mb_substr(trim($v), 0, $max) : '';
}

/** Wastong petsa (YYYY-MM-DD) o null. */
function valid_date(?string $s): ?string
{
    $s = trim((string)$s);
    if ($s === '') {
        return null;
    }
    foreach (['Y-m-d', 'm/d/Y', 'n/j/Y'] as $fmt) {
        $d = DateTimeImmutable::createFromFormat('!' . $fmt, $s);
        if ($d && $d->format($fmt) === $s) {
            return $d->format('Y-m-d');
        }
    }
    return null;
}

function fmt_date(?string $ymd, string $fmt = 'm/d/Y'): string
{
    return $ymd ? date($fmt, strtotime($ymd)) : '';
}

function valid_sy(string $sy): bool
{
    return (bool)preg_match('/^(\d{4})-(\d{4})$/', $sy, $m) && (int)$m[2] === (int)$m[1] + 1;
}

/** School year na umiiral ngayon (Hunyo ang simula). */
function default_sy(): string
{
    $y = (int)date('Y');
    if ((int)date('n') < 6) {
        $y--;
    }
    return $y . '-' . ($y + 1);
}

function sy_options(): array
{
    $y = (int)substr(default_sy(), 0, 4);
    $out = [];
    for ($i = $y + 1; $i >= $y - 4; $i--) {
        $out[] = $i . '-' . ($i + 1);
    }
    return $out;
}

/** Mga antas ng K-12: code => label. */
function grade_levels(): array
{
    $g = ['K' => 'Kindergarten'];
    for ($i = 1; $i <= 12; $i++) {
        $g[(string)$i] = 'Grade ' . $i;
    }
    return $g;
}

function grade_label(string $g): string
{
    return grade_levels()[$g] ?? $g;
}

function person_name(array $r, bool $withExt = true): string
{
    $n = $r['last_name'] . ', ' . $r['first_name'];
    if ($withExt && !empty($r['name_ext'])) {
        $n .= ' ' . $r['name_ext'];
    }
    if (!empty($r['middle_name'])) {
        $n .= ', ' . $r['middle_name'];
    }
    return $n;
}

function selected($a, $b): string
{
    return (string)$a === (string)$b ? ' selected' : '';
}

/** <option> list mula sa value => label. */
function options(array $opts, $current, bool $blank = false): string
{
    $out = $blank ? '<option value=""></option>' : '';
    foreach ($opts as $v => $label) {
        $out .= '<option value="' . h($v) . '"' . selected($v, $current) . '>' . h($label) . '</option>';
    }
    return $out;
}

/** Ipinapakita ang error sa ilalim ng field. */
function field_error(array $errors, string $key): string
{
    return isset($errors[$key]) ? '<div class="field-error">' . h($errors[$key]) . '</div>' : '';
}

function num2(?float $n): string
{
    return $n === null ? '' : number_format($n, 2, '.', '');
}

/** "Cruz, Ana R." (ayos sa SF7) -> "Ana R. Cruz" (ayos sa pirma). Kapag walang kuwit, ibinabalik nang buo. */
function name_from_listing(string $n): string
{
    $parts = array_map('trim', explode(',', $n, 2));
    if (count($parts) < 2 || $parts[1] === '') { return trim($n); }
    return trim(preg_replace('/\s+/', ' ', str_replace(',', ' ', $parts[1])) . ' ' . $parts[0]);
}

/** "Ana R. Cruz" -> "Cruz, Ana R."; ang huling salita ang itinuturing na apelyido (Jr., Sr., III ay isinasama sa apelyido). */
function name_to_listing(string $n): string
{
    $n = trim(preg_replace('/\s+/', ' ', $n));
    if ($n === '' || strpos($n, ',') !== false) { return $n; }
    $w = explode(' ', $n);
    if (count($w) < 2) { return $n; }
    $last = array_pop($w);
    if (preg_match('/^(jr\.?|sr\.?|ii|iii|iv)$/i', $last) && count($w) >= 2) { $last = array_pop($w) . ' ' . $last; }
    // Mga apelyidong may panlapi: Dela Cruz, De Leon, Del Rosario, Delos Santos, San Jose, Sta. Maria
    while (count($w) >= 2 && preg_match('/^(de|del|dela|delos|la|los|san|santa|sta\.?|sto\.?)$/i', end($w))) { $last = array_pop($w) . ' ' . $last; }
    return $last . ', ' . implode(' ', $w);
}

/** <datalist> ng mga mungkahing pangalan. Bawat item: ['value' => ..., 'label' => ..., 'data' => ['k' => 'v']]. */
function name_datalist(string $id, array $items): string
{
    $out = '<datalist id="' . h($id) . '">';
    foreach ($items as $it) {
        $out .= '<option value="' . h($it['value']) . '"' . (isset($it['label']) ? ' label="' . h($it['label']) . '"' : '');
        foreach ($it['data'] ?? [] as $k => $v) { $out .= ' data-' . h($k) . '="' . h((string)$v) . '"'; }
        $out .= '>';
    }
    return $out . '</datalist>';
}

