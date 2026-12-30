<?php
$me = require_admin();
$ONLYQ = $ONLYQ ?? false;
$BACK = $ONLYQ ? '/admin/paiements' : '/admin/finances';
scope_page([]);
if (is_post() && ($_POST['action'] ?? '') === 'reconcile') {
    $r = reconcile_run();
    audit('finances.rapprochement', '', ['anomalies' => count($r['anomalies']), 'verifies_passerelle' => $r['checked']]);
    $r['anomalies'] ? flash('error', count($r['anomalies']) . ' anomalie(s) détectée(s) : voir le rapprochement.') : flash('success', 'Rapprochement OK : réservations, grand livre et paiements reçus concordent.');
    redirect($BACK);
}
// Circuit de versement manuel : 1) Gestion valide le net à reverser, 2) Finance valide définitivement, 3) virement SasPay puis enregistrement.
if (is_post() && in_array($_POST['action'] ?? '', ['gestion_valider', 'finance_valider'], true)) {
    stepup_require($me, $BACK);
    $t = one("SELECT * FROM transactions WHERE id = ? AND type = 'REVERSEMENT'", [(int) ($_POST['id'] ?? 0)]);
    $gest = $_POST['action'] === 'gestion_valider';
    if ($t && $t['status'] === ($gest ? 'A_VALIDER_GESTION' : 'A_VALIDER_FINANCE') && ($gest || is_super($me))) {
        $new = $gest ? 'A_VALIDER_FINANCE' : 'A_VIRER';
        q("UPDATE transactions SET status = ?, note = COALESCE(note,'') || ? WHERE id = ? AND status = ?", [$new, ' · ' . ($gest ? 'montant validé par Gestion' : 'validé définitivement par Finance') . ' (' . ($me['name'] ?: $me['email']) . ') le ' . now(), $t['id'], $t['status']]);
        audit($gest ? 'finances.gestion_valide' : 'finances.finance_valide', 'REVERSEMENT #' . $t['id'], ['montant' => $t['amount']]);
        flash('success', $gest ? 'Montant validé et transmis à Finance.' : 'Versement validé : effectuez le virement sur SasPay puis enregistrez-le.');
    } else flash('error', $gest ? 'Action impossible sur ce versement.' : 'Seule la Finance (super administrateur) peut valider définitivement.');
    redirect($BACK);
}
if (is_post() && in_array($_POST['action'] ?? '', ['payout_retry', 'payout_sync'], true)) {
    stepup_require($me, $BACK);
    $t = one('SELECT * FROM transactions WHERE id = ?', [(int) ($_POST['id'] ?? 0)]);
    if ($t && $t['type'] === 'REVERSEMENT') {
        $new = $_POST['action'] === 'payout_retry' ? payout_retry($t) : payout_sync($t);
        audit('finances.versement_' . ($_POST['action'] === 'payout_retry' ? 'relance' : 'verif'), 'REVERSEMENT #' . $t['id'], ['avant' => $t['status'], 'apres' => $new]);
        flash($new === 'EFFECTUE' ? 'success' : ($new === 'ECHEC' ? 'error' : 'warn'), 'Versement : ' . (payout_labels()[$new][0] ?? $new) . '.');
    }
    redirect('/admin/finances?' . http_build_query(array_intersect_key($_GET, ['status' => 1, 'type' => 1])));
}
if (is_post()) {
    stepup_require($me, $BACK);
    $t = one('SELECT * FROM transactions WHERE id = ?', [(int) ($_POST['id'] ?? 0)]);
    if ($t && $t['type'] === 'REVERSEMENT' && !is_super($me)) { flash('error', 'Le virement aux prestataires est enregistré par la Finance (super administrateur).'); redirect($BACK); }
    if ($t && in_array($t['status'], ['A_VIRER', 'A_REMBOURSER', 'ECHEC'], true)) {
        $ref = mb_substr(trim((string) ($_POST['reference'] ?? '')), 0, 80);
        q("UPDATE transactions SET status = 'EFFECTUE', reference = ?, note = COALESCE(note,'') || ? WHERE id = ?", [$ref ?: $t['reference'], ' · confirmé par ' . ($me['name'] ?: $me['email']) . ' le ' . now(), $t['id']]);
        if ($t['type'] === 'REVERSEMENT') payout_notify($t);
        audit('finances.virement_confirme', $t['type'] . ' #' . $t['id'], ['montant' => $t['amount'], 'ref' => $ref]);
        flash('success', 'Virement marqué comme effectué.');
    }
    redirect('/admin/finances?' . http_build_query(array_intersect_key($_GET, ['status' => 1, 'type' => 1])));
}
$from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from'] ?? '') ? $_GET['from'] : date('Y-m-01');
$to = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to'] ?? '') ? $_GET['to'] : date('Y-m-d');
$range = [$from . ' 00:00:00', $to . ' 23:59:59'];
$sum = fn(string $type) => (int) val('SELECT COALESCE(SUM(amount),0) FROM transactions WHERE type = ? AND created_at BETWEEN ? AND ?', array_merge([$type], $range));
$in = $sum('ENCAISSEMENT'); $com = $sum('COMMISSION'); $fg = $sum('FRAIS_GESTION'); $abo = $sum('ABONNEMENT'); $pay = $sum('REVERSEMENT'); $ref = $sum('REMBOURSEMENT');
$escrow = (int) val("SELECT COALESCE(SUM(total),0) FROM bookings WHERE status IN ('BLOQUE','EN_LITIGE')");
$gmv = (int) val("SELECT COALESCE(SUM(total),0) FROM bookings WHERE status IN ('BLOQUE','VALIDE','EN_LITIGE')");
$nbPaid = (int) val("SELECT COUNT(*) FROM bookings WHERE status IN ('BLOQUE','VALIDE','EN_LITIGE')");
$nbPaidToday = (int) val("SELECT COUNT(*) FROM bookings WHERE status IN ('BLOQUE','VALIDE','EN_LITIGE') AND paid_at >= ?", [date('Y-m-d') . ' 00:00:00']);

