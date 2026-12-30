<?php
$me = require_admin();
$paid = "('BLOQUE','VALIDE','EN_LITIGE')";
$SB = scope_sql('universe'); $SBb = scope_sql('b.universe'); $SP = scope_sql('universe'); $scoped = admin_scope() !== '';
$gmv = (int) val("SELECT COALESCE(SUM(total),0) FROM bookings WHERE status IN $paid$SB");
$revenue = $scoped ? (int) val("SELECT COALESCE(SUM(t.amount),0) FROM transactions t JOIN bookings b ON b.id = t.booking_id WHERE t.type IN ('COMMISSION','FRAIS_GESTION','ABONNEMENT')$SBb")
    : (int) val("SELECT COALESCE(SUM(amount),0) FROM transactions WHERE type IN ('COMMISSION','FRAIS_GESTION','ABONNEMENT')");
$escrow = (int) val("SELECT COALESCE(SUM(total),0) FROM bookings WHERE status IN ('BLOQUE','EN_LITIGE')$SB");
$disputes = (int) val("SELECT COUNT(*) FROM bookings WHERE status = 'EN_LITIGE'$SB");
$nbPaid = (int) val("SELECT COUNT(*) FROM bookings WHERE status IN $paid$SB");
$clients = (int) val("SELECT COUNT(*) FROM users WHERE role = 'client'");
$provTot = (int) val("SELECT COUNT(*) FROM providers WHERE kyc_status <> 'rejected'$SP" . prov_listed_sql());
$provOk = (int) val("SELECT COUNT(*) FROM providers WHERE kyc_status = 'verified' AND active = 1$SP" . prov_listed_sql());
$provWait = (int) val("SELECT COUNT(*) FROM providers WHERE kyc_status = 'pending'$SP" . prov_listed_sql());
$chatTot = (int) val("SELECT COUNT(*) FROM chat_messages WHERE sender = 'user'");
$chatToday = (int) val("SELECT COUNT(*) FROM chat_messages WHERE sender = 'user' AND created_at >= ?", [date('Y-m-d') . ' 00:00:00']);
$chatNew = (int) val("SELECT COUNT(*) FROM chat_messages WHERE sender = 'user' AND read_by_admin = 0");
$clientsWeek = (int) val("SELECT COUNT(*) FROM users WHERE role = 'client' AND created_at >= ?", [date('Y-m-d', strtotime('-7 days')) . ' 00:00:00']);
$real = "NOT ((status = 'EN_ATTENTE_PAIEMENT' AND COALESCE(payment_ref, '') <> 'EN_ATTENTE_VALIDATION') OR (status = 'ANNULE' AND paid_at IS NULL))";
$nbBook = (int) val("SELECT COUNT(*) FROM bookings WHERE $real$SB");
$nbBookToday = (int) val("SELECT COUNT(*) FROM bookings WHERE $real$SB AND created_at >= ?", [date('Y-m-d') . ' 00:00:00']);
$candWait = (int) val("SELECT COUNT(*) FROM providers WHERE source = 'candidature' AND kyc_status = 'pending'$SP");
$candTot = (int) val("SELECT COUNT(*) FROM providers WHERE source = 'candidature' AND kyc_status <> 'incomplete'$SP");
$nbToday = (int) val("SELECT COUNT(*) FROM bookings WHERE status IN $paid$SB AND paid_at >= ?", [date('Y-m-d') . ' 00:00:00']);
$toPay = $scoped ? 0 : (int) val("SELECT COALESCE(SUM(amount),0) FROM transactions WHERE status = 'A_VIRER'");

