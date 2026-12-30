<?php
// Espace prestataire : le prestataire gère son profil et publie lui-même ses annonces (validées par l'équipe).
$me = current_user();
if (!$me) redirect('/devenir-prestataire#connexion');
$mine = all('SELECT * FROM providers WHERE phone = ? ORDER BY id', [$me['phone']]);
$U = universes();
$units = ['séance', 'heure', 'jour', 'pièce', 'forfait', 'nuit', 'trajet', 'personne'];
const PS_MAX_LISTINGS = 20;

// Sécurité : l'empreinte est obligatoire avant l'envoi du dossier.
if ($mine && array_filter($mine, fn($p) => $p['kyc_status'] === 'incomplete')) {
    if (!provider_promote_pending($me)) { $_SESSION['after_signup'] = '/espace-prestataire'; redirect('/cle-de-securite?pro=1'); }
    $mine = all('SELECT * FROM providers WHERE phone = ? ORDER BY id', [$me['phone']]);
}
// Tant que le dossier n'est pas validé par l'équipe, l'espace n'est pas accessible.
if ($mine && !array_filter($mine, fn($p) => in_array($p['kyc_status'], ['verified', 'rejected'], true))) {
    $title = 'Veuillez patienter';
    view('layout/header', compact('title'));
    ?>
    <section class="section auth-wrap" style="padding-left:16px;padding-right:16px;overflow-x:hidden"><div class="auth-card card sec-card" style="text-align:center;box-sizing:border-box;width:100%;max-width:440px;margin:0 auto">
      <div style="font-size:54px">⏳</div>
      <h1 class="h2 center">Veuillez patienter svp</h1>
      <p class="center muted">Votre dossier est en cours de vérification par notre équipe (sous 24 à 48 h). Votre espace prestataire s'ouvrira dès qu'il sera validé.</p>
      <a class="btn btn-soft btn-block btn-lg" href="/contact">Contacter le support</a>
      <a class="btn btn-ghost btn-block btn-lg" style="margin-top:10px" href="/">Retour à l'accueil</a>
    </div></section>
    <?php
    view('layout/footer');
    exit;
}

