<?php
/** Karaniwang header, menu at footer ng bawat page. */
declare(strict_types=1);

require_once __DIR__ . '/views/components.php';
require_once __DIR__ . '/branding.php';

/** Maliit na outline icon (sariling guhit, 24x24). */
function icon(string $name): string
{
    static $paths = [
        'home' => '<path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/><path d="M10 20v-6h4v6"/>',
        'book' => '<path d="M4 5a2 2 0 0 1 2-2h13v16H6a2 2 0 0 0-2 2z"/><path d="M4 19V5"/><path d="M9 8h6"/>',
        'users' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.5-3.5 3-5.5 6.5-5.5s6 2 6.5 5.5"/><path d="M16 4.8a3.5 3.5 0 0 1 0 6.4"/><path d="M18.5 14.8c1.7.8 2.7 2.5 3 5.2"/>',
        'file' => '<path d="M6 3h8l4 4v14H6z"/><path d="M14 3v4h4"/><path d="M9 12h6M9 16h6"/>',
        'grid' => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
        'id' => '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="11" r="2"/><path d="M6 16c.5-1.5 1.5-2 3-2s2.5.5 3 2"/><path d="M15 10h3M15 14h3"/>',
        'building' => '<path d="M4 21V5l8-2v18"/><path d="M12 9h8v12"/><path d="M2 21h20"/><path d="M7 8h2M7 12h2M7 16h2M15 13h2M15 17h2"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c.7-4 3.5-6 8-6s7.3 2 8 6"/>',
        'chart' => '<path d="M4 20V4"/><path d="M4 20h16"/><path d="M8 16v-5M12 16V8M16 16v-8"/>',
        'trash' => '<path d="M4 7h16"/><path d="M9 7V4h6v3"/><path d="M6 7l1 13h10l1-13"/><path d="M10 11v6M14 11v6"/>',
        'db' => '<ellipse cx="12" cy="6" rx="8" ry="3"/><path d="M4 6v6c0 1.7 3.6 3 8 3s8-1.3 8-3V6"/><path d="M4 12v6c0 1.7 3.6 3 8 3s8-1.3 8-3v-6"/>',
        'key' => '<circle cx="8" cy="15" r="4"/><path d="M11 12l9-9"/><path d="M16 7l3 3"/>',
        'logout' => '<path d="M10 4H5v16h5"/><path d="M14 8l4 4-4 4"/><path d="M18 12H9"/>',
        'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'x' => '<path d="M6 6l12 12M18 6L6 18"/>',
        'more' => '<circle cx="5" cy="12" r="1.5"/><circle cx="12" cy="12" r="1.5"/><circle cx="19" cy="12" r="1.5"/>',
        'help' => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.7.4-1 1-1 1.7"/><path d="M12 17h.01"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'lock' => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
        'unlock' => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 7.5-2"/>',
        'print' => '<path d="M7 9V3h10v6"/><rect x="4" y="9" width="16" height="8" rx="2"/><path d="M7 14h10v7H7z"/>',
        'upload' => '<path d="M12 16V4"/><path d="M7 9l5-5 5 5"/><path d="M4 20h16"/>',
        'download' => '<path d="M12 4v12"/><path d="M7 11l5 5 5-5"/><path d="M4 20h16"/>',
        'inbox' => '<path d="M3 13l3-8h12l3 8v6H3z"/><path d="M3 13h5l1 3h6l1-3h5"/>',
        'arrow' => '<path d="M5 12h14"/><path d="M13 6l6 6-6 6"/>',
        'edit' => '<path d="M4 20h4l10-10-4-4L4 16z"/><path d="M13 7l4 4"/>',
        'check' => '<path d="M5 12l5 5 9-10"/>',
        'search' => '<circle cx="11" cy="11" r="6.5"/><path d="M16 16l5 5"/>',
        'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M2 12h2M20 12h2M5 5l1.5 1.5M17.5 17.5L19 19M5 19l1.5-1.5M17.5 6.5L19 5"/>',
        'moon' => '<path d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5z"/>',
        'sliders' => '<path d="M4 6h10M18 6h2M4 12h2M10 12h10M4 18h12M20 18h0"/><circle cx="16" cy="6" r="2"/><circle cx="8" cy="12" r="2"/><circle cx="18" cy="18" r="2"/>',
        'calendar' => '<rect x="4" y="5" width="16" height="16" rx="2"/><path d="M4 10h16M8 3v4M16 3v4"/>',
        'alert' => '<path d="M12 3l9.5 17h-19z"/><path d="M12 10v4M12 17h.01"/>',
        'star' => '<path d="M12 3l2.7 5.6 6.1.8-4.5 4.3 1.1 6.1L12 16.9 6.6 19.8l1.1-6.1L3.2 9.4l6.1-.8z"/>',
        'shield' => '<path d="M12 3l8 3v6c0 4.5-3.2 7.8-8 9-4.8-1.2-8-4.5-8-9V6z"/><path d="M9 12l2 2 4-4"/>',
        'clipboard' => '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4h6v3H9z"/><path d="M9 12h6M9 16h4"/>',
    ];
    return '<svg class="ic" viewBox="0 0 24 24" aria-hidden="true">' . ($paths[$name] ?? $paths['grid']) . '</svg>';
}