$days = [];
for ($i = 13; $i >= 0; $i--) $days[date('Y-m-d', strtotime("-$i days"))] = ['n' => 0, 'v' => 0];
foreach (all("SELECT substr(paid_at,1,10) AS d, COUNT(*) AS n, SUM(total) AS v FROM bookings WHERE status IN $paid$SB AND paid_at >= ? GROUP BY substr(paid_at,1,10)", [array_key_first($days)]) as $r) {
    if (isset($days[$r['d']])) $days[$r['d']] = ['n' => (int) $r['n'], 'v' => (int) $r['v']];
}
$byU = [];
foreach (all("SELECT universe, COUNT(*) AS n, COALESCE(SUM(total),0) AS v FROM bookings WHERE status IN $paid$SB GROUP BY universe") as $r) $byU[$r['universe']] = $r;
$maxU = max([1, ...array_values(array_map(fn($r) => (int) $r['v'], $byU))]);
$recent = all("SELECT b.*, u.name AS uname, u.phone AS uphone FROM bookings b LEFT JOIN users u ON u.id = b.user_id WHERE NOT ((b.status = 'EN_ATTENTE_PAIEMENT' AND COALESCE(b.payment_ref, '') <> 'EN_ATTENTE_VALIDATION') OR (b.status = 'ANNULE' AND b.paid_at IS NULL))$SBb ORDER BY b.id DESC LIMIT 8");
$kyc = all("SELECT * FROM providers WHERE kyc_status = 'pending'$SP" . prov_listed_sql() . " ORDER BY id DESC LIMIT 5");
$myTasks = all("SELECT * FROM tasks WHERE assigned_to = ? AND status NOT IN ('termine','annule') ORDER BY CASE WHEN due_date IS NULL THEN 1 ELSE 0 END, due_date, id DESC LIMIT 5", [$me['id']]);

$page = 'Tableau de bord';
$nav = 'dashboard';
$labels = json_encode(array_map(fn($d) => date('d/m', strtotime($d)), array_keys($days)));
$vals = json_encode(array_column($days, 'v'));
$cnts = json_encode(array_column($days, 'n'));
$scripts = <<<HTML
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
<script>
(function(){var c=document.getElementById('chart');if(!c||!window.Chart)return;
var g=c.getContext('2d').createLinearGradient(0,0,0,260);g.addColorStop(0,'rgba(46,125,91,.35)');g.addColorStop(1,'rgba(58,127,193,0)');
new Chart(c,{type:'line',data:{labels:$labels,datasets:[{label:'Volume (F CFA)',data:$vals,borderColor:'#2E7D5B',backgroundColor:g,fill:true,tension:.35,pointRadius:3,yAxisID:'y'},{label:'Réservations',data:$cnts,type:'bar',backgroundColor:'rgba(58,127,193,.25)',borderRadius:6,yAxisID:'y1'}]},
options:{responsive:true,maintainAspectRatio:false,interaction:{mode:'index',intersect:false},plugins:{legend:{position:'bottom'}},scales:{y:{beginAtZero:true,ticks:{callback:function(v){return v.toLocaleString('fr-FR')+' F'}}},y1:{beginAtZero:true,position:'right',grid:{display:false},ticks:{precision:0}}}}});})();
</script>
HTML;
view('admin/header', compact('page', 'nav'));
?>
<?php if ((int) $me['must_change_password']): ?><div class="warn-box">Vous utilisez un mot de passe provisoire. <a href="/admin/mot-de-passe">Changez-le maintenant</a>.</div><?php endif; ?>
<div class="kpis">
  <a class="kpi hl kpi-link" href="/admin/chat"><span class="kpi-ico"></span><small>Chats reçus</small><b><?= $chatTot ?></b><em><?= $chatToday ?> aujourd'hui · <?= $chatNew ?> non lu<?= $chatNew > 1 ? 's' : '' ?></em></a>
  <a class="kpi kpi-link" href="/admin/clients"><span class="kpi-ico"></span><small>Clients inscrits</small><b><?= $clients ?></b><em><?= $clientsWeek ?> cette semaine</em></a>
  <a class="kpi kpi-link" href="/admin/reservations"><span class="kpi-ico"></span><small>Réservations</small><b><?= $nbBook ?></b><em><?= $nbBookToday ?> aujourd'hui</em></a>
  <a class="kpi kpi-link" href="/admin/candidatures"><span class="kpi-ico"></span><small>Candidatures prestataires</small><b><?= $candWait ?></b><em>à examiner · <?= $candTot ?> reçue<?= $candTot > 1 ? 's' : '' ?> au total</em></a>
  <a class="kpi kpi-link" href="/admin/prestataires"><span class="kpi-ico"></span><small>Prestataires</small><b><?= $provTot ?></b><em><?= $provOk ?> validé<?= $provOk > 1 ? 's' : '' ?> · <?= $provWait ?> en attente</em></a>
  <div class="kpi"><span class="kpi-ico"></span><small>Litiges ouverts</small><b><?= $disputes ?></b><em><a href="/admin/litiges">Traiter les litiges →</a></em></div>
