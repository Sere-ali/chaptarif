<?php
$subtitle = 'Option payante Ménage & Pressing'; $period_picker = true; $per = period();
$pct = (string) (sval("SELECT value FROM settings WHERE key = 'garantie_dommage_pct'") ?? '6.72');
$rows = sall("SELECT b.ref, b.paid_at, b.universe, b.amount, b.details, b.status FROM bookings b WHERE b.universe IN ('menage','pressing') AND b.status IN " . PAID . " AND b.paid_at BETWEEN ? AND ? ORDER BY b.paid_at DESC", [$per['from'], $per['to']]);
$tot = 0; $nb = 0; foreach ($rows as &$x) { $x['g'] = garantie_of($x['details']); $tot += $x['g']; if ($x['g'] > 0) $nb++; } unset($x);
ob_start(); ?>
<div class="kpis"><div class="kpi k3"><div><strong>Garantie Dommage collectée</strong><small>Taux actuel : <?= e(str_replace('.', ',', $pct)) ?> %</small><b><?= money($tot) ?></b></div></div>
<div class="kpi k1"><div><strong>Réservations avec garantie</strong><small>sur <?= count($rows) ?> ménage / pressing</small><b><?= $nb ?></b></div></div></div>
<section class="card sc"><table class="tbl"><thead><tr><th>Réf.</th><th>Date</th><th>Service</th><th class="n">Prestation</th><th class="n">Garantie</th></tr></thead><tbody>
<?php foreach ($rows as $x): ?><tr><td><b><?= e($x['ref']) ?></b></td><td><?= e(substr((string) $x['paid_at'], 0, 16)) ?></td><td><?= e($x['universe']) ?></td><td class="n"><?= money($x['amount']) ?></td><td class="n"><?= $x['g'] ? money($x['g']) : '—' ?></td></tr><?php endforeach; if (!$rows): ?><tr><td colspan="5" class="muted">Aucune réservation.</td></tr><?php endif ?></tbody></table></section>
<?php finish('Garantie Dommage');
