<?php
$subtitle = 'Bilan mensuel, résultat et prévision'; $period_picker = true; $per = period();
$months = months_back(12, $per['m']);
$data = [];
foreach ($months as $m) {
    $vol = (int) sval("SELECT COALESCE(SUM(amount),0) FROM bookings WHERE status IN " . PAID . " AND paid_at LIKE ?", [$m . '%']);
    $com = (int) sval("SELECT COALESCE(SUM(commission),0) FROM bookings WHERE status IN " . PAID . " AND paid_at LIKE ?", [$m . '%']);
    $fra = frais_month($m);
    $abo = (int) sval("SELECT COALESCE(SUM(amount),0) FROM transactions WHERE type = 'ABONNEMENT' AND created_at LIKE ?", [$m . '%']);
    $rem = (int) sval("SELECT COALESCE(SUM(amount),0) FROM transactions WHERE type = 'REMBOURSEMENT' AND created_at LIKE ?", [$m . '%']);
    $dep = can('expenses') ? (int) fval("SELECT COALESCE(SUM(amount),0) FROM fin_expenses WHERE status = 'VALIDEE' AND spent_on LIKE ?", [$m . '%']) : 0;
    $data[$m] = ['vol' => $vol, 'com' => $com, 'fra' => $fra, 'abo' => $abo, 'rem' => $rem, 'dep' => $dep, 'res' => $com + $fra + $abo - $dep];
}
if (isset($_GET['csv'])) {
    audit('export.rapport', $per['m']);
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="rapport-' . $per['m'] . '.csv"');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); fputcsv($o, ['Mois', 'Volume', 'Commissions', 'Frais de gestion', 'Abonnements', 'Remboursements', 'Dépenses', 'Résultat'], ';');
    foreach ($data as $m => $d) fputcsv($o, [$m, $d['vol'], $d['com'], $d['fra'], $d['abo'], $d['rem'], $d['dep'], $d['res']], ';');
    exit;
}
// Prévision simple : moyenne des 3 derniers mois × croissance moyenne observée (bornée à ±25 % / mois).
$v = array_values(array_column($data, 'vol')); $c = array_values(array_column($data, 'com'));
$last3 = array_slice($v, -3); $avg = array_sum($last3) / max(1, count($last3));
$g = [];
for ($i = 1; $i < count($v); $i++) if ($v[$i - 1] > 0) $g[] = $v[$i] / $v[$i - 1] - 1;
$growth = $g ? max(-.25, min(.25, array_sum(array_slice($g, -4)) / count(array_slice($g, -4)))) : 0;
$rate = array_sum($v) > 0 ? array_sum($c) / array_sum($v) : 0;
$fc = []; $cur = $avg; $mm = $per['m'];
for ($i = 1; $i <= 3; $i++) { $cur *= (1 + $growth); $mm = date('Y-m', strtotime($mm . '-01 +1 month')); $fc[$mm] = ['vol' => (int) round($cur), 'com' => (int) round($cur * $rate)]; }
ob_start(); ?>
<p class="ro">Prévision indicative, fondée sur les 3 derniers mois et la croissance observée (<?= round($growth * 100, 1) ?> % / mois). Elle ne remplace pas un avis comptable.</p>
<section class="card sc"><div class="filters"><a class="btn s o" href="<?= e(qs(['csv' => 1])) ?>">Exporter (CSV)</a></div><table class="tbl"><thead><tr><th>Mois</th><th class="n">Volume</th><th class="n">Commissions</th><th class="n">Frais de gestion</th><th class="n">Abonnements</th><th class="n">Remboursements</th><?php if (can('expenses')): ?><th class="n">Dépenses</th><th class="n">Résultat</th><?php endif ?></tr></thead><tbody>
<?php foreach (array_reverse($data, true) as $m => $d): ?><tr><td><?= e(month_short($m) . ' ' . substr($m, 0, 4)) ?></td><td class="n"><?= money($d['vol']) ?></td><td class="n"><?= money($d['com']) ?></td><td class="n"><?= money($d['fra']) ?></td><td class="n"><?= money($d['abo']) ?></td><td class="n"><?= money($d['rem']) ?></td><?php if (can('expenses')): ?><td class="n"><?= money($d['dep']) ?></td><td class="n"><b><?= money($d['res']) ?></b></td><?php endif ?></tr><?php endforeach ?></tbody></table></section>
<section class="card sc"><h2>Prévision – 3 prochains mois</h2><table class="tbl"><thead><tr><th>Mois</th><th class="n">Volume prévu</th><th class="n">Commissions prévues</th></tr></thead><tbody>
<?php foreach ($fc as $m => $d): ?><tr><td><?= e(month_short($m) . ' ' . substr($m, 0, 4)) ?></td><td class="n"><?= money($d['vol']) ?></td><td class="n"><?= money($d['com']) ?></td></tr><?php endforeach ?></tbody></table></section>
<?php finish('Rapports & prévisions');
