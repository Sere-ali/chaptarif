<?php
$u = require_client();

if (is_post()) {
    $b = one('SELECT * FROM bookings WHERE id = ? AND user_id = ?', [(int) ($_POST['id'] ?? 0), $u['id']]);
    $act = $_POST['action'] ?? '';
    if ($act === 'profile') {
        q('UPDATE users SET name = ? WHERE id = ?', [mb_substr(trim((string) $_POST['name']), 0, 80), $u['id']]);
        flash('success', 'Profil mis à jour.');
        redirect('/compte');
    }
    if (!$b) redirect('/compte');
    if ($act === 'confirm' && booking_release($b, 'client')) {
        flash('success', 'Merci ! Le prestataire a été payé. Votre avis compte : à bientôt sur ChapTarif.');
    } elseif ($act === 'dispute') {
        $reason = trim((string) ($_POST['reason'] ?? ''));
        if (mb_strlen($reason) < 10) flash('error', 'Décrivez le problème en quelques mots (10 caractères minimum).');
        elseif (booking_dispute($b, $reason)) flash('warn', 'Réclamation enregistrée. Le paiement est gelé : notre équipe vous contacte sous 24h.');
    } elseif ($act === 'cancel_request') {
        // Le client est libre d'annuler : la demande gèle le paiement et arrive chez nous (file « Litiges & réclamations ») pour traitement.
        $reason = trim((string) ($_POST['reason'] ?? ''));
        if (mb_strlen($reason) < 3) $reason = 'Pas de motif précisé';
        if (booking_dispute($b, '[Annulation demandée par le client] ' . $reason)) {
            flash('warn', 'Demande d\'annulation envoyée. Le paiement est gelé : notre équipe la traite sous 24 h.');
            $pu = $b['provider_id'] ? provider_user_id((int) $b['provider_id']) : 0;
            if ($pu) notify_user($pu, 'annulation', 'Annulation demandée', 'Le client demande l\'annulation de la réservation ' . $b['ref'] . '.', '/espace-prestataire?vue=reservation&id=' . (int) $b['id'], (int) $b['id']);
        }
    } elseif ($act === 'pay' && $b['status'] === 'EN_ATTENTE_PAIEMENT') {
        // Déjà payé chez SasPay mais pas encore enregistré : on le constate au lieu de faire repayer le client.
        if (payment_mode() === 'saspay' && payment_verify($b)) {
            booking_mark_paid($b, 'SP-' . $b['payment_ref']);
            redirect('/compte?ref=' . urlencode($b['ref']) . '&paid=1');
        }
        $init = payment_init($b, $u);
        if ($init['ok']) redirect($init['url']);
        flash('error', $init['error']);
    } elseif ($act === 'review') {
        $err = review_submit($b, 'client', (int) $u['id'], (int) ($_POST['rating'] ?? 0), (string) ($_POST['comment'] ?? ''), (array) ($_POST['tags'] ?? []));
        if ($err) flash('error', $err);
        else flash('success', 'Merci ! Votre avis a été envoyé. Il sera visible sur le profil du prestataire après validation par ChapTarif.');
    } elseif ($act === 'cancel' && booking_cancel($b)) {
        flash('info', 'Réservation annulée.');
    }
    redirect('/compte?ref=' . urlencode($b['ref']));
}