if (is_post() && $mine) {
    $ids = array_map(fn($p) => (int) $p['id'], $mine);
    $pid = (int) ($_POST['provider_id'] ?? 0);
    if (!in_array($pid, $ids, true)) { flash('error', 'Profil introuvable.'); redirect('/espace-prestataire'); }
    $act = (string) ($_POST['action'] ?? '');
    $back = '/espace-prestataire?vue=activites&espace=' . $pid;

    if ($act === 'profile') {
        $data = [
            'name' => mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 80),
            'bio' => mb_substr(trim((string) ($_POST['bio'] ?? '')), 0, 400),
            'vehicle' => mb_substr(trim((string) ($_POST['vehicle'] ?? '')), 0, 80),
        ];
        if (in_array($_POST['commune'] ?? '', communes(), true)) $data['commune'] = $_POST['commune'];
        if (mb_strlen($data['name']) < 3) { flash('error', 'Indiquez un nom d\'au moins 3 caractères.'); redirect($back); }
        if (!empty($_FILES['photo']['name'])) {
            $r = cld_upload($_FILES['photo'], 'chaptarif/prestataires');
            if (!$r['ok'] || ($r['format'] ?? '') === 'pdf') { flash('error', 'Photo : ' . ($r['ok'] ? 'format image requis (JPG, PNG, WEBP).' : $r['error'])); redirect($back); }
            $data['photo_url'] = $r['url'];
            $pd = provider_docs(one('SELECT * FROM providers WHERE id = ?', [$pid]) ?: []);
            $pd['photo'] = $r['public_id'] . '.' . $r['format'];
            $data['docs'] = json_encode($pd, JSON_UNESCAPED_SLASHES);
        }
        update('providers', $pid, $data);
        audit('provider.self_update', 'provider#' . $pid);
        flash('success', 'Profil enregistré.');
        redirect('/espace-prestataire?vue=parametres&espace=' . $pid);
    } elseif ($act === 'docs') {
        // Dossier d'inscription : tant qu'il n'est pas validé, le prestataire peut ajouter ou remplacer ses pièces.
        $pv = one('SELECT * FROM providers WHERE id = ?', [$pid]);
        if ($pv['kyc_status'] === 'verified') { flash('error', 'Votre dossier est déjà validé : pour changer une pièce, écrivez-nous via le chat.'); redirect('/espace-prestataire?vue=documents&espace=' . $pid); }
        $pd = provider_docs($pv); $DL = kyc_doc_labels(); $n = 0; $upd = [];
        foreach (kyc_docs_required($pv['universe']) as $dk) {
            if (empty($_FILES[$dk]['name'])) continue;
            $r = $dk === 'photo' ? cld_upload($_FILES[$dk], 'chaptarif/prestataires') : cld_upload($_FILES[$dk], 'chaptarif/kyc', 'authenticated');
            if (!$r['ok']) { flash('error', $DL[$dk][0] . ' : ' . $r['error']); continue; }
            if ($dk === 'photo' && ($r['format'] ?? '') === 'pdf') { flash('error', 'Photo d’identité : envoyez une photo (JPG, PNG), pas un PDF.'); continue; }
            $pd[$dk] = $r['public_id'] . '.' . $r['format']; $n++;
            if ($dk === 'photo') $upd['photo_url'] = $r['url'];
            if (in_array($dk, ['cni_recto', 'cni_rep_recto', 'cni_proprio_recto'], true)) $upd['cni_public_id'] = $pd[$dk];
            if ($dk === 'casier') $upd['casier_public_id'] = $pd[$dk];
            if ($dk === 'permis') $upd['permis_public_id'] = $pd[$dk];
            if ($dk === 'carte_grise') $upd['vehicule_public_id'] = $pd[$dk];
        }
        if ($n) {
            $upd['docs'] = json_encode($pd, JSON_UNESCAPED_SLASHES);
            if ($pv['kyc_status'] === 'rejected') $upd['kyc_status'] = 'pending';
            update('providers', $pid, $upd);
            audit('provider.docs_update', $pv['name'] . ' #' . $pid, ['documents' => $n]);
            flash('success', $n > 1 ? $n . ' documents enregistrés. Notre équipe vérifie votre dossier.' : 'Document enregistré. Notre équipe vérifie votre dossier.');
        } elseif (!has_flash('error')) flash('error', 'Choisissez au moins un document à envoyer.');
        redirect('/espace-prestataire?vue=documents&espace=' . $pid);
    } elseif ($act === 'unavail_add') {
        $f = (string) ($_POST['date_from'] ?? ''); $t2 = (string) ($_POST['date_to'] ?? '') ?: $f;
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $f) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $t2) || $t2 < $f) { flash('error', 'Choisissez une période valide (la fin ne peut pas précéder le début).'); redirect('/espace-prestataire?vue=disponibilite&espace=' . $pid); }
        if ((int) val('SELECT COUNT(*) FROM provider_unavail WHERE provider_id = ?', [$pid]) >= 60) { flash('error', 'Maximum 60 périodes : supprimez les plus anciennes.'); redirect('/espace-prestataire?vue=disponibilite&espace=' . $pid); }
        insert('provider_unavail', ['provider_id' => $pid, 'date_from' => $f, 'date_to' => $t2, 'note' => mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 80), 'created_at' => now()]);
        audit('provider.unavail_add', 'provider#' . $pid, "$f → $t2");
        flash('success', 'Période d’indisponibilité enregistrée.');
        redirect('/espace-prestataire?vue=disponibilite&espace=' . $pid);
    } elseif ($act === 'unavail_del') {
        q('DELETE FROM provider_unavail WHERE id = ? AND provider_id = ?', [(int) ($_POST['id'] ?? 0), $pid]);
        flash('success', 'Période supprimée.');
        redirect('/espace-prestataire?vue=disponibilite&espace=' . $pid);
    } elseif ($act === 'svc_save') {
        $sid = (int) ($_POST['service_id'] ?? 0);
        $old = $sid ? one('SELECT * FROM provider_services WHERE id = ? AND provider_id = ?', [$sid, $pid]) : null;
        if ($sid && !$old) { flash('error', 'Annonce introuvable.'); redirect($back); }
        $t = mb_substr(trim((string) ($_POST['title'] ?? '')), 0, 80);
        $d = mb_substr(trim((string) ($_POST['description'] ?? '')), 0, 600);
        $priceRaw = preg_replace('/\D/', '', (string) ($_POST['price'] ?? ''));
        $price = $priceRaw === '' ? null : min((int) $priceRaw, 10000000);
        $schema = listing_schema((string) val('SELECT universe FROM providers WHERE id = ?', [$pid]));
        $unit = in_array($_POST['unit'] ?? '', $schema['units'], true) ? $_POST['unit'] : null;
        [$attrs, $attrErr] = listing_collect((string) val('SELECT universe FROM providers WHERE id = ?', [$pid]), (array) ($_POST['a'] ?? []));
        if ($attrErr) { flash('error', $attrErr); redirect($back); }
        if (mb_strlen($t) < 3) { flash('error', 'Donnez un titre à votre annonce (3 caractères minimum).'); redirect($back); }
        if (!$old && (int) val('SELECT COUNT(*) FROM provider_services WHERE provider_id = ?', [$pid]) >= PS_MAX_LISTINGS) { flash('error', 'Maximum ' . PS_MAX_LISTINGS . ' annonces par profil.'); redirect($back); }
        $photo = $old['photo_url'] ?? null;
        if (!empty($_FILES['photo']['name'])) {
            $r = cld_upload($_FILES['photo'], 'chaptarif/annonces');
            if (!$r['ok'] || ($r['format'] ?? '') === 'pdf') { flash('error', 'Photo : ' . ($r['ok'] ? 'format image requis (JPG, PNG, WEBP).' : $r['error'])); redirect($back); }
            $photo = $r['url'];
        }
        $row = ['title' => $t, 'description' => $d, 'price' => $price, 'unit' => $unit, 'photo_url' => $photo, 'attrs' => $attrs ? json_encode($attrs, JSON_UNESCAPED_UNICODE) : null, 'status' => 'pending', 'reject_reason' => null, 'updated_at' => now()];
        if ($old) { update('provider_services', $sid, $row); audit('provider.listing_edit', 'provider#' . $pid, $t); }
        else {
            $row += ['provider_id' => $pid, 'active' => 1, 'sort' => (int) val('SELECT COALESCE(MAX(sort),0)+1 FROM provider_services WHERE provider_id = ?', [$pid]), 'created_at' => now()];
            insert('provider_services', $row); audit('provider.listing_add', 'provider#' . $pid, $t);
        }
        flash('success', 'Annonce envoyée pour validation. Elle sera visible sur le site dès qu\'elle est approuvée par notre équipe.');
    } elseif ($act === 'review_client') {
        $bk = one('SELECT * FROM bookings WHERE id = ? AND provider_id = ?', [(int) ($_POST['id'] ?? 0), $pid]);
        $err = $bk ? review_submit($bk, 'prestataire', (int) $me['id'], (int) ($_POST['rating'] ?? 0), (string) ($_POST['comment'] ?? ''), (array) ($_POST['tags'] ?? [])) : 'Réservation introuvable.';
        if ($err) flash('error', $err); else flash('success', 'Merci ! Votre avis sur le client a été enregistré. Il sera examiné par ChapTarif.');
        redirect('/espace-prestataire?vue=reservations&t=finies&espace=' . $pid);
    } elseif (in_array($act, ['svc_toggle', 'svc_delete'], true)) {
        $sid = (int) ($_POST['service_id'] ?? 0);
        $svc = one('SELECT * FROM provider_services WHERE id = ? AND provider_id = ?', [$sid, $pid]);
        if ($svc) {
            if ($act === 'svc_delete') { q('DELETE FROM provider_services WHERE id = ?', [$sid]); flash('success', 'Annonce supprimée.'); }
            else { update('provider_services', $sid, ['active' => $svc['active'] ? 0 : 1]); flash('success', $svc['active'] ? 'Annonce masquée du site.' : 'Annonce de nouveau visible.'); }
            audit('provider.' . $act, 'provider#' . $pid, $svc['title']);
        }
    }
    redirect($back);
}

