<?php
$me = require_client('/chat');
$uid = (int) $me['id'];
$providerMode = !empty($_GET['pro']);
$isAjax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';

// ---------------------------------------------------------------------------
// Espace prestataire : un seul fil avec l'équipe ChapTarif (messages sans conversation).
// Client : une conversation par demande, avec numéro de dossier et statut.
// ---------------------------------------------------------------------------
$conv = null; $cid = 0; $about = null; $pourQ = ''; $preBooking = 0; $preProv = 0;
$legacy = false; $P = $providerMode ? '&pro=1' : ''; $CH = $providerMode ? '/chat?pro=1' : '/chat';
if ($providerMode) {
    $legacy = !empty($_GET['general']) || !empty($_GET['client']);
    if (!$legacy && !val('SELECT 1 FROM providers WHERE phone = ?', [$me['phone'] ?? ''])) redirect('/devenir-prestataire');
    if ($legacy && !empty($_GET['client'])) {
        $cb = one('SELECT b.id, b.ref, u.name, u.phone FROM bookings b JOIN providers p ON p.id = b.provider_id JOIN users u ON u.id = b.user_id WHERE b.id = ? AND p.phone = ?', [(int) $_GET['client'], $me['phone']]);
        if ($cb) { $about = 'Pour le client ' . ($cb['name'] ?: 'client') . ' (réservation ' . $cb['ref'] . ')'; $pourQ = '&client=' . (int) $cb['id']; }
    }
    $scope = 'conversation_id IS NULL';
    $url = '/chat?pro=1' . ($legacy ? ($pourQ ?: '&general=1') : '');
    if (!$legacy) {
        // Nouvelle demande du prestataire (objet + prestation + message en un seul envoi)
        if (is_post() && ($_POST['action'] ?? '') === 'create') {
            [$newId, $cerr] = conv_create_from_form($me, true, $_POST);
            if ($cerr) { flash('error', $cerr); redirect('/chat?pro=1&new=1'); }
            redirect('/chat?pro=1&c=' . $newId);
        }
        $cid = (int) ($_GET['c'] ?? 0);
        if ($cid) {
            $conv = one("SELECT * FROM conversations WHERE id = ? AND user_id = ? AND kind LIKE 'pro%'", [$cid, $uid]);
            if (!$conv) redirect('/chat?pro=1');
        }
        $scope = 'conversation_id = ' . $cid;
        $url = '/chat?pro=1&c=' . $cid;
    }
} else {
    // Anciens liens : « Écrire au prestataire » → nouvelle conversation pré-remplie.
    if (!empty($_GET['pour'])) $preBooking = (int) val('SELECT id FROM bookings WHERE id = ? AND user_id = ?', [(int) $_GET['pour'], $uid]);
    if (!empty($_GET['prestataire'])) $preProv = (int) val("SELECT id FROM providers WHERE id = ? AND active = 1 AND kyc_status = 'verified'", [(int) $_GET['prestataire']]);

    // Création d'une conversation (objet + réservation + message en un seul envoi)
    if (is_post() && ($_POST['action'] ?? '') === 'create') {
        [$newId, $cerr] = conv_create_from_form($me, false, $_POST);
        if ($cerr) { flash('error', $cerr); redirect('/chat?new=1'); }
        redirect('/chat?c=' . $newId);
    }

    $cid = (int) ($_GET['c'] ?? 0);
    if ($cid) {
        $conv = one('SELECT * FROM conversations WHERE id = ? AND user_id = ?', [$cid, $uid]);
        if (!$conv) redirect('/chat');
        $about = $conv['about'] ?: null;
    }
    $scope = 'conversation_id = ' . $cid;
    $url = '/chat?c=' . $cid;
}