/** Mga item ng menu: [pangunahin, mga tool]. Bawat isa: href => [label, icon]. */
function nav_items(?array $u): array
{
    $main = [];
    $tools = [];
    if ($u) {
        $main['index.php'] = ['Dashboard', 'home'];
        $main['classes.php'] = ['Mga Klase', 'book'];
        if (user_has_k12($u)) {
            $main['advisory.php'] = [is_admin($u) || is_school_head($u) ? 'Mga Advisory' : 'Aking Advisory', 'users'];
            $main['school_forms.php'] = ['School Forms', 'file'];
        }
        if (is_admin($u) || (is_school_head($u) && user_has_k12($u))) {
            if (is_file(dirname(__DIR__) . '/consolidator.php')) { $main['consolidator.php'] = ['Consolidator', 'chart']; }
            $tools['sections.php'] = ['Mga Section', 'grid'];
            $tools['personnel.php'] = ['Personnel', 'id'];
        }
        if (is_admin($u)) {
            $tools['schools.php'] = ['Mga Paaralan', 'building'];
            $tools['users.php'] = ['Mga User', 'user'];
        }
        if (is_file(dirname(__DIR__) . '/recycle.php') && (is_admin($u) || is_school_head($u) || user_has_k12($u))) { $tools['recycle.php'] = ['Recycle Bin', 'trash']; }
        if (is_admin($u)) { $tools['rules.php'] = ['Mga Patakaran', 'sliders']; $tools['backup.php'] = ['Backup', 'download']; $tools['migrate.php'] = ['Database', 'db']; }
    }
    return [$main, $tools];
}

/**
 * $opts['print'] = 'A4 landscape' | 'A4 portrait' | 'legal landscape' : para sa mga form na ipi-print.
 * $opts['wide']  = true : gamitin ang buong lapad ng screen.
 */