$queue = all("SELECT t.*, b.ref, b.title, b.universe, b.total, b.commission, b.service_fee, b.provider_amount, b.validated_at, pr.name AS pname, pr.payout_method, pr.payout_number
    FROM transactions t JOIN bookings b ON b.id = t.booking_id LEFT JOIN providers pr ON pr.id = t.provider_id
    WHERE t.type = 'REVERSEMENT' AND t.status IN ('A_VALIDER_GESTION','A_VALIDER_FINANCE','A_VIRER') ORDER BY t.id");
$type = (string) ($_GET['type'] ?? '');
$status = (string) ($_GET['status'] ?? '');
$w = 't.created_at BETWEEN ? AND ?'; $p = $range;
if ($type !== '') { $w .= ' AND t.type = ?'; $p[] = $type; }
if ($status !== '') { $w = 't.status = ?'; $p = [$status]; }

if (isset($_GET['export'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="grand-livre-' . $from . '-' . $to . '.csv"');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
    fputcsv($o, ['Date', 'Type', 'Réservation', 'Prestataire', 'Moyen', 'Statut', 'Référence', 'Montant', 'Note'], ';');
    foreach (all("SELECT t.*, b.ref, pr.name pname FROM transactions t LEFT JOIN bookings b ON b.id = t.booking_id LEFT JOIN providers pr ON pr.id = t.provider_id WHERE $w ORDER BY t.id", $p) as $r) fputcsv($o, [$r['created_at'], $r['type'], $r['ref'], $r['pname'], $r['method'], $r['status'], $r['reference'], $r['amount'], $r['note']], ';');
    audit('export.finances', "$from → $to");
    exit;
}
$total = (int) val("SELECT COUNT(*) FROM transactions t WHERE $w", $p);
[$pg, $pages, $off, $per] = paginate($total, 40);
$rows = all("SELECT t.*, b.ref, pr.name AS pname, pr.payout_number FROM transactions t LEFT JOIN bookings b ON b.id = t.booking_id LEFT JOIN providers pr ON pr.id = t.provider_id WHERE $w ORDER BY t.id DESC LIMIT $per OFFSET $off", $p);
if (!is_post() && payment_mode() === 'saspay') payout_sync_pending(10); // les versements en cours sont revérifiés à l'ouverture de la page
$page = $ONLYQ ? 'Paiements à valider' : 'Finances & séquestre';
$nav = $ONLYQ ? 'payq' : 'finances';
$colors = ['ENCAISSEMENT' => 'blue', 'COMMISSION' => 'green', 'FRAIS_GESTION' => 'green', 'ABONNEMENT' => 'gold', 'REVERSEMENT' => 'purple', 'REMBOURSEMENT' => 'amber'];
view('admin/header', compact('page', 'nav'));
?>
<?php if (!$ONLYQ): ?>
<form class="filters" method="get">
  <label class="fld"><span>Du</span><input type="date" name="from" value="<?= e($from) ?>"></label>
  <label class="fld"><span>Au</span><input type="date" name="to" value="<?= e($to) ?>"></label>
  <label class="fld"><span>Type</span><select name="type"><option value="">Tous</option><?php foreach (array_keys($colors) as $k): ?><option <?= $type === $k ? 'selected' : '' ?>><?= $k ?></option><?php endforeach; ?></select></label>
  <button class="btn btn-primary">Appliquer</button>
  <a class="btn btn-ghost" href="?<?= e(http_build_query(array_merge($_GET, ['export' => 1]))) ?>"> Grand livre CSV</a>
  <a class="btn btn-soft" href="?status=A_VIRER">File des virements à faire</a>
</form>
<div class="kpis">
  <div class="kpi"><span class="kpi-ico"></span><small>Encaissé (période)</small><b><?= fcfa($in) ?></b><em>Paiements clients</em></div>
  <div class="kpi hl"><span class="kpi-ico"></span><small>Revenus ChapTarif</small><b><?= fcfa($com + $fg + $abo) ?></b><em>Commissions <?= fcfa($com) ?> · Frais de gestion <?= fcfa($fg) ?> · Abonnements <?= fcfa($abo) ?></em></div>
  <div class="kpi"><span class="kpi-ico"></span><small>Volume d'affaires</small><b><?= fcfa($gmv) ?></b><em><?= $nbPaid ?> réservations payées</em></div>
  <div class="kpi"><span class="kpi-ico"></span><small>Réservations payées</small><b><?= $nbPaid ?></b><em><?= $nbPaidToday ?> aujourd'hui</em></div>
  <div class="kpi"><span class="kpi-ico"></span><small>Reversé aux prestataires</small><b><?= fcfa($pay) ?></b><em>Remboursements : <?= fcfa($ref) ?></em></div>
  <div class="kpi"><span class="kpi-ico"></span><small>Solde séquestre actuel</small><b><?= fcfa($escrow) ?></b><em>Fonds clients bloqués</em></div>
</div>
<?php $rec = json_decode((string) setting('reconcile_result', ''), true); $recAt = (string) setting('reconcile_last', ''); ?>
<div class="panel rec-panel">
  <div class="panel-h"><h2>Rapprochement</h2>
    <form method="post"><?= csrf_field() ?><button class="btn btn-primary btn-sm" name="action" value="reconcile">Lancer le rapprochement</button></form></div>
  <p class="muted small">Contrôle automatique chaque nuit : chaque réservation payée ↔ son encaissement au grand livre la somme réellement reçue chez SasPay, ainsi que les reversements et remboursements (jamais en double).</p>
  <?php if (!$recAt): ?><p class="muted">Pas encore lancé.</p>
  <?php elseif (empty($rec['anomalies'])): ?><p class="rec-ok">✓ Tout concorde — dernier contrôle le <?= fmt_date($recAt, true) ?><?= !empty($rec['checked']) ? ' · ' . (int) $rec['checked'] . ' paiement(s) revérifié(s) chez SasPay' : '' ?>.</p>
  <?php else: ?><p class="rec-ko">⚠ <?= count($rec['anomalies']) ?> anomalie(s) au contrôle du <?= fmt_date($recAt, true) ?> :</p>
    <ul class="rec-list"><?php foreach (array_slice($rec['anomalies'], 0, 30) as $a): ?><li><b class="mono"><?= e($a['ref']) ?></b> — <?= e($a['msg']) ?></li><?php endforeach; ?></ul>
  <?php endif; ?>
</div>
<?php endif; ?>
<?php $late = 0; foreach ($queue as $q0) if (strtotime((string) ($q0['validated_at'] ?: $q0['created_at'])) < time() - 86400) $late++; ?>
<div class="panel" id="versements">
  <div class="panel-h"><h2>Paiements validés à traiter <span class="badge badge-amber"><?= count($queue) ?></span></h2><span class="muted small">Délai de versement : 24 h maximum<?= $late ? ' · ⚠ ' . $late . ' en retard' : '' ?></span></div>
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>Mission</th><th>Service</th><th>Prestataire</th><th class="num">Montant TTC</th><th class="num">Commission</th><th class="num">Frais de gestion</th><th class="num">Net à verser</th><th>Étape</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($queue as $r): $isLate = strtotime((string) ($r['validated_at'] ?: $r['created_at'])) < time() - 86400; $rate = rtrim(rtrim(number_format(commission_rate((string) $r['universe']), 1, ',', ''), '0'), ','); ?>
      <tr<?= $isLate ? ' style="background:#FFF4F2"' : '' ?>>
        <td class="mono"><a href="/admin/reservation?id=<?= (int) $r['booking_id'] ?>"><?= e($r['ref']) ?></a></td>
        <td><?= e(universes()[$r['universe']]['name'] ?? $r['universe']) ?></td>
        <td><?= e($r['pname'] ?: '—') ?><small class="muted" style="display:block"><?= e(trim(($r['payout_method'] ?? '') . ' ' . ($r['payout_number'] ?? ''))) ?></small></td>
        <td class="num"><?= fcfa($r['total']) ?></td>
        <td class="num"><?= fcfa($r['commission']) ?> <small class="muted">(<?= e($rate) ?> %)</small></td>
        <td class="num"><?= fcfa((int) setting('gestion_fee', 500)) ?></td>
        <td class="num"><b><?= fcfa($r['amount']) ?></b></td>
        <td><?= ['A_VALIDER_GESTION' => '1. À valider (Gestion)', 'A_VALIDER_FINANCE' => '2. À valider (Finance)', 'A_VIRER' => '3. Virement SasPay à faire'][$r['status']] ?><?= $isLate ? ' <b style="color:#B42318">· en retard</b>' : '' ?></td>
        <td>
          <?php if ($r['status'] === 'A_VALIDER_GESTION'): ?>
            <form method="post" data-stepup data-confirm="Le service a-t-il bien été rendu et le net à reverser est-il correct ? Il sera transmis à Finance."><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn btn-primary btn-sm" name="action" value="gestion_valider">Valider et transmettre</button></form>
          <?php elseif ($r['status'] === 'A_VALIDER_FINANCE'): ?>
            <?php if (is_super($me)): ?><form method="post" data-stepup data-confirm="Valider définitivement ce montant à reverser ?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn btn-primary btn-sm" name="action" value="finance_valider">Valider définitivement</button></form><?php else: ?><small class="muted">Réservé à la Finance</small><?php endif; ?>
          <?php elseif (is_super($me)): ?>
            <form method="post" class="acts" data-stepup data-confirm="Confirmer que le virement a bien été effectué sur SasPay ?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input name="reference" placeholder="Réf. SasPay" maxlength="80" style="width:110px"><button class="btn btn-primary btn-sm">Virement effectué</button></form>
          <?php else: ?><small class="muted">Réservé à la Finance</small><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$queue): ?><tr><td colspan="9" class="muted" style="text-align:center;padding:18px">Aucun paiement à traiter pour le moment. Les prestations validées par les clients apparaîtront ici.</td></tr><?php endif; ?>
    </tbody></table></div>
</div>
<?php if (!$ONLYQ): ?>
<div class="panel">
  <div class="panel-h"><h2><?= $status ? 'Virements en attente' : 'Grand livre' ?></h2><span class="muted small"><?= $total ?> mouvement(s)</span></div>
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>Date</th><th>Type</th><th>Réservation</th><th>Bénéficiaire</th><th>Moyen</th><th>Statut</th><th class="num">Montant</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $t): ?>
      <tr><td><?= fmt_date($t['created_at'], true) ?></td>
      <td><span class="badge badge-<?= $colors[$t['type']] ?? 'gray' ?>"><?= e($t['type']) ?></span><small><?= e(mb_strimwidth((string) $t['note'], 0, 60, '…')) ?></small></td>
      <td><?= $t['ref'] ? '<a class="mono" href="/admin/reservation?id=' . (int) $t['booking_id'] . '">' . e($t['ref']) . '</a>' : '—' ?></td>
      <td><?= e($t['pname'] ?: '—') ?><small><?= e(fmt_phone($t['payout_number'])) ?></small></td>
      <td><?= e($t['method']) ?><small class="mono"><?= e($t['reference']) ?></small></td>
      <td><?= e((($t['type'] === 'REVERSEMENT' && isset(payout_labels()[$t['status']])) ? payout_labels()[$t['status']][0] : $t['status'])) ?><?php if ($t['type'] === 'REVERSEMENT' && $t['status'] === 'A_VIRER'): ?><small>à faire à la main</small><?php endif; ?></td>
      <td class="num"><b><?= fcfa($t['amount']) ?></b></td>
      <td><?php if ($t['type'] === 'REVERSEMENT' && in_array($t['status'], ['ECHEC', 'A_VIRER'], true) && payout_auto_enabled()): ?>
        <form method="post" class="acts" data-stepup data-confirm="Relancer ce versement automatique via SasPay ?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $t['id'] ?>"><button class="btn btn-primary btn-sm" name="action" value="payout_retry">Relancer</button></form>
      <?php elseif ($t['type'] === 'REVERSEMENT' && $t['status'] === 'EN_COURS'): ?>
        <form method="post" class="acts" data-stepup><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $t['id'] ?>"><button class="btn btn-soft btn-sm" name="action" value="payout_sync">Vérifier chez SasPay</button></form>
      <?php endif; ?>
      <?php if (in_array($t['status'], ['A_VIRER', 'A_REMBOURSER', 'ECHEC'], true)): ?>
        <form method="post" class="acts" data-stepup data-confirm="Confirmer que le virement a bien été effectué ?" data-stepup data-confirm="Confirmer que le virement a bien été effectué ?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $t['id'] ?>"><input name="reference" placeholder="Réf. transfert" style="width:130px"><button class="btn btn-primary btn-xs">Marquer payé</button></form>
      <?php endif; ?></td></tr>
    <?php endforeach; if (!$rows): ?><tr><td colspan="8" class="muted">Aucun mouvement sur la période.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
  <?= pager($pg, $pages) ?>
</div>
<?php endif; ?>
<?php view('admin/footer');
