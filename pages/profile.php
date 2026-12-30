<?php
/** Profil du client : informations, moyens de paiement, adresses, avis, notifications, sécurité, aide, conditions. */
$u = require_client('/profil');
$vue = (string) ($_GET['vue'] ?? '');
if (!in_array($vue, ['', 'infos', 'paiement', 'adresses', 'avis', 'notifications'], true)) $vue = '';

if (is_post()) {
    $act = (string) ($_POST['action'] ?? '');
    if ($act === 'infos') {
        $name = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 80);
        $email = mb_strtolower(trim((string) ($_POST['email'] ?? '')));
        $commune = in_array($_POST['commune'] ?? '', communes(), true) ? (string) $_POST['commune'] : null;
        if (mb_strlen($name) < 3) { flash('error', 'Indiquez votre nom et prénom.'); redirect('/profil?vue=infos'); }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) { flash('error', 'Adresse e-mail invalide.'); redirect('/profil?vue=infos'); }
        if ($email !== '' && val('SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?', [$email, $u['id']])) { flash('error', 'Cette adresse e-mail est déjà utilisée.'); redirect('/profil?vue=infos'); }
        q('UPDATE users SET name = ?, email = ?, commune = ? WHERE id = ?', [$name, $email !== '' ? $email : null, $commune, $u['id']]);
        flash('success', 'Informations mises à jour.');
        redirect('/profil');
    }
    if ($act === 'adresse') {
        q('UPDATE users SET address = ? WHERE id = ?', [mb_substr(trim((string) ($_POST['address'] ?? '')), 0, 200) ?: null, $u['id']]);
        flash('success', 'Adresse enregistrée.');
        redirect('/profil?vue=adresses');
    }
    if ($act === 'lues') { q('UPDATE notifications SET read_at = ? WHERE user_id = ? AND read_at IS NULL', [now(), $u['id']]); redirect('/profil?vue=notifications'); }
    redirect('/profil');
}
$u = one('SELECT * FROM users WHERE id = ?', [$u['id']]) ?: $u;
$title = 'Mon profil';
$active = 'profile';
$ini = mb_strtoupper(mb_substr((string) $u['name'], 0, 1) . mb_substr((string) (preg_split('/\s+/', trim((string) $u['name']))[1] ?? ''), 0, 1));
$ic = [
  'card' => '<rect x="3" y="5" width="18" height="14" rx="2.500"/><path d="M3 10h18M7 15h4"/>',
  'pin' => '<path d="M12 21s-7-6.200-7-11a7 7 0 0 1 14 0c0 4.800-7 11-7 11z"/><circle cx="12" cy="10" r="2.500"/>',
  'star' => '<path d="m12 3.500 2.600 5.400 5.900.8-4.300 4.100 1 5.900-5.200-2.800-5.200 2.800 1-5.900-4.300-4.100 5.900-.8z"/>',
  'bell' => '<path d="M6 16V11a6 6 0 0 1 12 0v5l1.500 2h-15zM10 21h4"/>',
  'shield' => '<path d="M12 3 5 6v6c0 4.500 3 7.500 7 9 4-1.500 7-4.500 7-9V6z"/><path d="m9 12 2 2 4-4"/>',
  'help' => '<path d="M4 14v-2a8 8 0 0 1 16 0v2"/><rect x="3" y="14" width="4" height="6" rx="1.500"/><rect x="17" y="14" width="4" height="6" rx="1.500"/>',
  'doc' => '<path d="M7 3h7l5 5v13H7z"/><path d="M14 3v5h5M10 13h6M10 17h6"/>',
];
$row = fn(string $href, string $k, string $label, string $extra = '') => '<a class="pf-row" href="' . $href . '"><i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . $ic[$k] . '</svg></i><span>' . $label . $extra . '</span><em>›</em></a>';
view('layout/header', compact('title', 'active'));
?>
<section class="section-tight pf"><div class="container" style="max-width:640px">
<?php if ($vue === ''): ?>
  <h1 class="pf-h1"><a class="pf-back" href="/" aria-label="Retour">‹</a> Mon profil</h1>
  <div class="pf-me"><span class="pf-av"><?= e($ini ?: 'C') ?></span><div><b><?= e($u['name'] ?: 'Client') ?></b><small>Client</small></div></div>
  <div class="pf-card">
    <div class="pf-ch"><b>👤 Mes informations</b><a href="/profil?vue=infos" aria-label="Modifier">✎</a></div>
    <dl class="pf-dl">
      <dt>Nom et prénom</dt><dd><?= e($u['name'] ?: '—') ?></dd>
      <dt>Téléphone</dt><dd><?= e(fmt_phone($u['phone'])) ?></dd>
      <dt>Adresse e-mail</dt><dd><?= e($u['email'] ?: '—') ?></dd>
      <dt>Ville</dt><dd>Abidjan</dd>
      <dt>Commune</dt><dd><?= e($u['commune'] ?: '—') ?></dd>
    </dl>
    <a class="btn btn-soft btn-block" href="/profil?vue=infos">✎ Modifier mes informations</a>
  </div>
  <?php $nb = (int) val('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL', [$u['id']]);
        $due = (int) val("SELECT COUNT(*) FROM bookings b WHERE b.user_id = ? AND b.status = 'VALIDE' AND b.provider_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM reviews r WHERE r.booking_id = b.id AND r.direction = 'client')", [$u['id']]); ?>
  <?= $row('/profil?vue=paiement', 'card', 'Mes moyens de paiement') ?>
  <?= $row('/profil?vue=adresses', 'pin', 'Mes adresses') ?>
  <?= $row('/profil?vue=avis', 'star', 'Mes avis', $due ? ' <b class="pf-n">' . $due . '</b>' : '') ?>
  <?= $row('/profil?vue=notifications', 'bell', 'Notifications', $nb ? ' <b class="pf-n">' . $nb . '</b>' : '') ?>
  <?= $row('/cle-de-securite', 'shield', 'Sécurité et mot de passe') ?>
  <?= $row('/contact', 'help', 'Aide et assistance') ?>
  <?= $row('/conditions-generales', 'doc', 'Conditions générales et confidentialité') ?>
  <form method="post" action="/deconnexion"><?= csrf_field() ?><button class="pf-out">⎋ Se déconnecter</button></form>

