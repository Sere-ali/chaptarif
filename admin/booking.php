<?php
$me = require_admin();
$b = one('SELECT * FROM bookings WHERE id = ?', [(int) ($_GET['id'] ?? $_POST['id'] ?? 0)]);
if (!$b) not_found();
scope_guard($b['universe']);

if (is_post()) {
    $act = $_POST['action'] ?? '';
    $note = mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 500);
    $who = ($me['name'] ?: $me['email']);
    $ok = false;
    if (in_array($act, ['release', 'refund', 'mark_paid'], true)) stepup_require($me, '/admin/reservation?id=' . (int) $b['id']);
    switch ($act) {
        case 'release':
            $ok = booking_release($b, 'admin ' . $who, 'Déblocage admin' . ($note ? " : $note" : ''));
            break;
        case 'refund':
            $ok = booking_refund($b, 'Remboursement admin' . ($note ? " : $note" : ''));
            break;
        case 'cancel':
            $ok = booking_cancel($b);
            break;
        case 'mark_paid':
            if (payment_mode() === 'simulation' || is_super($me)) {
                booking_mark_paid($b, 'MANUEL-' . strtoupper(bin2hex(random_bytes(3))));
                $ok = true;
            }
            break;
        case 'note':
            if ($note) { q("UPDATE bookings SET admin_note = COALESCE(admin_note,'') || ?, updated_at = ? WHERE id = ?", ["\n[" . now() . "] $who : $note", now(), $b['id']]); $ok = true; }
            break;
    }
    if ($ok) {
        audit('reservation.' . $act, $b['ref'], $note);
        flash('success', 'Action effectuée.');
    } else {
        flash('error', 'Action impossible dans l\'état actuel de la réservation.');
    }
    redirect('/admin/reservation?id=' . $b['id']);
}

