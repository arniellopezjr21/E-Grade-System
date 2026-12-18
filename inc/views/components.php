<?php
/** Mga component ng UI na paulit-ulit na ginagamit: banner, stat card, empty state, breadcrumb, badge at progress bar. */
declare(strict_types=1);

/**
 * Isang stat card. $tone: 'green' | 'blue' | 'pink' | 'slate' | 'yellow' | 'red'. Ibinabalik ang HTML (nalinis na).
 */
function stat_card(string $label, $value, string $tone = 'slate', string $icon = '', string $note = ''): string
{
    $tone = in_array($tone, ['green', 'blue', 'pink', 'slate', 'yellow', 'red'], true) ? $tone : 'slate';
    return '<div class="stat ' . $tone . '">' . ($icon !== '' ? icon($icon) : '') . '<b>' . h((string)$value) . '</b><span>' . h($label) . '</span>'
        . ($note !== '' ? '<small>' . h($note) . '</small>' : '') . '</div>';
}

/**
 * Banner sa itaas ng page. $actions: HTML ng (mga) button sa kanan (nalinis na ng tumatawag).
 * $stats: listahan ng stat_card(...) o ng [label, bilang, tone].
 */
function page_hero(string $title, string $subtitle = '', string $actions = '', array $stats = [], string $pill = '', bool $alt = false): void
{
    echo '<section class="hero' . ($alt ? ' alt' : '') . ' no-print"><div class="hero-top"><div>' . ($pill !== '' ? '<span class="pill">' . h($pill) . '</span>' : '') . '<h1>' . h($title) . '</h1>'
        . ($subtitle !== '' ? '<p>' . h($subtitle) . '</p>' : '') . '</div>' . ($actions !== '' ? '<div class="actions">' . $actions . '</div>' : '') . '</div>';
    if ($stats) {
        echo '<div class="stats">';
        foreach ($stats as $s) { echo is_array($s) ? stat_card((string)$s[0], $s[1], (string)($s[2] ?? 'slate'), (string)($s[3] ?? ''), (string)($s[4] ?? '')) : $s; }
        echo '</div>';
    }
    echo '</section>';
}

/** Dating pangalan ng page_hero(); pinanatili para sa mga lumang tawag. */
function hero(string $pill, string $title, string $sub = '', string $actions = '', array $stats = [], bool $alt = false): void
{
    page_hero($title, $sub, $actions, $stats, $pill, $alt);
}

/** Kahon kapag wala pang laman. $buttons: HTML ng mga button (nalinis na ng tumatawag): pangunahin muna, tapos pangalawa. */
function empty_state(string $icon, string $title, string $text = '', string $buttons = ''): void
{
    echo '<div class="empty-state">' . icon($icon) . '<h2>' . h($title) . '</h2>' . ($text !== '' ? '<p>' . h($text) . '</p>' : '')
        . ($buttons !== '' ? '<div class="actions">' . $buttons . '</div>' : '') . '</div>';
}

/** Breadcrumb: listahan ng [label, href o null]. Ang huli ang kasalukuyang page. Nilalaktawan ang blangkong label. */
function breadcrumb(array $items): void
{
    $items = array_values(array_filter($items, fn($i) => trim((string)($i[0] ?? '')) !== ''));
    if (!$items) { return; }
    echo '<nav class="crumbs no-print" aria-label="Kinaroroonan"><ol>';
    foreach ($items as $n => $i) {
        $last = $n === count($items) - 1;
        echo '<li>' . (!$last && !empty($i[1]) ? '<a href="' . h($i[1]) . '">' . h($i[0]) . '</a>' : '<span' . ($last ? ' aria-current="page"' : '') . '>' . h($i[0]) . '</span>') . '</li>';
    }
    echo '</ol></nav>';
}

/**
 * Status badge. Kusang pinipili ang kulay mula sa salita kapag walang $tone:
 * Promoted/Advancing/Passed = green, Conditional/Remedial = yellow, Retained/Failed = red, iba pa (hal. "Kulang pa") = gray.
 */
function status_badge(string $text, ?string $tone = null): string
{
    if ($tone === null) {
        $t = mb_strtolower($text);
        $tone = preg_match('/retain|failed|bagsak|did not meet/', $t) ? 'red'
            : (preg_match('/condition|remedia|remedial/', $t) ? 'yellow'
            : (preg_match('/promot|advanc|passed|pasado|outstanding|honors|kumpleto/', $t) ? 'green' : 'gray'));
    }
    return '<span class="badge ' . h($tone) . '">' . h($text) . '</span>';
}

/** Progress bar (0-100). */
function progress_bar(int $pct, string $label = ''): string
{
    $pct = max(0, min(100, $pct));
    return '<div class="progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . $pct . '"' . ($label !== '' ? ' aria-label="' . h($label) . '"' : '') . '>'
        . '<i style="width:' . $pct . '%" class="' . ($pct >= 100 ? 'full' : ($pct >= 50 ? 'mid' : 'low')) . '"></i></div>';
}
