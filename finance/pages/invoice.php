<?php
$b = sall("SELECT b.*, u.name AS cname, u.email AS cemail, pr.name AS pname FROM bookings b LEFT JOIN users u ON u.id = b.user_id LEFT JOIN providers pr ON pr.id = b.provider_id WHERE b.ref = ? AND b.status IN ('BLOQUE','VALIDE')", [(string) ($_GET['ref'] ?? '')]);
if (!$b) not_found(); $b = $b[0];
audit('facture.consultee', $b['ref']);
$subtitle = ''; $g = garantie_of($b['details']);
ob_start(); ?>
<div class="inv"><div class="brand"><img src="/assets/img/logo.svg" alt="" width="44" height="44"><div><b>Chap<span>Tarif</span></b></div></div>
<h2 style="margin:18px 0 4px">Facture <?= e($b['ref']) ?></h2><p class="muted">Date de paiement : <?= e(substr((string) $b['paid_at'], 0, 10)) ?></p>
<p><b>Client :</b> <?= e($b['cname']) ?> <?= e($b['cemail']) ?><br><b>Prestataire :</b> <?= e($b['pname']) ?></p>
<table class="tbl"><tbody><tr><td><?= e($b['title']) ?></td><td class="n"><?= money($b['amount']) ?></td></tr>
<tr><td>Frais de gestion</td><td class="n"><?= money(frais_of($b)) ?></td></tr>
<?php if ($g): ?><tr><td>Garantie Dommage</td><td class="n"><?= money($g) ?></td></tr><?php endif ?></tbody><tfoot><tr><td>Total payé</td><td class="n"><?= money($b['total']) ?></td></tr></tfoot></table>
<p class="muted">Paiement par <?= e($b['payment_method']) ?> · Réf. <?= e($b['payment_ref']) ?></p>
<p class="noprint"><button class="btn" onclick="print()">Imprimer</button></p></div>
<?php finish('Facture ' . $b['ref']);
