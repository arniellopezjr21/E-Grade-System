<?php
/** Recycle Bin: mga binurang class record, learner at section. SuperAdmin: lahat; School Head: sa paaralan niya; teacher: mga siya ang nagbura. */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/sf.php';
require __DIR__ . '/inc/trash.php';
$u = require_login();
if (!table_exists('recycle_bin')) { abort(503, 'Kailangan munang i-upgrade ang database (SuperAdmin: I-upgrade ang Database).'); }

/** Ang laman na ito ba ay sakop ng user? Sinusuri sa bawat aksyon. */
$mine = function (array $b) use ($u): bool {
    if (is_admin($u)) { return true; }
    if (is_school_head($u)) { return $b['school_id'] !== null && (int)$b['school_id'] === (int)$u['school_id']; }
    return (int)$b['deleted_by'] === (int)$u['id'] && (int)$b['school_id'] === (int)$u['school_id'];
};

if (is_post()) {
    require_post_csrf();
    $bin = q('SELECT * FROM recycle_bin WHERE id = ?', [(int)($_POST['bin_id'] ?? 0)])->fetch();
    if (!$bin) { abort(404, 'Wala na ito sa Recycle Bin.'); }
    if (!$mine($bin)) { abort(403, 'Hindi mo sakop ang laman na ito.'); }
    if (post_str('action') === 'restore') {
        $r = trash_restore($bin);
        if (is_string($r)) { flash($r, 'err'); }
        else { flash('Naibalik: ' . $bin['label'] . ' (' . $r[0] . ' na hanay' . ($r[1] ? ', ' . $r[1] . ' ang nilaktawan dahil mayroon na o wala na ang pinagkakabitan' : '') . ').'); }
    } elseif (post_str('action') === 'purge') {
        if (!is_admin($u) && !is_school_head($u)) { abort(403, 'SuperAdmin o School Head lang ang makakapagbura nang tuluyan.'); }
        q('DELETE FROM recycle_bin WHERE id = ?', [$bin['id']]);
        flash('Tuluyan nang binura: ' . $bin['label']);
    }
    redirect('recycle.php');
}

$sql = 'SELECT r.id, r.school_id, r.kind, r.label, r.deleted_by, r.deleted_by_name, r.deleted_at, LENGTH(r.payload) AS bytes, s.name AS school_name FROM recycle_bin r LEFT JOIN schools s ON s.id = r.school_id';
if (is_admin($u)) { $rows = q($sql . ' ORDER BY r.id DESC LIMIT 300')->fetchAll(); }
elseif (is_school_head($u)) { $rows = q($sql . ' WHERE r.school_id = ? ORDER BY r.id DESC LIMIT 300', [$u['school_id']])->fetchAll(); }
else { $rows = q($sql . ' WHERE r.deleted_by = ? AND r.school_id = ? ORDER BY r.id DESC LIMIT 300', [$u['id'], $u['school_id']])->fetchAll(); }
$kinds = ['class' => ['Class record', 'tag-gold'], 'learner' => ['Learner ng klase', 'tag-ok'], 'enrolment' => ['Learner ng section', 'tag-ok'], 'section' => ['Section', 'tag-warn']];

page_header('Recycle Bin');
hero('Kaligtasan ng datos', 'Recycle Bin', 'Dito napupunta ang mga binurang class record, learner at section. Puwedeng ibalik anumang oras; walang napapatungan sa pagbabalik.',
    is_admin($u) ? '<a class="btn btn-hero" href="backup.php">' . icon('db') . 'Backup ng database</a>' : '', [['Nasa Recycle Bin', count($rows), 'slate']]);
if (!$rows) {
    empty_state('Walang laman ang Recycle Bin', 'Kapag may binura kang class record, learner o section, dito ito mapupunta.', '', 'trash');
} else {
    echo '<div class="table-wrap"><table><tr><th>Binura</th><th>Uri</th>' . (is_admin($u) ? '<th>Paaralan</th>' : '') . '<th>Binura ni</th><th>Kailan</th><th></th></tr>';
    foreach ($rows as $r) {
        [$kl, $kc] = $kinds[$r['kind']] ?? [$r['kind'], 'tag-ok'];
        echo '<tr><td><strong>' . h($r['label']) . '</strong></td><td><span class="tag ' . $kc . '">' . h($kl) . '</span></td>' . (is_admin($u) ? '<td>' . h($r['school_name'] ?? '') . '</td>' : '')
            . '<td>' . h($r['deleted_by_name']) . '</td><td>' . h(date('m/d/Y g:i A', strtotime($r['deleted_at']))) . '</td><td class="actions" style="white-space:nowrap">'
            . '<form method="post" class="inline">' . csrf_field() . '<input type="hidden" name="bin_id" value="' . (int)$r['id'] . '"><button class="btn btn-green btn-sm" name="action" value="restore">' . icon('arrow') . ' Ibalik</button></form>';
        if (is_admin($u) || is_school_head($u)) {
            echo ' <form method="post" class="inline" data-confirm="Burahin nang tuluyan? Hindi na ito maibabalik.">' . csrf_field() . '<input type="hidden" name="bin_id" value="' . (int)$r['id'] . '"><input type="hidden" name="action" value="purge"><button class="btn btn-danger btn-sm">' . icon('trash') . ' Burahin nang tuluyan</button></form>';
        }
        echo '</td></tr>';
    }
    echo '</table></div>';
}
page_footer();