$u = one('SELECT * FROM users WHERE id = ?', [$b['user_id']]);
$prov = $b['provider_id'] ? one('SELECT * FROM providers WHERE id = ?', [$b['provider_id']]) : null;
$txs = all('SELECT * FROM transactions WHERE booking_id = ? ORDER BY id', [$b['id']]);
$d = json_decode((string) $b['details'], true) ?: [];
$x = universe($b['universe']);
$page = 'Réservation ' . $b['ref'];
$nav = $b['status'] === 'EN_LITIGE' ? 'disputes' : 'bookings';
$labels = ['from' => 'Départ', 'to' => 'Arrivée', 'km' => 'Distance (km)', 'minutes' => 'Durée (min)', 'vehicle' => 'Véhicule', 'driver' => 'Chauffeur', 'offer' => 'Formule', 'formule' => 'Type de maquillage', 'prestation' => 'Prestation', 'personnes' => 'Nombre de personnes', 'qty' => 'Quantité', 'zone' => 'Quartier', 'time' => 'Heure', 'address' => 'Adresse', 'provider' => 'Prestataire', 'type' => 'Type', 'recipient' => 'Destinataire', 'recipient_phone' => 'Tél. destinataire', 'note' => 'Instructions', 'rider' => 'Coursier', 'company' => 'Compagnie', 'class' => 'Classe', 'station' => 'Gare', 'duration' => 'Durée', 'passengers' => 'Passagers', 'passenger_name' => 'Passager', 'seats' => 'Sièges', 'property' => 'Logement', 'checkin' => 'Arrivée', 'checkout' => 'Départ', 'nights' => 'Nuits', 'guests' => 'Voyageurs', 'commune' => 'Commune', 'movein' => 'Entrée dans les lieux', 'quartier' => 'Quartier'];
$labels += ['passenger_names'=>'Noms des passagers','gearbox'=>'Boîte de vitesse','pickup'=>'Prise en charge','gps'=>'Position GPS','start'=>'Début','end'=>'Retour','days'=>'Jours facturés','vehicle_type'=>'Type de véhicule','driver_option'=>'Chauffeur','from_place'=>'Lieu de départ','destination'=>'Destination','seats'=>'Places','motif'=>'Motif','arrival'=>'Arrivée du chauffeur','duration'=>'Durée','load'=>'Adresse de chargement','deliver'=>'Adresse de livraison','when'=>'Date et heure','handling'=>'Manutention','truck_type'=>'Type de camion'];
view('admin/header', compact('page', 'nav'));
?>
<p><a href="/admin/reservations">← Retour aux réservations</a></p>
<div class="grid2">
  <div>
    <div class="panel">
      <div class="panel-h"><h2><?= $x['emoji'] ?> <?= e($b['title']) ?></h2><?= booking_badge($b) ?></div>
      <dl class="kv">
        <dt>Référence</dt><dd class="mono"><?= e($b['ref']) ?></dd>
        <dt>Univers</dt><dd><?= e($x['name']) ?></dd>
        <dt>Date du service</dt><dd><?= fmt_date($b['service_date']) ?></dd>
        <?php foreach ($d as $k => $v): if ($v === '' || $v === null || in_array($k, ['garantie_dommage', 'garantie_dommage_montant'], true)) continue; ?>
          <dt><?= e($labels[$k] ?? $k) ?></dt><dd><?= e(is_array($v) ? implode(', ', $v) : $v) ?></dd>
        <?php endforeach; ?>
        <?php if (!empty($d['garantie_dommage'])): ?><dt> Garantie Dommage</dt><dd><span class="badge badge-amber">Souscrite · <?= fcfa($d['garantie_dommage_montant'] ?? 0) ?></span></dd><?php endif; ?>
        <?php if ($b['seat_no']): ?><dt>Siège</dt><dd>N° <?= (int) $b['seat_no'] ?></dd><?php endif; ?>
        <dt>Créée le</dt><dd><?= fmt_date($b['created_at'], true) ?></dd>
        <dt>Payée le</dt><dd><?= fmt_date($b['paid_at'], true) ?></dd>
        <dt>Clôturée le</dt><dd><?= fmt_date($b['validated_at'], true) ?></dd>
      </dl>
      <?php if ($b['dispute_reason']): ?><div class="alert alert-error mt"><b>Réclamation du client :</b> « <span data-tr-text><?= e($b['dispute_reason']) ?></span> »<?php if (!empty($d['garantie_dommage'])): ?><br><span class="badge badge-amber mt"> Garantie Dommage souscrite (<?= fcfa($d['garantie_dommage_montant'] ?? 0) ?>) : indemnisation ou nouvelle prestation possible</span><?php endif; ?></div><?php endif; ?>
    </div>
    <div class="panel">
      <div class="panel-h"><h2>Mouvements financiers</h2></div>
      <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Date</th><th>Type</th><th>Moyen</th><th>Référence</th><th>Statut</th><th class="num">Montant</th></tr></thead><tbody>
        <?php foreach ($txs as $t): ?>
          <tr><td><?= fmt_date($t['created_at'], true) ?></td><td><span class="ledger-type"><?= e($t['type']) ?></span><small><?= e($t['note']) ?></small></td><td><?= e($t['method']) ?></td><td class="mono small"><?= e($t['reference']) ?></td><td><?= e($t['status']) ?></td><td class="num"><?= fcfa($t['amount']) ?></td></tr>
        <?php endforeach; if (!$txs): ?><tr><td colspan="6" class="muted">Aucun mouvement.</td></tr><?php endif; ?>
      </tbody></table></div>
    </div>
    <?php if ($b['admin_note']): ?><div class="panel"><h2 class="h4">Historique des notes</h2><pre style="white-space:pre-wrap;font-family:inherit;margin:0" class="small"><?= e(trim($b['admin_note'])) ?></pre></div><?php endif; ?>
  </div>
  <div>
    <div class="panel">
      <h2 class="h4">Montants</h2>
      <div class="sum-row"><span>Prestation</span><b><?= fcfa($b['amount']) ?></b></div>
      <?php $gm = (int) (json_decode((string) ($b['details'] ?? ''), true)['garantie_dommage_montant'] ?? 0); ?>
      <?php if ($gm): ?><div class="sum-row"><span> Garantie dommage</span><b><?= fcfa($gm) ?></b></div><?php endif; ?>
      <div class="sum-row"><span>Frais de gestion</span><b><?= fcfa((int) $b['service_fee'] - $gm) ?></b></div>
      <div class="sum-row total"><span>Payé par le client</span><b><?= fcfa($b['total']) ?></b></div>
      <hr>
      <div class="sum-row"><span>Prestation</span><b><?= fcfa($b['amount']) ?></b></div>
      <div class="sum-row"><span>Commission ChapTarif (<?= e(rtrim(rtrim(number_format($b['amount'] > 0 ? (int) $b['commission'] * 100 / (int) $b['amount'] : 0, 1, ',', ''), '0'), ',')) ?> %)</span><b><?= fcfa($b['commission']) ?></b></div>
      <div class="sum-row"><span>Part prestataire</span><b><?= fcfa($b['provider_amount']) ?></b></div>
      <div class="sum-row"><span>Frais de gestion (séparés de la commission)</span><b><?= fcfa((int) $b['service_fee'] - $gm) ?></b></div>
      <div class="sum-row"><span>Paiement</span><b><?= e(payment_methods()[$b['payment_method']][0] ?? '—') ?></b></div>
      <div class="sum-row"><span>Réf. paiement</span><b class="mono small"><?= e($b['payment_ref'] ?: '—') ?></b></div>
      <?php if ($b['release_code'] && $b['status'] === 'BLOQUE'): ?><div class="sum-row"><span>Code client</span><b class="mono"><?= e($b['release_code']) ?></b></div><?php endif; ?>
    </div>
    <div class="panel">
      <h2 class="h4">Client</h2>
      <p><span class="mcode"><?= e(client_code($u)) ?></span> <?php if (!empty($u['id'])): ?><a href="/admin/client?id=<?= (int) $u['id'] ?>"><b><?= e($u['name'] ?? '—') ?></b></a><?php else: ?><b>—</b><?php endif; ?><br><a href="tel:<?= e($u['phone'] ?? '') ?>"><?= e(fmt_phone($u['phone'] ?? '')) ?></a></p>
      <?php if (!empty($u['id'])): ?><p><a class="btn btn-soft btn-sm" href="/admin/chat?u=<?= (int) $u['id'] ?>">✉️ Écrire au client</a></p><?php endif; ?>
      <?php if ($prov): ?><h2 class="h4">Prestataire</h2><p><span class="mcode"><?= e(provider_code($prov)) ?></span> <a href="/admin/prestataire?id=<?= (int) $prov['id'] ?>"><b><?= e($prov['name']) ?></b></a><br><?= e(fmt_phone($prov['phone'])) ?> · versement <?= e($prov['payout_method']) ?> <?= e(fmt_phone($prov['payout_number'])) ?></p><?php endif; ?>
      <?php if ($prov && ($pu = one('SELECT id FROM users WHERE phone = ?', [$prov['phone']]))): ?><p><a class="btn btn-soft btn-sm" href="/admin/chat?u=<?= (int) $pu['id'] ?>">✉️ Écrire au prestataire</a></p><?php endif; ?>
    </div>
    <div class="panel">
      <h2 class="h4">Actions</h2>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
        <label class="fld"><span>Note / motif (journalisé)</span><textarea name="note" rows="2" maxlength="500"></textarea></label>
        <div class="bk-actions">
          <?php if (in_array($b['status'], ['BLOQUE', 'EN_LITIGE'], true)): ?>
            <button class="btn btn-primary btn-sm" name="action" value="release" data-stepup onclick="return confirm('Débloquer les fonds et payer le prestataire ?')">✓ Débloquer & payer le prestataire</button>
            <button class="btn btn-danger btn-sm" name="action" value="refund" data-stepup onclick="return confirm('Rembourser intégralement le client ?')"> Rembourser le client</button>
          <?php endif; ?>
          <?php if ($b['status'] === 'EN_ATTENTE_PAIEMENT'): ?>
            <?php if ($b['payment_ref'] === 'EN_ATTENTE_VALIDATION'): ?><div class="alert alert-warn small" style="margin:0 0 8px"> Le client indique avoir envoyé le paiement. Vérifiez la réception sur votre compte <?= e(payment_methods()[$b['payment_method']][0] ?? 'Mobile Money') ?> avant de valider.</div><?php endif; ?>
            <?php if (payment_mode() === 'simulation' || is_super($me)): ?><button class="btn btn-soft btn-sm" name="action" value="mark_paid" data-stepup onclick="return confirm('Confirmer que le paiement de ' + <?= json_encode(fcfa($b['total'])) ?> + ' a bien été reçu sur votre compte Mobile Money ?')">✓ Confirmer la réception du paiement</button><?php endif; ?>
            <button class="btn btn-ghost btn-sm" name="action" value="cancel">Annuler</button>
          <?php endif; ?>
          <button class="btn btn-ghost btn-sm" name="action" value="note">Ajouter la note</button>
        </div>
      </form>
    </div>
  </div>
</div>
<?php view('admin/footer');