function page_header(string $title, array $opts = []): void
{
    $u = current_user();
    $self = basename($_SERVER['SCRIPT_NAME'] ?? '');
    [$main, $tools] = nav_items($u);
    $groups = [
        'advisory.php' => '/^(advisory|student|section_)/', 'school_forms.php' => '/^(school_forms|sf\d)/',
        'classes.php' => '/^class/',
    ];
    $isOn = fn(string $href) => $self === $href || (isset($groups[$href]) && preg_match($groups[$href], $self));
    $link = function (string $href, array $it) use ($isOn): string {
        return '<a href="' . h($href) . '"' . ($isOn($href) ? ' class="on" aria-current="page"' : '') . '>' . icon($it[1]) . '<span>' . h($it[0]) . '</span></a>';
    };
    echo '<!doctype html><html lang="fil"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . h($title) . ' · ' . h(APP_NAME) . '</title>';
    echo '<meta name="theme-color" content="#1447e6"><link rel="manifest" href="manifest.json">';
    echo '<link rel="icon" href="assets/icons/icon.svg" type="image/svg+xml"><link rel="icon" href="assets/icons/favicon-32.png" sizes="32x32" type="image/png"><link rel="apple-touch-icon" href="assets/icons/apple-touch-icon.png">';
    // Tema: inilalagay bago mag-render para walang kisap. 'light' | 'dark'; kapag wala, sumusunod sa device.
    echo '<script>try{var t=localStorage.getItem("egrade-theme");if(t==="dark"||t==="light"){document.documentElement.setAttribute("data-theme",t);}}catch(e){}</script>';
    echo '<link rel="stylesheet" href="assets/style.css?v=' . h(APP_VERSION) . '">';
    if (!empty($opts['print'])) {
        echo '<style>@page { size: ' . h($opts['print']) . '; margin: ' . h($opts['margin'] ?? '8mm') . '; }</style>';
    }
    echo '</head><body class="' . (!empty($opts['print']) ? 'has-sheet' : '') . '">';
    echo '<header class="topbar no-print"><div class="topbar-in">';
    echo '<a class="brand" href="index.php"><span class="brand-mark">EG</span><span>E-Grade System</span></a>';
    if ($u) {
        echo '<nav id="mainnav" class="mainnav" aria-label="Pangunahing menu">';
        foreach ($main + $tools as $href => $it) { echo $link($href, $it); }
        echo '<div class="nav-more"><button type="button" aria-haspopup="true" aria-expanded="false">' . icon('more') . '<span>More</span></button><div class="more-menu"></div></div>';
        echo '</nav>';
        echo '<form class="nav-search" method="get" action="search.php" role="search">' . icon('search') . '<input type="search" name="q" maxlength="60" placeholder="Maghanap..." aria-label="Maghanap ng learner, section o klase"' . ($self === 'search.php' ? ' value="' . h(get_str('q', 60)) . '"' : '') . '></form>';
        echo '<div class="nav-tools"><span class="who" title="' . h($u['full_name']) . '">' . h($u['full_name']) . '</span>';
        echo '<button type="button" class="theme-toggle" title="Palitan ang tema (maliwanag / madilim)" aria-label="Palitan ang tema">' . str_replace('class="ic"', 'class="ic ic-moon"', icon('moon')) . str_replace('class="ic"', 'class="ic ic-sun"', icon('sun')) . '</button>';
        echo '<a href="password.php"' . ($self === 'password.php' ? ' class="on"' : '') . ' title="Palitan ang password">' . icon('key') . '<span>Password</span></a>';
        echo '<form method="post" action="logout.php" class="inline">' . csrf_field() . '<button title="Mag-logout">' . icon('logout') . '<span>Mag-logout</span></button></form></div>';
        echo '<a class="nav-search-link" href="search.php" aria-label="Maghanap">' . icon('search') . '</a>';
        echo '<button class="nav-toggle" type="button" aria-controls="drawer" aria-expanded="false" aria-label="Buksan ang menu">' . icon('menu') . '</button>';
    }
    echo '</div></header>';
    if ($u) {
        echo '<div class="drawer-backdrop no-print" data-drawer-close></div><aside id="drawer" class="drawer no-print" aria-label="Menu">';
        echo '<div class="drawer-head"><div><strong>' . h($u['full_name']) . '</strong><span>' . h($u['username'] ?? '') . '</span></div><button type="button" data-drawer-close aria-label="Isara ang menu">' . icon('x') . '</button></div>';
        // Mga grupo ng drawer: PANGUNAHIN, SCHOOL FORMS, DATOS AT KALIGTASAN
        $all = $main + $tools;
        $groupsOf = [
            'PANGUNAHIN' => ['index.php', 'classes.php', 'advisory.php', 'consolidator.php'],
            'SCHOOL FORMS' => ['school_forms.php', 'sections.php', 'personnel.php'],
            'DATOS AT KALIGTASAN' => ['schools.php', 'users.php', 'rules.php', 'recycle.php', 'backup.php', 'migrate.php'],
        ];
        echo '<div class="drawer-body"><form class="drawer-search" method="get" action="search.php" role="search"><input type="search" name="q" maxlength="60" placeholder="Maghanap ng learner, section, klase" aria-label="Maghanap"></form>';
        $done = [];
        foreach ($groupsOf as $gname => $hrefs) {
            $items = array_intersect_key($all, array_flip($hrefs));
            if (!$items) { continue; }
            echo '<h4>' . h($gname) . '</h4>';
            foreach ($hrefs as $href) { if (isset($items[$href])) { echo $link($href, $items[$href]); $done[$href] = 1; } }
        }
        foreach (array_diff_key($all, $done) as $href => $it) { echo $link($href, $it); }
        echo '<h4>ACCOUNT</h4><a href="password.php">' . icon('key') . '<span>Palitan ang password</span></a>';
        echo '<button type="button" class="theme-toggle">' . str_replace('class="ic"', 'class="ic ic-moon"', icon('moon')) . str_replace('class="ic"', 'class="ic ic-sun"', icon('sun')) . '<span>Palitan ang tema</span></button>';
        echo '<form method="post" action="logout.php">' . csrf_field() . '<button class="danger">' . icon('logout') . '<span>Mag-logout</span></button></form>';
        echo '</div></aside>';
    }
    echo '<main class="' . (!empty($opts['wide']) || !empty($opts['print']) ? 'wide' : '') . '">';
    foreach (take_flashes() as [$type, $msg]) {
        echo '<div class="flash flash-' . h($type) . ' no-print" role="status">' . h($msg) . '</div>';
    }
}