</div>
<?php $toVal = (int) val("SELECT COUNT(*) FROM transactions WHERE type = 'REVERSEMENT' AND status IN ('A_VALIDER_GESTION','A_VALIDER_FINANCE','A_VIRER')"); if ($toVal): ?><div class="warn-box warn-red">🔔 <?= $toVal ?> paiement(s) validé(s) à traiter (versement sous 24 h maximum). <a href="/admin/finances#versements">Ouvrir la file</a></div><?php endif; ?>
<?php if ($toPay): ?><div class="warn-box"> <?= fcfa($toPay) ?> de reversements / remboursements à effectuer. <a href="/admin/finances?status=A_VIRER">Voir la file</a></div><?php endif; ?>
<div class="grid2">
  <div class="panel"><div class="panel-h"><h2>Activité des 14 derniers jours</h2><span class="muted small"><?= $clients ?> clients inscrits</span></div><div style="height:280px"><canvas id="chart"></canvas></div></div>
  <div class="panel"><div class="panel-h"><h2>Volume par univers</h2></div>
    <div class="bars">
      <?php foreach (universes() as $k => $x): $r = $byU[$k] ?? ['n' => 0, 'v' => 0]; ?>
        <div class="bar-row" style="--c:<?= $x['color'] ?>"><span><?= $x['emoji'] ?> <?= e($x['short']) ?></span><div class="bar"><i style="width:<?= round($r['v'] / $maxU * 100) ?>%"></i></div><b><?= fcfa($r['v']) ?></b></div>
      <?php endforeach; ?>
    </div>
  </div>
</div>
<div class="grid2">
  <div class="panel"><div class="panel-h"><h2>Dernières réservations</h2><a class="btn btn-soft btn-sm" href="/admin/reservations">Tout voir</a></div>
    <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Réf.</th><th>Service</th><th>Client</th><th class="num">Total</th><th>Statut</th></tr></thead><tbody>
    <?php foreach ($recent as $b): $x = universe($b['universe']); ?>
      <tr><td><a class="mono" href="/admin/reservation?id=<?= (int) $b['id'] ?>"><?= e($b['ref']) ?></a><small><?= fmt_date($b['created_at'], true) ?></small></td>
      <td><span class="uni-dot" style="--c:<?= $x['color'] ?>"><i></i><?= e($x['short']) ?></span><small><?= e(mb_strimwidth($b['title'], 0, 46, '…')) ?></small></td>
      <td><?= e($b['uname'] ?: fmt_phone($b['uphone'])) ?></td><td class="num"><?= fcfa($b['total']) ?></td><td><?= booking_badge($b) ?></td></tr>
    <?php endforeach; if (!$recent): ?><tr><td colspan="5" class="muted">Aucune réservation pour l'instant.</td></tr><?php endif; ?>
    </tbody></table></div>
  </div>
  <div class="panel"><div class="panel-h"><h2>KYC à vérifier</h2><a class="btn btn-soft btn-sm" href="/admin/candidatures">Tout voir</a></div>
    <?php foreach ($kyc as $p): ?>
      <div class="prov-mini"><?= avatar($p) ?><div><b><?= e($p['name']) ?></b><small><?= e(universe($p['universe'])['name']) ?> · <?= e($p['commune']) ?> · <?= fmt_date($p['created_at']) ?><?= $p['source'] === 'candidature' ? ' · candidature web' : '' ?></small></div><a class="btn btn-ghost btn-xs" href="/admin/prestataire?id=<?= (int) $p['id'] ?>">Examiner</a></div>
    <?php endforeach; if (!$kyc): ?><p class="muted">Aucun dossier en attente. </p><?php endif; ?>
  </div>
</div>
<div class="panel">
  <div class="panel-h"><h2> Mes tâches</h2><a class="btn btn-soft btn-sm" href="/admin/taches">Tout voir</a></div>
  <?php $today = date('Y-m-d'); foreach ($myTasks as $t): $c = task_category($t['category']); $late = $t['due_date'] && $t['due_date'] < $today; ?>
    <div class="prov-mini"><span class="uni-dot" style="--c:<?= $c['color'] ?>"><i></i><?= $c['emoji'] ?></span><div><b><?= e($t['title']) ?></b><small><?= e($c['short'] ?? $c['name']) ?> · <?= task_priority_badge($t['priority']) ?> <?= $t['due_date'] ? '· Échéance ' . fmt_date($t['due_date']) : '' ?><?= $late ? ' · <span class="badge badge-red">En retard</span>' : '' ?></small></div><?= task_status_badge($t['status']) ?></div>
  <?php endforeach; if (!$myTasks): ?><p class="muted">Aucune tâche en attente pour vous. </p><?php endif; ?>
</div>
<?php view('admin/footer', compact('scripts'));
