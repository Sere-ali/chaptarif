<?php
$subtitle = 'Factures des réservations payées'; $period_picker = true; $per = period();
$rows = sall("SELECT b.ref, b.title, b.paid_at, b.total, b.status FROM bookings b WHERE b.status IN ('BLOQUE','VALIDE') AND b.paid_at BETWEEN ? AND ? ORDER BY b.paid_at DESC LIMIT 200", [$per['from'], $per['to']]);
ob_start(); ?>
<section class="card sc"><table class="tbl"><thead><tr><th>Réf.</th><th>Date</th><th>Prestation</th><th class="n">Total</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $x): ?><tr><td><b><?= e($x['ref']) ?></b></td><td><?= e(substr((string) $x['paid_at'], 0, 16)) ?></td><td><?= e($x['title']) ?></td><td class="n"><?= money($x['total']) ?></td><td class="n"><a class="btn s o" href="/facture?ref=<?= urlencode($x['ref']) ?>" target="_blank">Voir / imprimer</a></td></tr><?php endforeach; if (!$rows): ?><tr><td colspan="5" class="muted">Aucune facture sur cette période.</td></tr><?php endif ?></tbody></table></section>
<?php finish('Facturation');