<?php elseif ($vue === 'infos'): ?>
  <h1 class="pf-h1"><a class="pf-back" href="/profil">‹</a> Mes informations</h1>
  <form method="post" class="pf-card"><?= csrf_field() ?><input type="hidden" name="action" value="infos">
    <label class="fld"><span>Nom et prénom</span><input name="name" value="<?= e($u['name']) ?>" maxlength="80" required></label>
    <label class="fld"><span>Téléphone</span><input value="<?= e(fmt_phone($u['phone'])) ?>" disabled></label>
    <label class="fld"><span>Adresse e-mail</span><input type="email" name="email" value="<?= e((string) $u['email']) ?>" maxlength="120"></label>
    <label class="fld"><span>Commune</span><select name="commune"><option value="">—</option><?php foreach (communes() as $c): ?><option <?= $u['commune'] === $c ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?></select></label>
    <button class="btn btn-primary btn-block">Enregistrer</button>
    <p class="muted small">Pour changer de numéro de téléphone, contactez le support.</p>
  </form>

<?php elseif ($vue === 'paiement'): ?>
  <h1 class="pf-h1"><a class="pf-back" href="/profil">‹</a> Mes moyens de paiement</h1>
  <div class="pf-card"><p><b>Wave, Orange Money, MTN Mobile Money, Moov Money</b></p>
    <p class="muted">Vous choisissez votre moyen de paiement à chaque réservation. Aucune donnée de paiement n'est enregistrée sur ChapTarif : tout se passe sur la page sécurisée de notre partenaire de paiement.</p>
    <p class="muted">Votre argent reste bloqué (séquestre) jusqu'à la fin de la prestation.</p>
    <a class="btn btn-soft btn-block" href="/compte">Voir mes réservations</a></div>

