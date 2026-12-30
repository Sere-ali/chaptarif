<?php
$subtitle = 'Suivi du chiffre d’affaires, des commissions et de la Garantie Dommage';
$period_picker = true;
$per = period(); $k = kpis($per);
$months = months_back(6, $per['m']); $vol = monthly_volume($months); $max = max(1, max($vol));
$col = ['Transport' => '#1E88E5', 'Service à la personne' => '#FFC107', 'Beauté' => '#8E44D6', 'Immobilier' => '#3DB54A', 'Autres services' => '#4FC3F7'];
$tot = array_sum($k['groups']);
// anneau SVG
$r = 70; $c = 2 * M_PI * $r; $off = 0; $arcs = '';
foreach ($k['groups'] as $g => $v) {
    if ($tot <= 0 || $v <= 0) continue;
    $len = $c * $v / $tot;
    $arcs .= '<circle r="' . $r . '" cx="100" cy="100" fill="none" stroke="' . $col[$g] . '" stroke-width="34" stroke-dasharray="' . round($len, 2) . ' ' . round($c - $len, 2) . '" stroke-dashoffset="' . round(-$off, 2) . '" transform="rotate(-90 100 100)"/>';
    $off += $len;
}
if ($tot <= 0) $arcs = '<circle r="' . $r . '" cx="100" cy="100" fill="none" stroke="#E3E9EF" stroke-width="34"/>';
ob_start(); ?>
<div class="kpis">
  <div class="kpi k1"><span class="ic"><?= icon('db') ?></span><div><strong>Volume des prestations</strong><small>Base de calcul des commissions</small><b><?= money($k['volume']) ?></b></div></div>
  <div class="kpi k2"><span class="ic"><?= icon('pct') ?></span><div><strong>Commissions ChapTarif</strong><small>Sur <?= $k['n'] ?> réservation(s) payée(s)</small><b><?= money($k['commission']) ?></b></div></div>
  <div class="kpi k5"><span class="ic"><?= icon('gear') ?></span><div><strong>Frais de gestion</strong><small>Frais de gestion payés par les clients</small><b><?= money($k['frais']) ?></b></div></div>
  <div class="kpi k3"><span class="ic"><?= icon('shield') ?></span><div><strong>Garantie Dommage</strong><small>Ménage &amp; Pressing</small><b><?= money($k['garantie']) ?></b></div></div>
  <div class="kpi k4"><span class="ic"><?= icon('undo') ?></span><div><strong>Remboursements / Annulations</strong><small>&nbsp;</small><b><?= money($k['refunds']) ?></b></div></div>
  <?php $pq = sall("SELECT status, COUNT(*) n, COALESCE(SUM(amount),0) s FROM transactions WHERE type = 'REVERSEMENT' AND status IN ('A_VALIDER_GESTION','A_VALIDER_FINANCE','A_VIRER') GROUP BY status"); $pqN = 0; $pqF = 0; $pqS = 0; foreach ($pq as $x) { $pqN += (int) $x['n']; $pqS += (int) $x['s']; if ($x['status'] === 'A_VALIDER_FINANCE') $pqF = (int) $x['n']; } ?>
  <a href="/paiements-a-valider" class="kpi k3" style="text-decoration:none;color:inherit"><span class="ic"><?= icon('doc') ?></span><div><strong>Paiements à valider</strong><small><?= $pqF ?> à valider par la Finance · <?= money($pqS) ?></small><b><?= $pqN ?></b></div></a>
</div>
<div class="row2">
  <section class="card"><h2>Répartition du volume des prestations</h2><p class="sub">par service — <?= e($per['label']) ?></p>
    <div class="donutw"><svg viewBox="0 0 200 200" role="img" aria-label="Répartition par service"><?= $arcs ?></svg>
    <ul class="leg"><?php foreach ($k['groups'] as $g => $v): ?><li><i style="background:<?= $col[$g] ?>"></i><?= e($g) ?><em><?= $tot > 0 ? round($v * 100 / $tot) . ' %' : '–' ?></em></li><?php endforeach ?></ul></div></section>
  <section class="card"><h2>Évolution du volume des prestations</h2><p class="sub">6 derniers mois</p>
    <div class="bars"><?php foreach ($vol as $m => $v): ?><div title="<?= e(money($v)) ?>"><em><?= $v > 0 ? e(number_format($v / 1000, 0, ',', ' ')) . ' k' : '' ?></em><span style="height:<?= max(2, round($v * 100 / $max * .82)) ?>%"></span></div><?php endforeach ?></div>
    <div class="bl"><?php foreach ($vol as $m => $v): ?><span><?= e(month_short($m)) ?></span><?php endforeach ?></div></section>
</div>
<section class="card"><h2>Indicateurs clés</h2><p class="sub"><?= e($per['label']) ?></p>
  <div class="ind">
    <div><small>Réservations réalisées</small><b><?= $k['realisees'] ?></b></div>
    <div><small>Clients actifs</small><b><?= $k['clients'] ?></b></div>
    <div><small>Prestataires actifs</small><b><?= $k['prestataires'] ?></b></div>
    <div><small>Taux de complétion</small><b><?= $k['taux'] === null ? '–' : $k['taux'] . ' %' ?></b></div>
  </div></section>
<?php finish('Tableau de bord – Performance & Prévision');
