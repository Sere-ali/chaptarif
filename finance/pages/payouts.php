<?php
$subtitle = 'Ce que ChapTarif doit reverser aux prestataires'; $per = period(); $period_picker = false;
// Dû = parts prestataire des réservations validées ; versé = reversements effectués.
$rows = sall("SELECT pr.id, pr.name, pr.payout_method, pr.payout_number,
   (SELECT COALESCE(SUM(b.provider_amount),0) FROM bookings b WHERE b.provider_id = pr.id AND b.status = 'VALIDE') AS du,
   (SELECT COALESCE(SUM(t.amount),0) FROM transactions t WHERE t.provider_id = pr.id AND t.type = 'REVERSEMENT' AND t.status = 'EFFECTUE') AS verse,
   (SELECT COALESCE(SUM(t.amount),0) FROM transactions t WHERE t.provider_id = pr.id AND t.type = 'REVERSEMENT' AND (t.status IS NULL OR t.status NOT IN ('EFFECTUE','ECHEC'))) AS attente,
   (SELECT COALESCE(SUM(t.amount),0) FROM transactions t WHERE t.provider_id = pr.id AND t.type = 'REVERSEMENT' AND t.status = 'ECHEC') AS echec,
   (SELECT COALESCE(SUM(b.provider_amount),0) FROM bookings b WHERE b.provider_id = pr.id AND b.status IN ('BLOQUE','EN_LITIGE')) AS sequestre
   FROM providers pr ORDER BY du DESC");
$rows = array_values(array_filter($rows, fn($x) => $x['du'] > 0 || $x['verse'] > 0 || $x['attente'] > 0 || $x['echec'] > 0 || $x['sequestre'] > 0));
$T = ['du' => 0, 'verse' => 0, 'attente' => 0, 'echec' => 0, 'sequestre' => 0]; foreach ($rows as $x) foreach ($T as $k => $_) $T[$k] += $x[$k];
ob_start(); ?>
<div class="kpis"><div class="kpi k1"><div><strong>Validé (dû aux prestataires)</strong><b><?= money($T['du']) ?></b></div></div><div class="kpi k2"><div><strong>Déjà reversé</strong><b><?= money($T['verse']) ?></b></div></div>
<div class="kpi k3"><div><strong>Versements en cours</strong><b><?= money($T['attente']) ?></b></div></div><div class="kpi k3"><div><strong>Échecs à traiter</strong><b><?= money($T['echec']) ?></b></div></div><div class="kpi k4"><div><strong>Encore en séquestre</strong><b><?= money($T['sequestre']) ?></b></div></div></div>
<section class="card sc"><table class="tbl"><thead><tr><th>Prestataire</th><th>Paiement vers</th><th class="n">Validé</th><th class="n">Reversé</th><th class="n">En cours</th><th class="n">Échec</th><th class="n">Séquestre</th></tr></thead><tbody>
<?php foreach ($rows as $x): ?><tr><td><?= e($x['name']) ?></td><td><?= e(trim($x['payout_method'] . ' ' . $x['payout_number'])) ?></td><td class="n"><?= money($x['du']) ?></td><td class="n"><?= money($x['verse']) ?></td><td class="n"><?= money($x['attente']) ?></td><td class="n"><?= money($x['echec']) ?></td><td class="n"><?= money($x['sequestre']) ?></td></tr><?php endforeach; if (!$rows): ?><tr><td colspan="6" class="muted">Aucun reversement.</td></tr><?php endif ?></tbody></table></section>
<?php finish('Reversements prestataires');