$title = 'Mon espace prestataire';
$active = 'pro';
$editId = (int) ($_GET['edit'] ?? 0);
$vue = (string) ($_GET['vue'] ?? '');
$providerMode = true;
$mineIds = array_map(fn($p) => (int) $p['id'], $mine);
$espaceId = (int) ($_GET['espace'] ?? 0);
if ($espaceId && in_array($espaceId, $mineIds, true)) $_SESSION['pro_espace'] = $espaceId; else $espaceId = (int) ($_SESSION['pro_espace'] ?? 0);
if (!in_array($espaceId, $mineIds, true)) $espaceId = $mineIds[0] ?? 0;
$p = null; foreach ($mine as $mp) if ((int) $mp['id'] === $espaceId) $p = $mp;
$multi = count($mine) > 1;
$isTransport = $p && in_array($p['universe'], domaine('transport')['keys'], true);
$inIds = $mineIds ? implode(',', $mineIds) : '0';
$mois = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
$fd = fn($d) => $d ? (int) date('j', strtotime((string) $d)) . ' ' . $mois[(int) date('n', strtotime((string) $d)) - 1] . ' ' . date('Y', strtotime((string) $d)) : '';
$ico = fn($n) => [
    'cal' => '<svg viewBox="0 0 24 24"><rect x="4" y="5" width="16" height="16" rx="3"/><path d="M4 10h16M9 3v4M15 3v4"/></svg>',
    'coins' => '<svg viewBox="0 0 24 24"><ellipse cx="9" cy="7" rx="6" ry="3"/><path d="M3 7v5c0 1.7 2.7 3 6 3s6-1.3 6-3V7M3 12v5c0 1.7 2.7 3 6 3s6-1.3 6-3"/><path d="M15 5.3c3 .2 6 1.4 6 2.9v9c0 1.7-2.7 3-6 3"/></svg>',
    'layers' => '<svg viewBox="0 0 24 24"><path d="m12 3 9 5-9 5-9-5z"/><path d="m3 13 9 5 9-5M3 17.5l9 5 9-5" opacity=".0"/><path d="m3 12.5 9 5 9-5"/></svg>',
    'gear' => '<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3h0a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5h0a1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8v0a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/></svg>',
    'doc' => '<svg viewBox="0 0 24 24"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h6"/></svg>',
    'star' => '<svg viewBox="0 0 24 24"><path d="m12 3.500 2.600 5.400 5.900.8-4.300 4.100 1 5.900-5.200-2.800-5.200 2.800 1-5.900-4.300-4.100 5.900-.8z"/></svg>',
    'shop' => '<svg viewBox="0 0 24 24"><path d="M4 9 5.5 4h13L20 9M4 9v11h16V9M4 9c0 1.7 1.3 2.5 2.7 2.5S9.3 10.7 9.3 9c0 1.700 1.300 2.500 2.700 2.500s2.700-.8 2.700-2.500c0 1.700 1.300 2.500 2.700 2.500S20 10.700 20 9"/><path d="M9.500 20v-4.500h5V20"/></svg>',
][$n] ?? '';
$chev = '<svg class="psn-chev" viewBox="0 0 24 24"><path d="m9 6 6 6-6 6"/></svg>';
$proUnread = $mine ? (int) val("SELECT COUNT(*) FROM chat_messages WHERE user_id = ? AND sender = 'admin' AND read_by_user = 0", [$me['id']]) : 0;
$vues = ['', 'notifications', 'reservation', 'reservations', 'profil', 'revenus', 'activites', 'disponibilite', 'parametres', 'documents', 'avis'];
if (!in_array($vue, $vues, true)) $vue = '';
$rateBox = function (array $b) {
    if (($b['status'] ?? '') !== 'VALIDE' || empty($b['user_id'])) return '';
    $rv = review_get((int) $b['id'], 'prestataire');
    ob_start();
    if ($rv): ?>
      <div class="rv-mine"><b>Votre avis sur le client</b> <?= review_stars_html((int) $rv['rating']) ?><?php if ($rv['comment']): ?><p>« <?= e($rv['comment']) ?> »</p><?php endif; ?><small class="muted"><?= $rv['status'] === 'published' ? '✓ Validé par ChapTarif' : ($rv['status'] === 'rejected' ? 'Non retenu' : '⏳ En attente de validation') ?></small></div>
    <?php else: ?>
      <div class="rv-box"><p class="rv-q">⭐ Notez ce client</p>
        <button type="button" class="btn btn-primary" data-toggle="#rvp<?= (int) $b['id'] ?>">Donner mon avis</button>
        <div id="rvp<?= (int) $b['id'] ?>" hidden><?= review_form('prestataire', '/espace-prestataire', ['id' => (int) $b['id'], 'action' => 'review_client', 'provider_id' => (int) $b['provider_id']]) ?></div></div>
    <?php endif;
    return (string) ob_get_clean();
};
$pushBox = function () use ($me) {
    $on = push_devices((int) $me['id']) > 0;
    ob_start(); ?>
      <div class="psn-push" data-push data-key="<?= e(vapid_public()) ?>" data-csrf="<?= e(csrf_token()) ?>">
        <b>🔔 Notifications sur ce téléphone</b>
        <p>Recevez chaque nouvelle réservation en alerte, <u>sans SMS</u>, même quand l’application est fermée.</p>
        <?php if (push_enabled()): ?><button type="button" class="btn btn-primary" data-push-btn><?= $on ? 'Réactiver sur cet appareil' : 'Activer les notifications' ?></button><?php else: ?><p class="psn-pmsg ko">Notifications bientôt disponibles.</p><?php endif; ?>
        <p data-push-msg class="psn-pmsg"></p>
        <?php if ($on): ?><small>✓ <?= push_devices((int) $me['id']) ?> appareil(s) enregistré(s)</small><?php endif; ?>
      </div>
    <?php return ob_get_clean(); };
