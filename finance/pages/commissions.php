<?php
$subtitle = 'Commissions ChapTarif par service et par prestataire'; $period_picker = true; $per = period();
$rows = sall("SELECT b.universe, COUNT(*) n, SUM(b.amount) a, SUM(b.commission) c FROM bookings b WHERE b.status IN " . PAID . " AND b.paid_at BETWEEN ? AND ? GROUP BY b.universe ORDER BY c DESC", [$per['from'], $per['to']]);
$top = sall("SELECT pr.name, COUNT(*) n, SUM(b.amount) a, SUM(b.commission) c FROM bookings b JOIN providers pr ON pr.id = b.provider_id WHERE b.status IN " . PAID . " AND b.paid_at BETWEEN ? AND ? GROUP BY pr.id, pr.name ORDER BY c DESC LIMIT 15", [$per['from'], $per['to']]);
ob_start(); ?>
<section class="card sc"><h2>Par service</h2><table class="tbl"><thead><tr><th>Service</th><th class="n">Réservations</th><th class="n">Volume</th><th class="n">Commission</th><th class="n">Taux</th></tr></thead><tbody>
<?php $ta = $tc = 0; foreach ($rows as $x): $ta += $x['a']; $tc += $x['c']; ?><tr><td><?= e($x['universe']) ?></td><td class="n"><?= $x['n'] ?></td><td class="n"><?= money($x['a']) ?></td><td class="n"><?= money($x['c']) ?></td><td class="n"><?= $x['a'] > 0 ? round($x['c'] * 100 / $x['a'], 1) . ' %' : '–' ?></td></tr><?php endforeach ?></tbody>
<tfoot><tr><td>Total</td><td></td><td class="n"><?= money($ta) ?></td><td class="n"><?= money($tc) ?></td><td class="n"><?= $ta > 0 ? round($tc * 100 / $ta, 1) . ' %' : '–' ?></td></tr></tfoot></table></section>
<section class="card sc"><h2>Prestataires générant le plus de commissions</h2><table class="tbl"><thead><tr><th>Prestataire</th><th class="n">Réservations</th><th class="n">Volume</th><th class="n">Commission</th></tr></thead><tbody>
<?php foreach ($top as $x): ?><tr><td><?= e($x['name']) ?></td><td class="n"><?= $x['n'] ?></td><td class="n"><?= money($x['a']) ?></td><td class="n"><?= money($x['c']) ?></td></tr><?php endforeach; if (!$top): ?><tr><td colspan="4" class="muted">Aucune donnée.</td></tr><?php endif ?></tbody></table></section>
<?php finish('Commissions');