<?php elseif ($vue === 'adresses'): ?>
  <h1 class="pf-h1"><a class="pf-back" href="/profil">‹</a> Mes adresses</h1>
  <form method="post" class="pf-card"><?= csrf_field() ?><input type="hidden" name="action" value="adresse">
    <label class="fld"><span>Mon adresse principale</span><textarea name="address" rows="3" maxlength="200" placeholder="Ex. Cocody Angré, 7e tranche, rue des Jardins"><?= e((string) $u['address']) ?></textarea></label>
    <button class="btn btn-primary btn-block">Enregistrer</button>
    <p class="muted small">Elle vous sert de repère. Vous précisez l'adresse de chaque prestation au moment de réserver.</p>
  </form>

<?php elseif ($vue === 'avis'):
    $todo = all("SELECT b.id, b.ref, b.title, b.service_date FROM bookings b WHERE b.user_id = ? AND b.status = 'VALIDE' AND b.provider_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM reviews r WHERE r.booking_id = b.id AND r.direction = 'client') ORDER BY b.id DESC LIMIT 30", [$u['id']]);
    $done = all("SELECT r.*, b.ref, b.title FROM reviews r JOIN bookings b ON b.id = r.booking_id WHERE r.client_id = ? AND r.direction = 'client' ORDER BY r.id DESC LIMIT 50", [$u['id']]); ?>
  <h1 class="pf-h1"><a class="pf-back" href="/profil">‹</a> Mes avis</h1>
  <h2 class="h3">À donner (<?= count($todo) ?>)</h2>
  <?php if (!$todo): ?><p class="muted">Aucune prestation à noter pour le moment.</p><?php endif; ?>
  <?php foreach ($todo as $t): ?><div class="pf-card"><b><?= e($t['title']) ?></b><small class="muted" style="display:block">Réf. <?= e($t['ref']) ?></small><a class="btn btn-primary btn-block" href="/compte?ref=<?= urlencode($t['ref']) ?>#<?= urlencode($t['ref']) ?>">⭐ Donner mon avis</a></div><?php endforeach; ?>
  <h2 class="h3 mt">Mes avis donnés (<?= count($done) ?>)</h2>
  <?php foreach ($done as $r): ?><div class="rv-mine"><b><?= e($r['title']) ?></b> <?= review_stars_html((int) $r['rating']) ?><?php if ($r['comment']): ?><p>« <?= e($r['comment']) ?> »</p><?php endif; ?><small class="muted"><?= $r['status'] === 'published' ? '✓ Publié' : ($r['status'] === 'rejected' ? 'Non publié' : '⏳ En attente de validation par ChapTarif') ?></small></div><?php endforeach; ?>

<?php elseif ($vue === 'notifications'):
    $ns = all('SELECT * FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 40', [$u['id']]); ?>
  <h1 class="pf-h1"><a class="pf-back" href="/profil">‹</a> Notifications</h1>
  <?php if (!$ns): ?><p class="muted">Aucune notification pour le moment.</p><?php else: ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="lues"><button class="btn btn-soft btn-sm">Tout marquer comme lu</button></form>
    <?php foreach ($ns as $n): ?><a class="pf-nt <?= $n['read_at'] ? '' : 'new' ?>" href="<?= e($n['url'] ?: '/compte') ?>"><b><?= e($n['title']) ?></b><span><?= e((string) $n['body']) ?></span><small class="muted"><?= e(fmt_date($n['created_at'])) ?></small></a><?php endforeach; ?>
  <?php endif; ?>
<?php endif; ?>
</div></section>
<?php view('layout/footer', compact('active'));
