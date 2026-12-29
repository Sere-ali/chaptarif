<?php
$subtitle = 'Paiements validés par Gestion, à contrôler puis à reverser (24 h maximum)'; $period_picker = false;
$rows = sall("SELECT t.id, t.status, t.amount, t.created_at, b.id AS bid, b.ref, b.universe, b.total, b.commission, b.validated_at, pr.name AS pname, pr.payout_method, pr.payout_number
   FROM transactions t JOIN bookings b ON b.id = t.booking_id LEFT JOIN providers pr ON pr.id = t.provider_id
   WHERE t.type = 'REVERSEMENT' AND t.status IN ('A_VALIDER_GESTION','A_VALIDER_FINANCE','A_VIRER') ORDER BY t.id");
$fee = (int) (sval("SELECT value FROM settings WHERE key = 'gestion_fee'") ?: 500);
$lbl = ['A_VALIDER_GESTION' => 'En attente de Gestion', 'A_VALIDER_FINANCE' => 'À valider par la Finance', 'A_VIRER' => 'Validé : virement SasPay à faire'];
$nbF = 0; $totF = 0; $nbLate = 0;
foreach ($rows as $r) { if ($r['status'] === 'A_VALIDER_FINANCE') { $nbF++; $totF += (int) $r['amount']; } if (strtotime((string) ($r['validated_at'] ?: $r['created_at'])) < time() - 86400) $nbLate++; }
ob_start(); ?>
<div class="kpis"><div class="kpi k1"><div><strong>Paiements à valider (Finance)</strong><b><?= $nbF ?></b></div></div><div class="kpi k2"><div><strong>Montant net à valider</strong><b><?= money($totF) ?></b></div></div>
<div class="kpi k3"><div><strong>Dossiers dans le circuit</strong><b><?= count($rows) ?></b></div></div><div class="kpi k3"><div><strong>En retard (&gt; 24 h)</strong><b><?= $nbLate ?></b></div></div></div>
<section class="card sc"><table class="tbl"><thead><tr><th>Mission</th><th>Service</th><th>Prestataire</th><th class="n">Montant TTC</th><th class="n">Commission</th><th class="n">Frais de gestion</th><th class="n">Net à verser</th><th>Statut</th></tr></thead><tbody>
<?php foreach ($rows as $r): $late = strtotime((string) ($r['validated_at'] ?: $r['created_at'])) < time() - 86400; ?>
<tr<?= $late ? ' style="background:#FFF4F2"' : '' ?>><td><b><?= e($r['ref']) ?></b></td><td><?= e(group_of((string) $r['universe'])) ?></td><td><?= e($r['pname'] ?: '—') ?><br><small><?= e(trim(($r['payout_method'] ?? '') . ' ' . ($r['payout_number'] ?? ''))) ?></small></td>
<td class="n"><?= money($r['total']) ?></td><td class="n"><?= money($r['commission']) ?></td><td class="n"><?= money($fee) ?></td><td class="n"><b><?= money($r['amount']) ?></b></td><td><?= e($lbl[$r['status']] ?? $r['status']) ?><?= $late ? ' · <b style="color:#B42318">en retard</b>' : '' ?></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="8" style="text-align:center;padding:18px;color:#667">Aucun paiement à valider pour le moment.</td></tr><?php endif; ?>
</tbody></table></section>
<p class="muted" style="margin:12px 4px">Validation définitive et enregistrement du virement SasPay : depuis l'administration ChapTarif, onglet « Paiements à valider » (code de sécurité demandé).</p>
<?php finish('Paiements à valider');