// ---- Actions sur les messages (envoi, réactions, mise à jour en direct) ----
if (($legacy || $conv) && is_post() && ($_POST['action'] ?? '') === 'react') {
    $mid = (int) ($_POST['id'] ?? 0);
    $ok = one("SELECT id FROM chat_messages WHERE id = ? AND user_id = ? AND $scope", [$mid, $uid]) && reaction_toggle('chat', $mid, $uid, 'user', (string) ($_POST['emoji'] ?? ''));
    header('Content-Type: application/json'); echo json_encode(['ok' => (bool) $ok]); exit;
}
if (($legacy || $conv) && is_post()) {
    $body = trim(mb_substr((string) ($_POST['body'] ?? ''), 0, 1000));
    $recent = (int) val('SELECT COUNT(*) FROM chat_messages WHERE user_id = ? AND sender = ? AND created_at > ?', [$uid, 'user', date('Y-m-d H:i:s', time() - 60)]);
    $att = chat_attachment();
    $ok = false; $err = $att['ok'] ? null : $att['error'];
    if ($att['ok'] && ($body !== '' || $att['data']) && $recent < 15) {
        $rt = chat_reply_id($uid);
        if ($rt && !val("SELECT 1 FROM chat_messages WHERE id = ? AND $scope", [$rt])) $rt = null;
        insert('chat_messages', ['user_id' => $uid, 'conversation_id' => $conv ? $cid : null, 'sender' => 'user', 'body' => $body, 'about' => $about, 'read_by_user' => 1, 'read_by_admin' => 0, 'reply_to' => $rt, 'in_thread' => ($rt && !empty($_POST['thread'])) ? 1 : 0, 'created_at' => now()] + $att['data']);
        if ($conv) conv_touch($cid, true);
        // Message automatique : seulement après le premier message écrit par le client.
        if ($conv && !(int) val("SELECT COUNT(*) FROM chat_messages WHERE conversation_id = ? AND sender = 'admin'", [$cid])) {
            insert('chat_messages', ['user_id' => $uid, 'conversation_id' => $cid, 'sender' => 'admin', 'body' => conv_welcome($conv), 'read_by_user' => 1, 'read_by_admin' => 1, 'created_at' => now()]);
        }
        $ok = true;
    } elseif ($att['ok'] && $recent >= 15) $err = 'Trop de messages : patientez une minute.';
    if ($isAjax) { header('Content-Type: application/json'); echo json_encode(['ok' => $ok, 'error' => $err]); exit; }
    if ($err) flash('error', $err);
    redirect($url);
}
if (($legacy || $conv) && isset($_GET['poll'])) {
    $after = (int) ($_GET['after'] ?? 0);
    $rows = chat_decorate(all("SELECT * FROM chat_messages WHERE user_id = ? AND $scope AND id > ? ORDER BY id LIMIT 100", [$uid, $after]), false, 'Service Client ChapTarif');
    q("UPDATE chat_messages SET read_by_user = 1 WHERE user_id = ? AND $scope AND sender = 'admin' AND read_by_user = 0", [$uid]);
    $reads = array_map('intval', array_column(all("SELECT id FROM chat_messages WHERE user_id = ? AND $scope AND sender = 'user' AND read_by_admin = 1 ORDER BY id DESC LIMIT 60", [$uid]), 'id'));
    $extra = $conv ? ['status' => (string) val('SELECT status FROM conversations WHERE id = ?', [$cid])] : [];
    header('Content-Type: application/json');
    echo json_encode(['messages' => array_map('chat_json', $rows), 'reads' => $reads] + chat_meta($uid, false, $scope) + $extra);
    exit;
}

$active = 'chat';

// ---- Espace prestataire : ancien fil unique (messages généraux) ----
if ($providerMode && $legacy) {
    q("UPDATE chat_messages SET read_by_user = 1 WHERE user_id = ? AND $scope AND sender = 'admin' AND read_by_user = 0", [$uid]);
    $msgs = chat_decorate(array_reverse(all("SELECT * FROM chat_messages WHERE user_id = ? AND $scope ORDER BY id DESC LIMIT 100", [$uid])), false, 'Service Client ChapTarif');
    $last = $msgs ? (int) end($msgs)['id'] : 0;
    $title = 'Chat avec l’équipe ChapTarif'; $bodyClass = 'chat-page';
    view('layout/header', compact('title', 'active', 'providerMode', 'bodyClass'));
    echo '<section class="wa-wrap">';
    view('chat_box', ['msgs' => $msgs, 'last' => $last, 'url' => $url, 'name' => 'Équipe ChapTarif', 'sub' => 'Messagerie prestataires · réponse rapide', 'back' => '/chat?pro=1', 'admin' => false]);
    echo '</section>';
    view('layout/footer', compact('active', 'providerMode'));
    return;
}