$unreadN = (int) val('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL', [$me['id']]);
view('layout/header', compact('title', 'active', 'providerMode'));
?>
<section class="section-tight ps psn">
  <div class="container" style="max-width:900px">
    <?php if (!$mine): ?>
      <div class="card"><h2 class="h3">Vous n'êtes pas encore prestataire</h2>
        <p>Aucun dossier n'est associé au numéro <b><?= e(fmt_phone($me['phone'])) ?></b>. Déposez votre candidature (gratuite), puis revenez ici.</p>
        <a class="btn btn-primary" href="/devenir-prestataire">Devenir prestataire</a></div>
    <?php elseif ($vue === ''): ?>
      <h1 class="psn-hi">Bonjour,<br><?= e($p['name']) ?> <span>👋</span></h1>
      <p class="psn-sub">Gérez vos réservations, vos prestations et vos revenus sur ChapTarif.</p>
      <a class="psn-card psn-g" href="/espace-prestataire?vue=reservations"><i class="psn-ic"><?= $ico('cal') ?></i><span><b>Mes réservations</b><small>Consulter et gérer mes réservations</small></span><?= $chev ?></a>
      <a class="psn-card" href="/espace-prestataire?vue=revenus"><i class="psn-ic psn-y"><?= $ico('coins') ?></i><span><b>Mes revenus</b><small>Suivre mes gains et versements</small></span><?= $chev ?></a>
      <a class="psn-perso" href="/compte"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-7 8-7s8 3 8 7"/></svg>Espace personnel <span aria-hidden="true">→</span></a>
      <?php if (push_enabled() && !push_devices((int) $me['id'])): ?><a class="psn-note" href="/espace-prestataire?vue=notifications">🔔 Activez les notifications pour recevoir vos réservations sans SMS →</a><?php endif; ?>
      <?php if ($p['kyc_status'] !== 'verified'): ?>
        <a class="psn-note" href="/espace-prestataire?vue=documents"><?= $p['kyc_status'] === 'rejected' ? '⚠ Votre dossier est à corriger : voir mes documents →' : '⏳ Votre dossier est en cours de vérification (24 à 48 h) →' ?></a>
      <?php endif; ?>

    <?php elseif ($vue === 'notifications'):
        $f = in_array($_GET['f'] ?? '', ['reservation', 'message'], true) ? $_GET['f'] : '';
        $ns = all('SELECT * FROM notifications WHERE user_id = ?' . ($f ? ' AND kind = ?' : '') . ' ORDER BY id DESC LIMIT 60', $f ? [$me['id'], $f] : [$me['id']]);
        q('UPDATE notifications SET read_at = ? WHERE user_id = ? AND read_at IS NULL', [now(), $me['id']]); ?>
      <a class="psn-back" href="/espace-prestataire">← Accueil</a>
      <h1 class="psn-h1">Notifications</h1>
      <div class="psn-tabs"><a class="<?= $f === '' ? 'on' : '' ?>" href="?vue=notifications">Toutes</a><a class="<?= $f === 'reservation' ? 'on' : '' ?>" href="?vue=notifications&amp;f=reservation">Réservations</a><a class="<?= $f === 'message' ? 'on' : '' ?>" href="?vue=notifications&amp;f=message">Messages</a></div>
      <?php if (!$ns): ?><p class="psn-empty">Aucune notification pour le moment.</p><?php endif; ?>
      <?php foreach ($ns as $n): $ic = ['reservation' => 'cal', 'versement' => 'coins', 'message' => 'chat'][$n['kind']] ?? 'cal'; $new = !$n['read_at']; ?>
        <a class="psn-nt <?= $new ? 'new' : '' ?>" href="<?= e($n['url'] ?: '/espace-prestataire') ?>"><i class="psn-ic <?= $n['kind'] === 'versement' ? 'psn-y' : '' ?>"><?= $ic === 'chat' ? '<svg viewBox="0 0 24 24"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/></svg>' : $ico($ic) ?></i>
          <span><b><?= e($n['title']) ?></b><small><?= nl2br(e((string) $n['body'])) ?></small></span><em><?= e(time_ago((string) $n['created_at'])) ?></em></a>
      <?php endforeach; ?>
      <h2 class="psn-h2">Modes de notification</h2>
      <?= $pushBox() ?>
      <p class="psn-fine">Notification WhatsApp (en option) : pas encore disponible. Les notifications de l’application restent le mode recommandé.</p>

    <?php elseif ($vue === 'reservation'):
        $rb = one("SELECT b.*, pr.commune, cu.name AS cname, cu.phone AS cphone FROM bookings b JOIN providers pr ON pr.id = b.provider_id LEFT JOIN users cu ON cu.id = b.user_id WHERE b.id = ? AND b.provider_id IN ($inIds) AND b.paid_at IS NOT NULL", [(int) ($_GET['id'] ?? 0)]); ?>
      <a class="psn-back" href="/espace-prestataire?vue=notifications">← Notifications</a>
      <h1 class="psn-h1">Détail de la réservation</h1>
      <?php if (!$rb): ?><p class="psn-empty">Réservation introuvable.</p><?php else: $d = json_decode((string) ($rb['details'] ?? ''), true) ?: []; $bx = $U[$rb['universe']] ?? ['emoji' => '']; ?>
        <div class="psn-conf"><span class="psn-chk">✓</span><span><b><?= $rb['status'] === 'EN_LITIGE' ? 'Réservation en vérification' : 'Réservation confirmée' ?></b><small>Nouvelle prestation</small></span></div>
        <div class="psn-bk" style="box-shadow:none;border:0;padding-left:0"><i class="psn-ic"><?= ($bx['emoji'] ?? '') !== '' ? $bx['emoji'] : $ico('cal') ?></i><div class="psn-bk-b" style="border:0"><b style="font-size:1.3rem"><?= e($rb['title']) ?></b></div></div>
        <?php $pl = place_links($d, (string) $rb['commune']); $lab = booking_detail_labels(); $skip = ['garantie_dommage', 'garantie_dommage_montant', 'gps', 'time', 'address', 'zone', 'pickup']; ?>
        <div class="psn-info">
          <div><?= $ico('cal') ?><span>Date : <?= $rb['service_date'] ? e($fd($rb['service_date'])) : 'à confirmer' ?></span></div>
          <div><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg><span>Heure : <?= e($d['time'] ?? ($d['arrival'] ?? 'à confirmer')) ?></span></div>
          <div><svg viewBox="0 0 24 24"><path d="M12 21s7-6.1 7-11a7 7 0 1 0-14 0c0 4.9 7 11 7 11z"/><circle cx="12" cy="10" r="2.5"/></svg><span>Lieu : <?php if ($pl['maps']): ?><a href="<?= e($pl['maps']) ?>" target="_blank" rel="noopener" style="color:#0B5FCC;text-decoration:underline;font-weight:700"><?= e($pl['text'] ?: 'Voir sur la carte') ?></a><?php else: ?><?= e($pl['text']) ?><?php endif; ?></span></div>
          <?php if ($pl['maps']): ?><div class="psn-go"><a class="btn btn-soft btn-sm" href="<?= e($pl['maps']) ?>" target="_blank" rel="noopener">🧭 Google Maps</a><?php if ($pl['yango']): ?> <a class="btn btn-soft btn-sm" href="<?= e($pl['yango']) ?>">🚕 Yango</a><?php endif; ?></div><?php endif; ?>
          <?php foreach ($d as $k => $v): if ($v === '' || $v === null || in_array($k, $skip, true) || is_array($v)) continue; ?><div><span style="width:24px;flex:none"></span><span><?= e($lab[$k] ?? ucfirst((string) $k)) ?> : <b><?= e($v) ?></b></span></div><?php endforeach; ?>
          <?php if (!empty($d['garantie_dommage'])): ?><div><span style="width:24px;flex:none"></span><span>Garantie Dommage souscrite</span></div><?php endif; ?>
        </div>
        <div class="psn-info" style="margin-top:12px">
          <div><svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-7 8-7s8 3 8 7"/></svg><span>Client : <b><?= e($rb['cname'] ?: 'Client') ?></b></span></div>
          <?php if (!empty($rb['cphone'])): ?><div><span style="width:24px;flex:none">📞</span><span><a href="tel:<?= e(preg_replace('/[^\d+]/', '', (string) $rb['cphone'])) ?>" style="color:#0B5FCC;font-weight:700"><?= e($rb['cphone']) ?></a></span></div><?php endif; ?>
          <div><span style="width:24px;flex:none">#</span><span>N° <b><?= e($rb['ref']) ?></b></span></div>
          <div><?= $ico('coins') ?><span>Pour vous : <b><?= fcfa($rb['provider_amount']) ?></b></span></div>
        </div>
        <?php if (in_array($rb['status'], ['BLOQUE'], true) && !in_array($rb['universe'], ['cars', 'covoiturage'], true)): ?>
        <form method="post" action="/prestataire/valider" class="psn-code"><?= csrf_field() ?><input type="hidden" name="ref" value="<?= e($rb['ref']) ?>"><input type="hidden" name="back" value="space"><input type="hidden" name="code" class="psn-code-v">
          <span class="psn-ok">✓ Confirmée</span>
          <div class="psn-code-m"><label>Code (4 chiffres) <b style="color:#B42318">*</b></label><div class="psn-code-i"><?php for ($i = 0; $i < 4; $i++): ?><input type="text" inputmode="numeric" maxlength="1" pattern="\d" autocomplete="one-time-code" aria-label="Chiffre <?= $i + 1 ?>"><?php endfor; ?></div></div>
          <button class="btn btn-primary psn-code-b">✓ Valider la prestation</button>
          <p class="psn-code-n">* Code à demander au client à la fin de la prestation.</p>
        </form>
        <?php endif; ?>
        <?= $rateBox($rb) ?>
        <a class="btn btn-soft psn-big" href="/chat?pro=1&amp;client=<?= (int) $rb['id'] ?>">✉️ Écrire au client</a>
        <a class="btn btn-ghost psn-big" style="margin-top:8px" href="/espace-prestataire?vue=reservations">Toutes mes réservations</a>
      <?php endif; ?>

    <?php elseif ($vue === 'reservations'):
        $all = all("SELECT b.id, b.ref, b.user_id, b.title, b.status, b.service_date, b.details, b.provider_amount, b.provider_id, u.name AS cname, pr.universe, pr.commune FROM bookings b JOIN providers pr ON pr.id = b.provider_id LEFT JOIN users u ON u.id = b.user_id WHERE b.provider_id IN ($inIds) AND b.paid_at IS NOT NULL ORDER BY COALESCE(b.service_date, '9999') ASC, b.id DESC LIMIT 200");
        $today = date('Y-m-d'); $groups = ['avenir' => [], 'cours' => [], 'finies' => []];
        foreach ($all as $b) {
            if (in_array($b['status'], ['VALIDE', 'REMBOURSE', 'ANNULE'], true)) $groups['finies'][] = $b;
            elseif ($b['status'] === 'EN_LITIGE' || ($b['service_date'] && substr((string) $b['service_date'], 0, 10) <= $today)) $groups['cours'][] = $b;
            else $groups['avenir'][] = $b;
        }
        $groups['finies'] = array_reverse($groups['finies']);
        $t = in_array($_GET['t'] ?? '', ['avenir', 'cours', 'finies'], true) ? $_GET['t'] : ($groups['avenir'] ? 'avenir' : ($groups['cours'] ? 'cours' : 'avenir'));
        $cnt = fn($k) => count($groups[$k]); ?>
      <h1 class="psn-h1">Mes réservations</h1>
      <div class="psn-tabs">
        <a class="<?= $t === 'avenir' ? 'on' : '' ?>" href="?vue=reservations&amp;t=avenir">À venir (<?= $cnt('avenir') ?>)</a>
        <a class="<?= $t === 'cours' ? 'on' : '' ?>" href="?vue=reservations&amp;t=cours">En cours (<?= $cnt('cours') ?>)</a>
        <a class="<?= $t === 'finies' ? 'on' : '' ?>" href="?vue=reservations&amp;t=finies">Terminées</a>
      </div>
      <?php if (!$groups[$t]): ?><p class="psn-empty">Aucune réservation dans cette catégorie pour le moment.</p><?php endif; ?>
      <?php foreach ($groups[$t] as $b): $d = json_decode((string) ($b['details'] ?? ''), true) ?: []; $bx = $U[$b['universe']] ?? ['emoji' => '']; $lit = $b['status'] === 'EN_LITIGE';
            $pl = place_links($d, (string) $b['commune']); $where = $pl['text']; ?>
        <div class="psn-bk" id="b<?= (int) $b['id'] ?>">
          <i class="psn-ic"><?= ($bx['emoji'] ?? '') !== '' ? $bx['emoji'] : $ico('cal') ?></i>
          <div class="psn-bk-b">
            <b><?= e($b['title']) ?></b>
            <small><?= $ico('cal') ?><?= $b['service_date'] ? e($fd($b['service_date'])) . (!empty($d['time']) ? ' · ' . e($d['time']) : '') : 'Date à confirmer' ?></small>
            <small><svg viewBox="0 0 24 24"><path d="M12 21s7-6.100 7-11a7 7 0 1 0-14 0c0 4.900 7 11 7 11z"/><circle cx="12" cy="10" r="2.500"/></svg><?php if ($pl['maps']): ?><a href="<?= e($pl['maps']) ?>" target="_blank" rel="noopener" style="color:#0B5FCC;text-decoration:underline;font-weight:600"><?= e($where) ?></a><?php else: ?><?= e($where) ?><?php endif; ?></small>
            <?php if ($pl['maps']): ?><small class="psn-go"><a href="<?= e($pl['maps']) ?>" target="_blank" rel="noopener">🧭 Itinéraire</a><?php if ($pl['yango']): ?> · <a href="<?= e($pl['yango']) ?>">🚕 Yango</a><?php endif; ?></small><?php endif; ?>
            <small class="psn-cl">👤 <?= e($b['cname'] ?: 'Client') ?> · Pour vous : <b><?= fcfa($b['provider_amount']) ?></b> · N° <?= e($b['ref']) ?></small>
            <?php if ($b['status'] === 'BLOQUE' && !in_array($b['universe'], ['cars', 'covoiturage'], true)): ?>
            <form method="post" action="/prestataire/valider" class="psn-code"><?= csrf_field() ?><input type="hidden" name="ref" value="<?= e($b['ref']) ?>"><input type="hidden" name="back" value="space"><input type="hidden" name="code" class="psn-code-v">
              <span class="psn-ok">✓ Confirmée</span>
              <div class="psn-code-m"><label>Code (4 chiffres) <b style="color:#B42318">*</b></label>
                <div class="psn-code-i"><?php for ($i = 0; $i < 4; $i++): ?><input type="text" inputmode="numeric" maxlength="1" pattern="\d" autocomplete="one-time-code" aria-label="Chiffre <?= $i + 1 ?>"><?php endfor; ?></div></div>
              <button class="btn btn-primary psn-code-b">✓ Valider la prestation</button>
              <p class="psn-code-n">* Code à demander au client à la fin de la prestation.</p>
            </form>
            <?php endif; ?>
            <?= $b['status'] === 'VALIDE' ? $rateBox($b) : '' ?>
            <span class="psn-bk-f">
              <?php if ($t === 'finies'): ?><?= booking_badge($b) ?>
              <?php elseif ($lit): ?><span class="psn-ok psn-wait">⚠ En vérification</span>
              <?php elseif ($b['status'] !== 'BLOQUE' || in_array($b['universe'], ['cars', 'covoiturage'], true)): ?><span class="psn-ok">✓ Confirmée</span><?php endif; ?>
              <a class="psn-msg" href="/chat?pro=1&amp;client=<?= (int) $b['id'] ?>">✉️ Écrire au client</a>
            </span>
          </div>
        </div>
      <?php endforeach; ?>

    <?php elseif ($vue === 'profil'): $acts = []; foreach ($mine as $mp) $acts[] = ($U[$mp['universe']]['short'] ?? $U[$mp['universe']]['name'] ?? $mp['universe']); ?>
      <h1 class="psn-h1">Mon profil</h1>
      <p class="psn-sub" style="margin-top:-4px">Gérez vos informations, vos activités et votre compte.</p>
      <a class="psn-me" href="<?= ($p['kyc_status'] === 'verified' && (int) $p['active'] === 1) ? '/profil-prestataire?id=' . (int) $p['id'] : '/espace-prestataire?vue=documents' ?>"><i><?= $ico('shop') ?></i><span><b><?= e($p['name']) ?></b><small><?= $multi ? 'Prestataire multiprestations' : e($U[$p['universe']]['name'] ?? 'Prestataire') ?><?php if (provider_code($p)): ?> · <?= e(provider_code($p)) ?><?php endif; ?></small></span><?= $chev ?></a>
      <a class="psn-row" href="/espace-prestataire?vue=activites"><i><?= $ico('layers') ?></i><span><b>Mes activités</b><small><?= e(implode(', ', array_slice($acts, 0, 3))) ?><?= count($acts) > 3 ? '…' : '' ?></small></span><?= $chev ?></a>
      <a class="psn-row" href="/espace-prestataire?vue=disponibilite"><i><?= $ico('cal') ?></i><span><b>Ma disponibilité</b><small>Définir mes périodes (disponible / indisponible)</small></span><?= $chev ?></a>
      <a class="psn-row" href="/espace-prestataire?vue=avis"><i><?= $ico('star') ?></i><span><b>Mes avis clients</b><small>Notes et commentaires de mes clients</small></span><?= $chev ?></a>
      <a class="psn-row" href="/espace-prestataire?vue=revenus"><i><?= $ico('coins') ?></i><span><b>Mes revenus</b><small>Gains, prestations et versements</small></span><?= $chev ?></a>
      <a class="psn-row" href="/espace-prestataire?vue=parametres"><i><?= $ico('gear') ?></i><span><b>Paramètres</b><small>Compte, notifications, sécurité</small></span><?= $chev ?></a>
      <a class="psn-row" href="/espace-prestataire?vue=documents"><i><?= $ico('doc') ?></i><span><b>Mes documents</b><small>Pièces et justificatifs</small></span><?= $chev ?></a>

    <?php elseif ($vue === 'avis'):
        $st = review_provider_stats((int) $p['id']); $rl = review_provider_list((int) $p['id'], 50); ?>
      <?= '<a class="psn-back" href="/espace-prestataire?vue=profil">← Profil</a>' ?>
      <h1 class="psn-h1">Mes avis clients</h1>
      <div class="rv-sum"><div class="rv-big"><b><?= $st['count'] ? e(number_format($st['avg'], 1, ',', '')) : '—' ?></b><small>/ 5</small></div><div><?= $st['count'] ? review_stars_html((int) round($st['avg'])) : '' ?><small class="muted" style="display:block"><?= (int) $st['count'] ?> avis vérifié<?= $st['count'] > 1 ? 's' : '' ?></small></div></div>
      <?php if (!$rl): ?><p class="psn-empty">Pas encore d'avis publié. Ils apparaissent ici une fois validés par ChapTarif.</p><?php endif; ?>
      <?php foreach ($rl as $r): ?><div class="rv-item"><span class="rv-av"><?= e(mb_strtoupper(mb_substr((string) ($r['cname'] ?: 'C'), 0, 1))) ?></span><div><b><?= e(review_short_name($r['cname'])) ?></b> <?= review_stars_html((int) $r['rating']) ?><small class="muted" style="display:block"><?= e($fd(substr((string) $r['created_at'], 0, 10))) ?></small><?php if ($r['comment']): ?><p><?= e($r['comment']) ?></p><?php endif; ?></div></div><?php endforeach; ?>

    <?php elseif ($vue === 'revenus'):
        $sum = fn($st) => (int) val("SELECT COALESCE(SUM(amount),0) FROM transactions WHERE type = 'REVERSEMENT' AND provider_id IN ($inIds) AND status IN ($st)");
        $verse = $sum("'EFFECTUE'"); $encours = $sum("'EN_COURS','A_VIRER'"); $echec = $sum("'ECHEC'");
        $attente = (int) val("SELECT COALESCE(SUM(provider_amount),0) FROM bookings WHERE provider_id IN ($inIds) AND paid_at IS NOT NULL AND status IN ('BLOQUE','EN_LITIGE')");
        $done = all("SELECT b.id, b.ref, b.title, b.status, b.service_date, b.provider_amount FROM bookings b WHERE b.provider_id IN ($inIds) AND b.paid_at IS NOT NULL AND b.status IN ('VALIDE','BLOQUE','EN_LITIGE') ORDER BY b.id DESC LIMIT 30"); ?>
      <a class="psn-back" href="/espace-prestataire">← Accueil</a>
      <h1 class="psn-h1">Mes revenus</h1>
      <div class="psn-kpi">
        <div class="k1"><small>Fonds versés</small><b><?= fcfa($verse) ?></b></div>
        <div class="k2"><small>Versement en cours</small><b><?= fcfa($encours) ?></b></div>
        <div class="k3"><small>En attente de validation</small><b><?= fcfa($attente) ?></b></div>
        <?php if ($echec): ?><div class="k4"><small>Échec du versement</small><b><?= fcfa($echec) ?></b></div><?php endif; ?>
      </div>
      <p class="psn-fine">Vous recevez le prix de la prestation moins la commission ChapTarif, sur votre Mobile Money, dans un délai de 24 h maximum après la validation de la prestation. « Fonds versés » n’apparaît qu’après confirmation du transfert.</p>
      <h2 class="psn-h2">Détail</h2>
      <?php if (!$done): ?><p class="psn-empty">Pas encore de revenus.</p><?php endif; ?>
      <?php foreach ($done as $b): ?>
        <a class="psn-line" href="/espace-prestataire?vue=reservations#b<?= (int) $b['id'] ?>"><span><b><?= e($b['title']) ?></b><small>N° <?= e($b['ref']) ?><?= $b['service_date'] ? ' · ' . e($fd($b['service_date'])) : '' ?></small></span><span class="psn-line-r"><b><?= fcfa($b['provider_amount']) ?></b><?= booking_badge($b) ?></span></a>
      <?php endforeach; ?>

    <?php elseif ($vue === 'activites'): ?>
      <?= '<a class="psn-back" href="/espace-prestataire?vue=profil">← Profil</a>' ?>
      <h1 class="psn-h1">Mes activités</h1>
      <?php foreach ($mine as $mp): $mx = $U[$mp['universe']] ?? ['name' => $mp['universe'], 'emoji' => '']; $live = $mp['kyc_status'] === 'verified' && (int) $mp['active'] === 1;
            $svcs = all('SELECT * FROM provider_services WHERE provider_id = ? ORDER BY sort, id', [$mp['id']]); ?>
        <div class="psn-act">
          <div class="psn-act-h"><i class="psn-ic"><?= ($mx['emoji'] ?? '') !== '' ? $mx['emoji'] : $ico('layers') ?></i><span><b><?= e($mp['name']) ?></b><small><?= e($mx['short'] ?? $mx['name']) ?> · <?= e($mp['commune']) ?></small></span>
            <?php if ($live): ?><em class="psn-ok">✓ Validé</em><?php elseif ($mp['kyc_status'] === 'rejected'): ?><em class="psn-ok psn-ko">⚠ À corriger</em><?php else: ?><em class="psn-ok psn-wait">⏳ En vérification</em><?php endif; ?></div>
          <?php foreach ($svcs as $sv): ?><div class="psn-svc"><span><?= e($sv['title']) ?></span><small><?= $sv['status'] === 'approved' ? ($sv['active'] ? 'En ligne' : 'Masquée') : ($sv['status'] === 'pending' ? 'En validation' : 'Refusée') ?></small></div><?php endforeach; ?>
          <?php if ($live): ?><a class="psn-link" href="/profil-prestataire?id=<?= (int) $mp['id'] ?>">Voir ma page publique →</a><?php endif; ?>
        </div>
      <?php endforeach; ?>

    <?php elseif ($vue === 'disponibilite'):
        $per = all('SELECT * FROM provider_unavail WHERE provider_id = ? AND date_to >= ? ORDER BY date_from', [$p['id'], date('Y-m-d')]); ?>
      <?= '<a class="psn-back" href="/espace-prestataire?vue=profil">← Profil</a>' ?>
      <h1 class="psn-h1">Ma disponibilité</h1>
      <?php if ($multi): ?><div class="psn-tabs"><?php foreach ($mine as $mp): ?><a class="<?= (int) $mp['id'] === (int) $p['id'] ? 'on' : '' ?>" href="?vue=disponibilite&amp;espace=<?= (int) $mp['id'] ?>"><?= e($U[$mp['universe']]['short'] ?? $U[$mp['universe']]['name'] ?? $mp['name']) ?></a><?php endforeach; ?></div><?php endif; ?>
      <p class="psn-sub">Vous êtes <b>disponible</b> tous les jours, sauf pendant les périodes d’indisponibilité ci-dessous.</p>
      <form method="post" class="psn-form">
        <?= csrf_field() ?><input type="hidden" name="provider_id" value="<?= (int) $p['id'] ?>"><input type="hidden" name="action" value="unavail_add">
        <label class="fld"><span>Du</span><input type="date" name="date_from" min="<?= date('Y-m-d') ?>" required></label>
        <label class="fld"><span>Au (inclus)</span><input type="date" name="date_to" min="<?= date('Y-m-d') ?>"></label>
        <label class="fld"><span>Note (facultatif)</span><input name="note" maxlength="80" placeholder="Congés, voyage…"></label>
        <button class="btn btn-primary">Ajouter une période d’indisponibilité</button>
      </form>
      <h2 class="psn-h2">Mes périodes d’indisponibilité</h2>
      <?php if (!$per): ?><p class="psn-empty">Aucune période : vous êtes disponible.</p><?php endif; ?>
      <?php foreach ($per as $u2): ?>
        <form method="post" class="psn-line"><?= csrf_field() ?><input type="hidden" name="provider_id" value="<?= (int) $p['id'] ?>"><input type="hidden" name="action" value="unavail_del"><input type="hidden" name="id" value="<?= (int) $u2['id'] ?>">
          <span><b><?= e($fd($u2['date_from'])) ?><?= $u2['date_to'] !== $u2['date_from'] ? ' → ' . e($fd($u2['date_to'])) : '' ?></b><small><?= e($u2['note'] ?: 'Indisponible') ?></small></span><button class="btn btn-soft btn-xs">Supprimer</button></form>
      <?php endforeach; ?>

    <?php elseif ($vue === 'parametres'): ?>
      <?= '<a class="psn-back" href="/espace-prestataire?vue=profil">← Profil</a>' ?>
      <h1 class="psn-h1">Paramètres</h1>
      <?= $pushBox() ?>
      <?php if ($multi): ?><div class="psn-tabs"><?php foreach ($mine as $mp): ?><a class="<?= (int) $mp['id'] === (int) $p['id'] ? 'on' : '' ?>" href="?vue=parametres&amp;espace=<?= (int) $mp['id'] ?>"><?= e($mp['name']) ?></a><?php endforeach; ?></div><?php endif; ?>
      <div class="psn-box">
      <form method="post" enctype="multipart/form-data">
        <?= csrf_field() ?><input type="hidden" name="provider_id" value="<?= (int) $p['id'] ?>"><input type="hidden" name="action" value="profile">
        <label class="fld"><span>Nom / Entreprise</span><input name="name" required maxlength="80" value="<?= e($p['name']) ?>"></label>
        <label class="fld"><span>Commune</span><select name="commune"><?php foreach (communes() as $c): ?><option <?= $p['commune'] === $c ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?></select></label>
        <label class="fld"><span>Présentation (400 caractères)</span><textarea name="bio" rows="3" maxlength="400" placeholder="Expérience, spécialités, horaires…"><?= e($p['bio']) ?></textarea></label>
        <?php if ($isTransport): ?><label class="fld"><span>Véhicule</span><input name="vehicle" maxlength="80" value="<?= e($p['vehicle']) ?>"></label><?php endif; ?>
        <label class="fld file"><span>📷 Photo d’identité / photo de profil (JPG, PNG)</span><input type="file" name="photo" accept="image/*"></label>
        <p class="fine">Cette photo apparaît sur votre profil : une photo de vous, de face et bien éclairée (ou le logo de votre entreprise).</p>
        <button class="btn btn-soft">Enregistrer mon profil</button>
      </form>
      <a class="pm-switch" href="/compte"><span>🛍️</span><b>Passer à mon espace client<small>Réserver un service, voir mes commandes</small></b><em>›</em></a>
      <div class="pm-acct"><button class="lang-btn" type="button" data-lang-toggle>FR</button><form method="post" action="/deconnexion"><?= csrf_field() ?><button class="btn btn-soft">Se déconnecter</button></form></div>
      <p class="fine">Pour votre sécurité, le numéro de paiement et les commissions sont gérés par l'équipe ChapTarif. Pour les modifier, <a href="/contact">contactez-nous</a>.</p>
      </div>

    <?php elseif ($vue === 'documents'): ?>
      <?= '<a class="psn-back" href="/espace-prestataire?vue=profil">← Profil</a>' ?>
      <h1 class="psn-h1">Mes documents</h1>
      <?php if ($multi): ?><div class="psn-tabs"><?php foreach ($mine as $mp): ?><a class="<?= (int) $mp['id'] === (int) $p['id'] ? 'on' : '' ?>" href="?vue=documents&amp;espace=<?= (int) $mp['id'] ?>"><?= e($mp['name']) ?></a><?php endforeach; ?></div><?php endif; ?>
      <div class="psn-box">
      <?php $pdocs = provider_docs($p); $DLb = kyc_doc_labels(); $reqd = kyc_docs_required($p['universe']); ?>
      <h3 class="h4 mt" id="dossier">Mon dossier d’inscription</h3>
      <?php if ($p['kyc_status'] === 'verified'): ?>
        <p class="muted">Votre dossier est validé ✅. Pour changer une pièce, écrivez-nous via le <a href="/chat?pro=1">chat</a>.</p>
        <ul class="ps-docs"><?php foreach ($reqd as $dk): ?><li><span><?= e($DLb[$dk][0] ?? $dk) ?></span><?= !empty($pdocs[$dk]) ? '<b class="ok">✅ Fourni</b>' : '<b class="ko">Manquant</b>' ?></li><?php endforeach; ?></ul>
      <?php else: ?>
      <p class="muted">Ajoutez ou remplacez une pièce : choisissez seulement les fichiers à changer, les autres restent tels quels.</p>
      <form method="post" enctype="multipart/form-data" class="ps-docs-form">
        <?= csrf_field() ?><input type="hidden" name="provider_id" value="<?= (int) $p['id'] ?>"><input type="hidden" name="action" value="docs">
        <?php foreach ($reqd as $dk): $has = !empty($pdocs[$dk]); ?>
          <label class="fld file ps-doc"><span><?= e($DLb[$dk][0] ?? $dk) ?><?= !empty($DLb[$dk][1]) ? ' <small>(' . e($DLb[$dk][1]) . ')</small>' : '' ?> <?= $has ? '<b class="ok">✅ Fourni — remplacer</b>' : '<b class="ko">❗ Manquant</b>' ?></span><input type="file" name="<?= $dk ?>" accept="<?= $dk === 'photo' ? 'image/*' : 'image/*,application/pdf' ?>"></label>
        <?php endforeach; ?>
        <button class="btn btn-primary">Envoyer mes documents</button>
      </form>
      <?php endif; ?>
      </div>
    <?php endif; ?>
  </div>
