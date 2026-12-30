<?php
$subtitle = 'Toutes les écritures : encaissements, commissions, reversements, remboursements'; $period_picker = true; $per = period();
$ty = (string) ($_GET['t'] ?? '');
$w = 't.created_at BETWEEN ? AND ?'; $p = [$per['from'], $per['to']];
if (isset(TYPES[$ty])) { $w .= ' AND t.type = ?'; $p[] = $ty; }
if (isset($_GET['csv'])) {
    audit('export.grand_livre', $per['m'] . ' ' . $ty);
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="grand-livre-' . $per['m'] . '.csv"');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); fputcsv($o, ['Date', 'Type', 'Réservation', 'Prestataire', 'Moyen', 'Statut', 'Référence', 'Montant'], ';');
    foreach (sall("SELECT t.*, b.ref AS bref, pr.name AS pname FROM transactions t LEFT JOIN bookings b ON b.id = t.booking_id LEFT JOIN providers pr ON pr.id = t.provider_id WHERE $w ORDER BY t.id", $p) as $r)
        fputcsv($o, array_map('csv_cell', [$r['created_at'], $r['type'], $r['bref'], $r['pname'], $r['method'], $r['status'], $r['reference'], $r['amount']]), ';');
    exit;
}
$sums = sall("SELECT t.type, COALESCE(SUM(t.amount),0) s FROM transactions t WHERE t.created_at BETWEEN ? AND ? GROUP BY t.type", [$per['from'], $per['to']]);
$S = array_column($sums, 's', 'type');
$total = (int) sval("SELECT COUNT(*) FROM transactions t WHERE $w", $p);
[$pg, $pages, $o, $n] = pager($total);
$rows = sall("SELECT t.*, b.ref AS bref, pr.name AS pname FROM transactions t LEFT JOIN bookings b ON b.id = t.booking_id LEFT JOIN providers pr ON pr.id = t.provider_id WHERE $w ORDER BY t.id DESC LIMIT $n OFFSET $o", $p);
ob_start(); ?>
<div class="kpis"><?php foreach (['ENCAISSEMENT' => 'k1', 'COMMISSION' => 'k2', 'FRAIS_GESTION' => 'k2', 'REVERSEMENT' => 'k3', 'REMBOURSEMENT' => 'k4'] as $t => $c): ?><div class="kpi <?= $c ?>"><div><strong><?= e(TYPES[$t]) ?>s</strong><b><?= money($S[$t] ?? 0) ?></b></div></div><?php endforeach ?></div>
<form class="filters" method="get"><input type="hidden" name="m" value="<?= e($per['m']) ?>"><label>Type<select name="t"><option value="">Tous</option><?php foreach (TYPES as $k => $v): ?><option value="<?= $k ?>" <?= $k === $ty ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach ?></select></label><button class="btn s">Filtrer</button> <a class="btn s o" href="<?= e(qs(['csv' => 1])) ?>">Exporter (CSV)</a></form>
<section class="card sc"><table class="tbl"><thead><tr><th>Date</th><th>Type</th><th>Réservation</th><th>Prestataire</th><th>Moyen</th><th>Statut</th><th class="n">Montant</th></tr></thead><tbody>
<?php foreach ($rows as $x): ?><tr><td><?= e(substr((string) $x['created_at'], 0, 16)) ?></td><td><?= e(TYPES[$x['type']] ?? $x['type']) ?></td><td><?= e($x['bref']) ?></td><td><?= e($x['pname']) ?></td><td><?= e($x['method']) ?></td><td><span class="tag t-<?= e($x['status']) ?>"><?= e($x['status']) ?></span></td><td class="n"><?= money($x['amount']) ?></td></tr><?php endforeach; if (!$rows): ?><tr><td colspan="7" class="muted">Aucune écriture.</td></tr><?php endif ?></tbody></table>
<div class="pg"><?= $total ?> écriture(s) · page <?= $pg ?>/<?= $pages ?> <?php if ($pg > 1): ?><a class="btn s o" href="<?= e(qs(['p' => $pg - 1])) ?>">←</a><?php endif; if ($pg < $pages): ?><a class="btn s o" href="<?= e(qs(['p' => $pg + 1])) ?>">→</a><?php endif ?></div></section>
<?php finish('Grand livre');