// ---- Client : une conversation ----
if ($conv) {
    q("UPDATE chat_messages SET read_by_user = 1 WHERE user_id = ? AND $scope AND sender = 'admin' AND read_by_user = 0", [$uid]);
    $msgs = chat_decorate(array_reverse(all("SELECT * FROM chat_messages WHERE user_id = ? AND $scope ORDER BY id DESC LIMIT 200", [$uid])), false, 'Service Client ChapTarif');
    $last = $msgs ? (int) end($msgs)['id'] : 0;
    $b = $conv['booking_id'] ? (conv_bookings([$conv])[(int) $conv['booking_id']] ?? null) : null;
    $k = conv_kind($conv['kind']);
    ob_start(); ?>
    <?php if ($b): $w = conv_booking_when($b); ?>
    <div class="cv-bk">
      <div class="cv-bk-img"><?= conv_thumb($b) ?></div>
      <div class="cv-bk-txt">
        <div class="cv-bk-h"><small>Ma réservation</small><?= conv_booking_badge($b['status']) ?></div>
        <b><?= e($b['title']) ?></b>
        <small class="cv-bk-ref">Réf. <span class="mono"><?= e($b['ref']) ?></span></small>
        <ul class="cv-bk-meta">
          <?php if ($w['date']): ?><li>📅 <?= e($w['date']) ?></li><?php endif; ?>
          <?php if ($w['time']): ?><li>🕖 <?= e($w['time_label']) ?> : <?= e($w['time']) ?></li><?php endif; ?>
          <?php if ($w['route']): ?><li>📍 <?= e($w['route']) ?></li><?php endif; ?>
        </ul>
        <a class="cv-bk-btn" href="<?= $providerMode ? '/espace-prestataire?vue=reservations#b' . (int) $b['id'] : '/compte#' . e($b['ref']) ?>">Voir ma réservation</a>
      </div>
    </div>
    <?php endif; ?>
    <div class="cv-ticket"><span class="cv-ticket-ic"><?= $k[2] ?></span><div><b><?= e($k[3]) ?></b><small>N° de dossier : <span class="mono"><?= e($conv['ref']) ?></span></small></div><span data-cv-status><?= conv_badge($conv['status']) ?></span></div>
    <?php $top = ob_get_clean();
    $title = conv_title($conv, $b) . ' · ' . $conv['ref'];
    $bodyClass = 'chat-page';
    view('layout/header', compact('title', 'active', 'providerMode', 'bodyClass'));
    echo '<section class="wa-wrap">';
    view('chat_box', ['msgs' => $msgs, 'last' => $last, 'url' => $url, 'name' => conv_title($conv, $b), 'sub' => $b ? 'Réservation n° ' . $b['ref'] . ' · ' . (universe((string) $b['universe'])['short'] ?? universe((string) $b['universe'])['name'] ?? '') : 'Dossier ' . $conv['ref'], 'back' => $CH, 'admin' => false, 'top' => $top,
        'headStatus' => $conv['status'], 'footInfo' => $conv['status'] === 'resolu',
        'footnote' => $conv['status'] === 'resolu' ? 'Cette demande est résolue. Envoyez un nouveau message pour la rouvrir.' : 'Nous vous tiendrons informé de l’avancée de votre demande ici.']);
    echo '</section>'; ?>
<script>
(function () { // statut du dossier mis à jour en direct
  var el = document.querySelector('[data-cv-status]'); if (!el) return; var cur = <?= json_encode($conv['status']) ?>;
  var L = { en_cours: ['En cours', 'green'], en_attente: ['En attente', 'amber'], resolu: ['Résolu', 'gray'] };
  var hd = document.querySelector('[data-cv-head]'), ft = document.querySelector('[data-cv-foot]');
  function paint() { var t0 = window.ctT || function (s) { return s; };
    if (hd) { hd.className = 'wa-st wa-st-' + cur; hd.textContent = (cur === 'resolu' ? '✓ ' : '') + t0(L[cur][0]); }
    if (ft) { ft.classList.toggle('info', cur === 'resolu'); ft.textContent = cur === 'resolu' ? t0('Cette demande est résolue. Envoyez un nouveau message pour la rouvrir.') : t0('Nous vous tiendrons informé de l’avancée de votre demande ici.'); } }
  paint();
  var t = window.ctT || function (s) { return s; };
  var box = document.querySelector('[data-chat]'); if (!box) return;
  box.addEventListener('chat:poll', function (ev) { var j = ev.detail || {};
    if (j.status && j.status !== cur && L[j.status]) { cur = j.status; paint(); el.innerHTML = '<span class="cv-badge cv-' + L[cur][1] + '">' + t(L[cur][0]) + '</span>'; } });
})();
</script>
<?php
    view('layout/footer', compact('active', 'providerMode'));
    return;
}

