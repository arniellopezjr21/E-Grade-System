<?php
/** Karaniwang header, menu at footer ng bawat page. */
declare(strict_types=1);

/**
 * $opts['print'] = 'A4 landscape' | 'A4 portrait' | 'legal landscape' : para sa mga form na ipi-print.
 * $opts['wide']  = true : gamitin ang buong lapad ng screen.
 */
function page_header(string $title, array $opts = []): void
{
    $u = current_user();
    $self = basename($_SERVER['SCRIPT_NAME'] ?? '');
    $nav = [];
    if ($u) {
        $nav['index.php'] = 'Dashboard';
        $nav['classes.php'] = 'Mga Klase';
        if (user_has_k12($u)) {
            $nav['advisory.php'] = is_admin($u) || is_school_head($u) ? 'Mga Advisory' : 'Aking Advisory';
            $nav['school_forms.php'] = 'School Forms';
        }
        if (is_admin($u) || (is_school_head($u) && user_has_k12($u))) {
            $nav['sections.php'] = 'Mga Section';
            $nav['personnel.php'] = 'Personnel';
        }
        if (is_admin($u)) {
            $nav['schools.php'] = 'Mga Paaralan';
            $nav['users.php'] = 'Mga User';
        }
    }
    $groups = [
        'advisory.php' => '/^(advisory|student)/', 'school_forms.php' => '/^(school_forms|sf\d)/',
        'classes.php' => '/^class/',
    ];
    echo '<!doctype html><html lang="fil"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . h($title) . ' · ' . h(APP_NAME) . '</title>';
    echo '<link rel="stylesheet" href="assets/style.css?v=6">';
    if (!empty($opts['print'])) {
        echo '<style>@page { size: ' . h($opts['print']) . '; margin: ' . h($opts['margin'] ?? '8mm') . '; }</style>';
    }
    echo '</head><body class="' . (!empty($opts['print']) ? 'has-sheet' : '') . '">';
    echo '<header class="topbar no-print' . ($u && count($nav) > 5 ? ' nav-many' : '') . '"><div class="topbar-in">';
    echo '<a class="brand" href="index.php"><span class="brand-mark">EG</span><span>E-Grade System</span></a>';
    if ($u) {
        echo '<button class="nav-toggle" type="button" aria-expanded="false" aria-controls="mainnav">Menu</button>';
        echo '<nav id="mainnav" class="mainnav">';
        foreach ($nav as $href => $label) {
            $on = $self === $href || (isset($groups[$href]) && preg_match($groups[$href], $self));
            echo '<a href="' . h($href) . '"' . ($on ? ' class="on" aria-current="page"' : '') . '>' . h($label) . '</a>';
        }
        echo '<span class="nav-user"><span class="who" title="' . h($u['full_name']) . '">' . h($u['full_name']) . '</span> <a href="password.php">Password</a> ';
        echo '<form method="post" action="logout.php" class="inline">' . csrf_field() . '<button class="linklike">Mag-logout</button></form></span>';
        echo '</nav>';
    }
    echo '</div></header>';
    echo '<main class="' . (!empty($opts['wide']) || !empty($opts['print']) ? 'wide' : '') . '">';
    foreach (take_flashes() as [$type, $msg]) {
        echo '<div class="flash flash-' . h($type) . ' no-print" role="status">' . h($msg) . '</div>';
    }
}

function page_footer(): void
{
    echo '</main><footer class="foot no-print">' . h(APP_NAME) . ' · v' . h(APP_VERSION) . '</footer>';
    echo '<script src="assets/app.js?v=4"></script></body></html>';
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