function page_footer(): void
{
    $in = current_user();
    echo '</main><footer class="foot no-print">' . h(APP_NAME) . ' · v' . h(APP_VERSION) . ($in ? ' · <a href="whatsnew.php">Ano ang bago</a>' : '') . '</footer>';
    // "Ano ang bago": ipinapakita nang isang beses kada bersyon sa device na ito (tinatandaan ng app.js sa localStorage)
    if ($in && basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'whatsnew.php') {
        $log = require __DIR__ . '/changelog.php';
        if (isset($log[APP_VERSION])) {
            echo '<aside id="whatsnew" class="whatsnew no-print" data-version="' . h(APP_VERSION) . '" hidden role="status"><div>' . icon('star') . '<div><strong>Ano ang bago sa v' . h(APP_VERSION) . '</strong><span>' . h($log[APP_VERSION]['items'][0]) . '</span></div></div>'
                . '<div class="actions"><a class="btn btn-sm" href="whatsnew.php">Tingnan lahat</a><button type="button" class="btn btn-light btn-sm" data-whatsnew-close>Isara</button></div></aside>';
        }
    }
    if (current_user() && is_file(dirname(__DIR__) . '/help.php')) {
        echo '<a class="help-fab no-print" href="help.php" title="Tulong" aria-label="Tulong">' . icon('help') . '</a>';
    }
    echo '<script src="assets/app.js?v=' . h(APP_VERSION) . '"></script></body></html>';
}

/** Mga tab (mga link sa magkakaugnay na page). $tabs: href => label. */
function tabs(array $tabs, string $current): void
{
    echo '<nav class="tabs no-print">';
    foreach ($tabs as $href => $label) {
        echo '<a href="' . h($href) . '"' . ($href === $current ? ' class="on" aria-current="page"' : '') . '>' . h($label) . '</a>';
    }
    echo '</nav>';
}