$title = 'Chat';
view('layout/header', compact('title', 'active', 'providerMode'));

// ---- Nouvelle demande : étape 1 = objet, étape 2 = réservation (automatique) + message ----
if (isset($_GET['new']) || (!$providerMode && ($preBooking || $preProv))):
    $bks = conv_pick_bookings($me, $providerMode);
    $preKind = !$providerMode && $preBooking ? 'reservation' : (!$providerMode && $preProv ? 'question' : '');
    $kinds = conv_kinds_for($providerMode);
    $needKinds = $providerMode ? ['pro_reservation'] : ['reservation']; $optKinds = $providerMode ? ['pro_signalement'] : ['reclamation'];
    $kIc = ['reservation' => '📅', 'pro_reservation' => '📅', 'question' => '❓', 'pro_question' => 'ℹ️', 'reclamation' => '⚠️', 'pro_signalement' => '⚠️', 'autre' => '⋯', 'pro_autre' => '⋯'];
?>
<section class="cv-wrap">
  <form method="post" action="<?= e($CH) ?>" class="cv-new" data-cv-new>
    <?= csrf_field() ?><input type="hidden" name="action" value="create">
    <?php if ($preProv): ?><input type="hidden" name="prestataire" value="<?= $preProv ?>"><?php endif; ?>
    <div data-cv-s1>
      <header class="cv-top"><a class="cv-back" href="<?= e($CH) ?>" aria-label="Retour">‹</a><h1>Nouvelle demande</h1></header>
      <h2 class="cv-q">Votre demande concerne :</h2>
      <div class="cv-opts">
        <?php foreach ($kinds as $kk => $kv): ?>
          <label class="cv-opt"><input type="radio" name="kind" value="<?= $kk ?>" <?= $preKind === $kk ? 'checked' : '' ?>><span class="cv-opt-ic"><?= $kIc[$kk] ?? $kv[2] ?></span><span class="cv-opt-l"><?= e($kv[0]) ?></span><i class="cv-dot"></i></label>
        <?php endforeach; ?>
      </div>
      <p class="cv-err" data-cv-e1 hidden>Choisissez ce que concerne votre demande.</p>
      <button type="button" class="btn btn-primary btn-block cv-go" data-cv-next>Suivant</button>
    </div>
    <div data-cv-s2 hidden>
      <header class="cv-top"><button type="button" class="cv-back" data-cv-prev aria-label="Retour">‹</button><h1>Nouvelle demande</h1></header>
      <div data-cv-bk>
        <h2 class="cv-q" data-cv-bkq><?= $providerMode ? 'Sélectionnez la prestation concernée :' : 'Sélectionnez la réservation concernée :' ?></h2>
        <?php if ($bks): ?>
        <details class="cv-dd" data-cv-dd>
          <summary><span data-cv-sel></span><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg></summary>
          <div class="cv-dd-list">
            <label class="cv-dd-o" data-cv-none><input type="radio" name="booking" value="0"><span class="cv-dd-c"><b>Aucune réservation concernée</b><small>Message général à l’équipe ChapTarif</small></span></label>
            <?php foreach ($bks as $i => $bk): $w = conv_booking_when($bk); ?>
              <label class="cv-dd-o"><input type="radio" name="booking" value="<?= (int) $bk['id'] ?>" <?= ($preBooking ? $preBooking === (int) $bk['id'] : $i === 0) ? 'checked' : '' ?>>
                <span class="cv-dd-c"><b><?= $providerMode ? 'Réservation n° ' . e($bk['ref']) : e($bk['title']) ?></b>
                  <small><?= $providerMode ? 'Client : ' . e($bk['cname'] ?: 'client') : 'Réservation n° ' . e($bk['ref']) ?></small>
                  <small><?= $providerMode ? e($bk['title']) . ' – ' : '' ?><?= e(trim($w['date'] . ($w['time'] ? ' · ' . $w['time'] : ''))) ?></small></span></label>
            <?php endforeach; ?>
          </div>
        </details>
        <?php else: ?><p class="cv-empty" style="text-align:left"><?= $providerMode ? 'Vous n’avez pas encore de prestation : votre message sera envoyé comme demande générale.' : 'Vous n’avez pas encore de réservation : votre message sera envoyé comme demande générale.' ?></p><input type="hidden" name="booking" value="0"><?php endif; ?>
      </div>
      <h2 class="cv-q">Votre message</h2>
      <textarea name="body" class="cv-msg" rows="5" maxlength="500" required placeholder="Écrivez votre message…" data-cv-body></textarea>
      <div class="cv-count"><span data-cv-n>0</span>/500</div>
      <button class="btn btn-primary btn-block cv-go" data-cv-send><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m22 2-7 20-4-9-9-4z"/><path d="M22 2 11 13"/></svg> Envoyer</button>
    </div>
  </form>