</section>
<script src="/assets/js/push.js?v=1" defer></script>
<?php $tabOn = $vue === '' ? 'a' : ($vue === 'reservations' ? 'r' : 'p'); ?>
<nav class="ps-tabs" aria-label="Navigation prestataire">
  <a href="/espace-prestataire" class="<?= $tabOn === 'a' ? 'on' : '' ?>"><svg viewBox="0 0 24 24"><path d="M3 11.5 12 4l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/></svg>Accueil</a>
  <a href="/espace-prestataire?vue=reservations" class="<?= $tabOn === 'r' ? 'on' : '' ?>"><svg viewBox="0 0 24 24"><rect x="4" y="5" width="16" height="16" rx="3"/><path d="M4 10h16M9 3v4M15 3v4"/></svg>Réservations</a>
  <a href="/chat?pro=1"><svg viewBox="0 0 24 24"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/></svg>Chat<?php if ($proUnread): ?><i><?= (int) $proUnread ?></i><?php endif; ?></a>
  <a href="/espace-prestataire?vue=profil" class="<?= $tabOn === 'p' ? 'on' : '' ?>"><svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>Profil</a>
</nav>
<script>
document.querySelectorAll('.psn-code').forEach(function (f) {
  var ins = f.querySelectorAll('.psn-code-i input'), v = f.querySelector('.psn-code-v');
  var sync = function () { v.value = Array.prototype.map.call(ins, function (i) { return i.value; }).join(''); };
  ins.forEach(function (i, k) {
    i.addEventListener('input', function () { i.value = i.value.replace(/\D/g, '').slice(-1); sync(); if (i.value && ins[k + 1]) ins[k + 1].focus(); });
    i.addEventListener('keydown', function (e) { if (e.key === 'Backspace' && !i.value && ins[k - 1]) ins[k - 1].focus(); });
    i.addEventListener('paste', function (e) { var t = (e.clipboardData.getData('text') || '').replace(/\D/g, '').slice(0, 4); if (!t) return; e.preventDefault(); ins.forEach(function (x, j) { x.value = t[j] || ''; }); sync(); });
  });
  f.addEventListener('submit', function (e) { sync(); if (v.value.length !== 4) { e.preventDefault(); ins[0].focus(); } });
});
</script>
<?php view('layout/footer', compact('active', 'providerMode'));