// Filet de sécurité : un paiement SasPay réussi mais pas encore enregistré (notification manquée) est constaté ici.
if (payment_mode() === 'saspay') {
    foreach (all("SELECT * FROM bookings WHERE user_id = ? AND status = 'EN_ATTENTE_PAIEMENT' AND payment_ref IS NOT NULL AND payment_ref <> '' AND created_at > ? ORDER BY id DESC LIMIT 3", [$u['id'], date('Y-m-d H:i:s', time() - 3 * 86400)]) as $pb) {
        if (payment_verify($pb)) booking_mark_paid($pb, 'SP-' . $pb['payment_ref']);
    }
}
$bookings = all("SELECT b.*, p.name AS provider_name FROM bookings b LEFT JOIN providers p ON p.id = b.provider_id WHERE b.user_id = ? AND b.status <> 'ANNULE' ORDER BY b.id DESC LIMIT 100", [$u['id']]);
$hl = (string) ($_GET['ref'] ?? '');
$title = 'Mes réservations';
$active = 'account';
view('layout/header', compact('title', 'active'));
?>
<section class="section-tight">
  <div class="container narrow-2">
    <?php if (isset($_GET['paid'])): ?>
      <div class="paid-banner reveal"><span></span><div><b>Paiement reçu, fonds sécurisés !</b><p>Votre argent est bloqué sur le compte séquestre ChapTarif. Il ne sera versé qu'après votre confirmation. Votre code de validation à remettre au prestataire se trouve ci-dessous, dans le bloc de votre réservation.</p></div></div>
    <?php endif; ?>
    <div class="acc-head">
      <div><h1 class="h2">Mes réservations</h1><?php if (client_code($u)): ?><p class="acc-no"><span class="mcode">N° client <?= e(client_code($u)) ?></span></p><?php endif; ?><?php if (!empty($u['name'])): ?><p class="acc-name"><?= e($u['name']) ?></p><?php endif; ?></div>
      <?php if (val('SELECT 1 FROM providers WHERE phone = ?', [$u['phone'] ?? ''])): ?><a class="btn btn-primary btn-sm" href="/espace-prestataire">💼 Espace pro →</a><?php endif; ?>
    </div>

    <?php if (!$bookings): ?>
      <div class="empty"><div class="empty-ico"></div><h2 class="h3">Aucune réservation pour l'instant</h2><p>Comparez et réservez votre premier service en 3 clics.</p><a class="btn btn-primary" href="/#m-cats">Découvrir les services</a></div>
    <?php endif; ?>

    <div class="bk-list">
    <?php foreach ($bookings as $b): $x = universe($b['universe']); $d = json_decode((string) $b['details'], true) ?: []; ?>
      <article class="bk card <?= $hl === $b['ref'] ? 'hl' : '' ?>" id="<?= e($b['ref']) ?>" style="--c:<?= $x['color'] ?>;--bg:<?= $x['bg'] ?>">
        <div class="bk-top">
          <span class="sum-ico"><?= $x['emoji'] ?></span>
          <div class="bk-title"><small><?= e($x['name']) ?> · <span class="mono"><?= e($b['ref']) ?></span></small><b><?= e($b['title']) ?></b><small> <?= fmt_date($b['service_date']) ?><?= !empty($d['time']) ? ' à ' . e($d['time']) : '' ?></small></div>
          <div class="bk-amt"><b><?= fcfa($b['total']) ?></b><?= booking_badge($b) ?></div>
        </div>

        <?php if ($b['status'] === 'BLOQUE'): ?>
          <div class="bk-escrow">
            <div class="timeline"><span class="t-done">Payé</span><span class="t-done">Fonds bloqués</span><span class="t-on"><?= in_array($b['universe'], ['cars', 'covoiturage'], true) ? 'Embarquement' : 'Service en cours' ?></span><span>Versement au prestataire</span></div>
            <?php if (in_array($b['universe'], ['cars', 'covoiturage'], true)): ?>
              <a class="btn btn-primary" href="/billet?ref=<?= urlencode($b['ref']) ?>"> Afficher mon E-billet</a>
            <?php else: ?>
              <div class="code-box"><span> Votre code de validation à 4 chiffres<br>À remettre au prestataire <em>uniquement une fois le service terminé</em> pour qu'il reçoive son paiement</span><b class="mono"><?= e($b['release_code']) ?></b></div>
              <?php if (!empty($b['provider_name'])): ?><p class="muted small">Prestataire : <b><?= e($b['provider_name']) ?></b> · <a href="/chat?pour=<?= (int) $b['id'] ?>">Écrire au prestataire</a></p><?php endif; ?>
              <?php if (!empty($d['garantie_dommage'])): ?><p class="muted small"> <b>Garantie Dommage active</b> sur cette commande : en cas de problème, indemnisation ou nouvelle prestation possible.</p><?php endif; ?>
              <div class="bk-actions">
                <form method="post" data-confirm="Confirmez-vous que le service a bien été réalisé ? Le prestataire sera payé immédiatement."><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $b['id'] ?>"><button name="action" value="confirm" class="btn btn-primary">✓ Confirmer la fin du travail</button></form>
                <button class="btn btn-ghost" data-toggle="#dsp<?= (int) $b['id'] ?>"> Signaler un problème</button>
                <button class="btn btn-ghost" data-toggle="#cnl<?= (int) $b['id'] ?>">✕ Annuler ma réservation</button>
              </div>
            <?php endif; ?>
            <form method="post" class="dispute" id="cnl<?= (int) $b['id'] ?>" hidden><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
              <label class="fld"><span>Pourquoi annulez-vous ? (facultatif)</span><textarea name="reason" rows="2" maxlength="300" placeholder="Ex. changement de programme…"></textarea></label>
              <button name="action" value="cancel_request" class="btn btn-danger" onclick="return confirm('Envoyer la demande d\'annulation de cette réservation ?')">Envoyer ma demande d'annulation</button>
            </form>
            <form method="post" class="dispute" id="dsp<?= (int) $b['id'] ?>" hidden><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
              <label class="fld"><span>Que s'est-il passé ?</span><textarea name="reason" rows="3" required minlength="10" placeholder="Ex. le prestataire ne s'est pas présenté, travail non conforme…"></textarea></label>
              <button name="action" value="dispute" class="btn btn-danger">Ouvrir une réclamation (gèle le paiement)</button>
            </form>
          </div>
        <?php elseif ($b['status'] === 'EN_ATTENTE_PAIEMENT' && $b['payment_ref'] === 'EN_ATTENTE_VALIDATION'): ?>
          <div class="alert alert-warn small"> Paiement déclaré : notre équipe vérifie la réception sur <?= e(payment_methods()[$b['payment_method']][0] ?? 'Mobile Money') ?> et confirmera votre réservation très bientôt.</div>
          <div class="bk-actions">
            <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $b['id'] ?>"><button name="action" value="cancel" class="btn btn-ghost">Annuler</button></form>
          </div>
        <?php elseif ($b['status'] === 'EN_ATTENTE_PAIEMENT'): ?>
          <div class="bk-actions">
            <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $b['id'] ?>"><button name="action" value="pay" class="btn btn-primary">Finaliser le paiement</button></form>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $b['id'] ?>"><button name="action" value="cancel" class="btn btn-ghost">Annuler</button></form>
          </div>
        <?php elseif ($b['status'] === 'EN_LITIGE'): ?>
          <?php if (str_starts_with((string) $b['dispute_reason'], '[Annulation')): ?><div class="alert alert-warn small">Demande d'annulation envoyée : notre équipe la traite sous 24 h. Le paiement reste gelé jusqu'à sa décision (remboursement en cas d'acceptation).</div>
          <?php else: ?><div class="alert alert-error small">Réclamation en cours d'examen : « <?= e($b['dispute_reason']) ?> ». Le paiement reste gelé jusqu'à la décision de notre équipe.</div><?php endif; ?>
        <?php elseif ($b['status'] === 'VALIDE'): $rv = $b['provider_id'] ? review_get((int) $b['id'], 'client') : null; ?>
          <div class="rv-done"><span class="rv-chk">✓</span><span><b>Prestation terminée</b><small>Votre service a été validé.</small></span></div>
          <?php if (in_array($b['universe'], ['cars', 'covoiturage'], true)): ?><a class="btn btn-soft btn-sm" href="/billet?ref=<?= urlencode($b['ref']) ?>">Voir le billet</a><?php endif; ?>
          <?php if ($b['provider_id'] && $rv): ?>
            <div class="rv-mine"><b>Votre avis</b> <?= review_stars_html((int) $rv['rating']) ?><?php if ($rv['comment']): ?><p>« <?= e($rv['comment']) ?> »</p><?php endif; ?><small class="muted"><?= $rv['status'] === 'published' ? '✓ Publié sur le profil du prestataire' : ($rv['status'] === 'rejected' ? 'Non publié' : '⏳ En attente de validation par ChapTarif') ?></small></div>
          <?php elseif ($b['provider_id']): ?>
            <div class="rv-box"><p class="rv-q">⭐ Êtes-vous satisfait de la prestation ?</p>
              <button type="button" class="btn btn-primary" data-toggle="#rv<?= (int) $b['id'] ?>">Donner mon avis</button>
              <div id="rv<?= (int) $b['id'] ?>" <?= $hl === $b['ref'] ? '' : 'hidden' ?>><?= review_form('client', '/compte', ['id' => (int) $b['id'], 'action' => 'review']) ?></div></div>
          <?php endif; ?>
        <?php endif; ?>
      </article>
    <?php endforeach; ?>
    </div>

    <details class="card mt"><summary><b>Mon profil</b></summary>
      <form method="post" class="mt"><?= csrf_field() ?><input type="hidden" name="action" value="profile">
        <label class="fld"><span>Nom et prénom</span><input name="name" value="<?= e($u['name']) ?>" maxlength="80"></label>
        <button class="btn btn-soft">Enregistrer</button>
      </form>
    </details>
  </div>
</section>
<?php view('layout/footer', compact('active'));
