<?php
$subtitle = 'Encaissements des clients (séquestre jusqu’à validation)'; $period_picker = true; $per = period();
$r = [$per['from'], $per['to']];
$rows = sall("SELECT payment_method, COUNT(*) n, COALESCE(SUM(total),0) t FROM bookings WHERE status IN " . PAID . " AND paid_at BETWEEN ? AND ? GROUP BY payment_method ORDER BY t DESC", $r);
$escrow = (int) sval("SELECT COALESCE(SUM(total),0) FROM bookings WHERE status IN ('BLOQUE','EN_LITIGE')");
$list = sall("SELECT b.ref, b.paid_at, b.total, b.payment_method, b.payment_ref, b.status FROM bookings b WHERE b.status IN " . PAID . " AND b.paid_at BETWEEN ? AND ? ORDER BY b.paid_at DESC LIMIT 100", $r);
$sumT = array_sum(array_column($rows, 't'));
ob_start(); ?>
<div class="kpis"><div class="kpi k2"><div><strong>Encaissé sur la période</strong><b><?= money($sumT) ?></b></div></div>
<div class="kpi k3"><div><strong>En séquestre (toutes périodes)</strong><small>Payé, pas encore validé</small><b><?= money($escrow) ?></b></div></div></div>
<section class="card sc"><h2>Par moyen de paiement</h2><table class="tbl"><thead><tr><th>Moyen</th><th class="n">Paiements</th><th class="n">Montant</th></tr></thead><tbody>
<?php foreach ($rows as $x): ?><tr><td><?= e($x['payment_method'] ?: '—') ?></td><td class="n"><?= $x['n'] ?></td><td class="n"><?= money($x['t']) ?></td></tr><?php endforeach; if (!$rows): ?><tr><td colspan="3" class="muted">Aucun paiement.</td></tr><?php endif ?></tbody></table></section>
<section class="card sc"><h2>Derniers paiements</h2><table class="tbl"><thead><tr><th>Réf.</th><th>Date</th><th>Moyen</th><th>Référence paiement</th><th>Statut</th><th class="n">Montant</th></tr></thead><tbody>
<?php foreach ($list as $x): ?><tr><td><b><?= e($x['ref']) ?></b></td><td><?= e(substr((string) $x['paid_at'], 0, 16)) ?></td><td><?= e($x['payment_method']) ?></td><td><?= e($x['payment_ref']) ?></td><td><span class="tag t-<?= e($x['status']) ?>"><?= e(STATUTS[$x['status']] ?? $x['status']) ?></span></td><td class="n"><?= money($x['total']) ?></td></tr><?php endforeach ?></tbody></table></section>
<?php finish('Paiements');