</section>
<script>
(function () {
  var f = document.querySelector('[data-cv-new]'); if (!f) return;
  var s1 = f.querySelector('[data-cv-s1]'), s2 = f.querySelector('[data-cv-s2]'), bk = f.querySelector('[data-cv-bk]'), dd = f.querySelector('[data-cv-dd]');
  var NEED = <?= json_encode($needKinds) ?>, OPT = <?= json_encode($optKinds) ?>, hasBk = <?= $bks ? 'true' : 'false' ?>;
  function kind() { var k = f.querySelector('input[name=kind]:checked'); return k ? k.value : ''; }
  function paint() {
    if (!dd) return; var c = dd.querySelector('input:checked'); var box = dd.querySelector('[data-cv-sel]');
    box.innerHTML = c ? c.parentNode.querySelector('.cv-dd-c').innerHTML : '<b>Choisir…</b>';
  }
  function setup() {
    var k = kind(), need = NEED.indexOf(k) > -1, opt = OPT.indexOf(k) > -1, show = hasBk && (need || opt);
    bk.hidden = !show; if (!dd) return;
    var none = dd.querySelector('[data-cv-none]'); none.hidden = need;
    var cur = dd.querySelector('input:checked');
    if (need && cur && cur.value === '0') { var first = dd.querySelector('input:not([value="0"])'); if (first) first.checked = true; }
    if (!show) { var n0 = none.querySelector('input'); n0.checked = true; }
    else if (!cur) { var first2 = dd.querySelector('input:not([value="0"])'); if (first2) first2.checked = true; }
    paint();
  }
  f.querySelector('[data-cv-next]').addEventListener('click', function () {
    if (!kind()) { f.querySelector('[data-cv-e1]').hidden = false; return; }
    f.querySelector('[data-cv-e1]').hidden = true; setup(); s1.hidden = true; s2.hidden = false; window.scrollTo(0, 0);
  });
  f.querySelector('[data-cv-prev]').addEventListener('click', function () { s2.hidden = true; s1.hidden = false; });
  if (dd) dd.addEventListener('change', function () { paint(); dd.open = false; });
  var t = f.querySelector('[data-cv-body]'), n = f.querySelector('[data-cv-n]'); t.addEventListener('input', function () { n.textContent = t.value.length; });
  if (kind() && <?= ($preBooking || $preProv) ? 'true' : 'false' ?>) { setup(); s1.hidden = true; s2.hidden = false; }
})();
</script>
<?php
else:
// ---- Client : liste des conversations ----
    $convs = all('SELECT c.*, (SELECT COUNT(*) FROM chat_messages m WHERE m.conversation_id = c.id AND m.sender = \'admin\' AND m.read_by_user = 0) AS unread,
        (SELECT MAX(m.id) FROM chat_messages m WHERE m.conversation_id = c.id AND m.sender = \'user\') AS lu, (SELECT MAX(m.id) FROM chat_messages m WHERE m.conversation_id = c.id) AS la
        FROM conversations c WHERE c.user_id = ? AND c.kind ' . ($providerMode ? '' : 'NOT ') . 'LIKE \'pro%\' ORDER BY c.last_msg_at DESC, c.id DESC LIMIT 200', [$uid]);
    $bmap = conv_bookings($convs);
    $pids = array_values(array_filter(array_map(fn($c) => (int) ($c['lu'] ?: $c['la']), $convs)));
    $prev = [];
    if ($pids) foreach (all('SELECT id, body, att_type FROM chat_messages WHERE id IN (' . implode(',', $pids) . ')') as $m) $prev[(int) $m['id']] = trim((string) $m['body']) !== '' ? (string) $m['body'] : ($m['att_type'] === 'image' ? '📷 Photo' : ($m['att_type'] === 'audio' ? '🎤 Message vocal' : '📎 Pièce jointe'));
    $cnt = ['en_cours' => 0, 'en_attente' => 0, 'resolu' => 0];
    foreach ($convs as $c) if (isset($cnt[$c['status']])) $cnt[$c['status']]++;
    $when = function (?string $d): string {
        if (!$d) return '';
        $t = strtotime($d);
        if (date('Y-m-d', $t) === date('Y-m-d')) return date('H:i', $t);
        if (date('Y-m-d', $t) === date('Y-m-d', time() - 86400)) return 'Hier';
        $mois = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
        return date('j', $t) . ' ' . $mois[(int) date('n', $t) - 1];
    };
?>
<?php
    $nOpen = $cnt['en_cours'] + $cnt['en_attente']; $showList = isset($_GET['list']);
    $svgChat = '<svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/><path d="M8.5 12h.01M12 12h.01M15.500 12h.01" stroke-width="3"/></svg>';
?>
<?php if (!$showList): ?>
<section class="cv-wrap">
  <div class="cv-hub-h"><span class="cv-hub-ic"><?= $svgChat ?></span><div><h1 class="cv-h1">Chat &amp; Assistance</h1><p class="cv-lead">Échangez avec notre Service Client ChapTarif.</p></div></div>
  <a class="cv-newbtn cv-newbtn-l" href="<?= $providerMode ? '/chat?pro=1&amp;new=1' : '/chat?new=1' ?>"><span class="cv-nb-ic">+</span><span class="cv-nb-t"><b>Nouvelle demande</b><small>Poser une question, faire une demande ou signaler un problème.</small></span><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="m9 6 6 6-6 6"/></svg></a>
  <a class="cv-hub-card" href="<?= $providerMode ? '/chat?pro=1&amp;list=1' : '/chat?list=1' ?>"><span class="cv-hub-ic"><?= $svgChat ?></span><span class="cv-hub-t"><b>Mes demandes en cours <?php if ($nOpen): ?><i class="cv-hub-n"><?= $nOpen ?></i><?php endif; ?></b><small>Suivre et consulter mes échanges avec le Service Client.</small></span><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="m9 6 6 6-6 6"/></svg></a>
  <?php if ($providerMode && (int) val('SELECT COUNT(*) FROM chat_messages WHERE user_id = ? AND conversation_id IS NULL', [$uid]) > 0): ?>
  <p class="cv-empty" style="text-align:center"><a href="/chat?pro=1&amp;general=1">Voir mes anciens messages avec l'équipe</a></p>
  <?php endif; ?>
</section>
<?php else: $curTab = in_array($_GET['t'] ?? '', ['en_cours', 'en_attente', 'resolu'], true) ? $_GET['t'] : ($cnt['en_cours'] ? 'en_cours' : ($cnt['en_attente'] ? 'en_attente' : ($cnt['resolu'] ? 'resolu' : 'en_cours'))); ?>
<section class="cv-wrap">
  <header class="cv-top"><a class="cv-back" href="<?= $providerMode ? '/chat?pro=1' : '/chat' ?>" aria-label="Retour">‹</a><span class="cv-hub-ic"><?= $svgChat ?></span><div><h1 class="cv-h1" style="margin:0">Mes demandes</h1><p class="cv-lead" style="margin:0 0 4px">Retrouvez et suivez l’ensemble de vos conversations.</p></div></header>
  <nav class="cv-chips" data-cv-chips>
    <button type="button" class="<?= $curTab === 'en_cours' ? 'on' : '' ?>" data-f="en_cours">En cours (<?= $cnt['en_cours'] ?>)</button>
    <button type="button" class="<?= $curTab === 'en_attente' ? 'on' : '' ?>" data-f="en_attente">En attente (<?= $cnt['en_attente'] ?>)</button>
    <button type="button" class="<?= $curTab === 'resolu' ? 'on' : '' ?>" data-f="resolu">Résolues (<?= $cnt['resolu'] ?>)</button>
  </nav>
  <?php if (!$convs): ?><p class="cv-empty">Aucune demande pour le moment. Revenez à l’accueil du chat et appuyez sur « Nouvelle demande ».</p><?php endif; ?>
  <p class="cv-empty" data-cv-none hidden>Aucune demande dans cette catégorie.</p>
  <div class="cv-list">
    <?php foreach ($convs as $c): $b = $c['booking_id'] ? ($bmap[(int) $c['booking_id']] ?? null) : null; $pv = $prev[(int) ($c['lu'] ?: $c['la'])] ?? '';
          $ux = $b ? (universe((string) $b['universe'])['short'] ?? universe((string) $b['universe'])['name'] ?? '') : ''; ?>
      <a class="cv-item<?= (int) $c['unread'] > 0 ? ' unread' : '' ?>" href="/chat?<?= $providerMode ? 'pro=1&amp;' : '' ?>c=<?= (int) $c['id'] ?>" data-st="<?= e($c['status']) ?>"<?= $c['status'] !== $curTab ? ' hidden' : '' ?>>
        <span class="cv-th<?= $b ? '' : ' cv-th-help' ?>"><?php if ($b): ?><?= conv_thumb($b) ?><?php else: ?><svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/></svg><?php endif; ?></span>
        <span class="cv-it-main">
          <b><?= $c['kind'] === 'assistance' ? 'Assistance ChapTarif <i class="cv-verif" aria-hidden="true">✓</i>' : e(conv_kind($c['kind'])[3] . ($ux ? ' – ' . $ux : '')) ?></b>
          <small><?= $b ? 'Réservation n° <span>' . e($b['ref']) . '</span>' . ($ux ? ' · ' . e($ux) : '') : 'Dossier <span>' . e($c['ref']) . '</span>' ?></small>
          <?php if ($pv !== ''): ?><small class="cv-prev" data-no-tr><?= e(mb_strimwidth(preg_replace('/\s+/u', ' ', $pv), 0, 70, '…')) ?></small><?php endif; ?>
        </span>
        <span class="cv-it-r"><?= conv_badge($c['status']) ?><small><?= e($when($c['last_msg_at'])) ?></small><?php if ((int) $c['unread'] > 0): ?><i class="cv-unread"><?= (int) $c['unread'] ?></i><?php endif; ?></span>
        <svg class="cv-chev" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6"/></svg>
      </a>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>
<script data-live-rerun>
(function () { var n = document.querySelector('[data-cv-chips]'); if (!n) return;
  n.addEventListener('click', function (ev) { var b = ev.target.closest('button'); if (!b) return;
    n.querySelectorAll('button').forEach(function (x) { x.classList.toggle('on', x === b); });
    var shown = 0; document.querySelectorAll('.cv-item[data-st]').forEach(function (it) { it.hidden = it.dataset.st !== b.dataset.f; if (!it.hidden) shown++; }); var nn = document.querySelector('[data-cv-none]'); if (nn) nn.hidden = shown > 0; });
  var on = n.querySelector('button.on'); if (on) { var sh = 0; document.querySelectorAll('.cv-item[data-st]').forEach(function (it) { if (!it.hidden) sh++; }); var nn0 = document.querySelector('[data-cv-none]'); if (nn0 && document.querySelector('.cv-item')) nn0.hidden = sh > 0; }
})();
</script>
<?php endif; ?>
<link rel="stylesheet" href="/assets/css/chat.css?v=12">
<?php view('layout/footer', compact('active', 'providerMode'));
