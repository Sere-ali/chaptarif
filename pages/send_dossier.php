<?php
// « Envoyer mon dossier d'inscription » : le futur prestataire choisit son activité, joint les documents
// demandés pour cette activité, vérifie, confirme et envoie. ChapTarif crée ensuite son compte à la validation.
$U = universes();
$DL = kyc_doc_labels();
$done = isset($_GET['ok']);
if (is_post()) {
    $uk = (string) ($_POST['universe'] ?? '');
    $name = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 80);
    $phone = normalize_phone((string) ($_POST['phone'] ?? ''));
    $errors = [];
    if (!isset($U[$uk])) $errors[] = 'Choisissez votre activité.';
    if (mb_strlen($name) < 3) $errors[] = 'Indiquez votre nom complet ou celui de votre entreprise.';
    if (!$phone) $errors[] = 'Numéro de téléphone invalide.';
    if (empty($_POST['confirm'])) $errors[] = 'Cochez la case pour confirmer que les informations et documents sont complets et exacts.';
    if ($phone && isset($U[$uk]) && val("SELECT 1 FROM providers WHERE phone = ? AND universe = ?", [$phone, $uk])) $errors[] = 'Un dossier existe déjà pour ce numéro et cette activité.';
    if (too_many_attempts('apply:' . client_ip(), 5, 60, false)) $errors[] = 'Trop de dossiers envoyés depuis cette connexion. Réessayez plus tard.';
    $need = isset($U[$uk]) ? kyc_docs_required($uk) : [];
    foreach ($need as $nk) if (empty($_FILES[$nk]['name']) || ($_FILES[$nk]['error'] ?? 4) === 4) $errors[] = $DL[$nk][0] . ' : document obligatoire.';
    $docs = []; $photoUrl = null;
    if (!$errors) foreach ($need as $dk) {
        // La photo d'identité sert aussi de photo de profil (publique) ; les autres documents restent privés.
        $r = $dk === 'photo' ? cld_upload($_FILES[$dk], 'chaptarif/prestataires') : cld_upload($_FILES[$dk], 'chaptarif/kyc', 'authenticated');
        if ($r['ok'] && $dk === 'photo' && ($r['format'] ?? '') === 'pdf') { $errors[] = 'Photo d’identité : envoyez une photo (JPG, PNG), pas un PDF.'; break; }
        if ($r['ok'] && $dk === 'photo') $photoUrl = $r['url'];
        if ($r['ok']) $docs[$dk] = $r['public_id'] . '.' . $r['format'];
        else { $errors[] = $DL[$dk][0] . ' : ' . $r['error']; break; }
    }
    if ($errors) {
        foreach ($errors as $er) flash('error', $er);
        redirect('/envoyer-dossier');
    }
    record_attempt('apply:' . client_ip());
    $cni = $docs['cni_recto'] ?? $docs['cni_rep_recto'] ?? $docs['cni_proprio_recto'] ?? null;
    insert('providers', [
        'universe' => $uk, 'name' => $name, 'phone' => $phone, 'email' => mb_substr((string) ($_POST['email'] ?? ''), 0, 120),
        'commune' => in_array($_POST['commune'] ?? '', communes(), true) ? $_POST['commune'] : null,
        'bio' => '', 'vehicle' => '', 'kyc_status' => 'pending', 'cni_public_id' => $cni, 'casier_public_id' => $docs['casier'] ?? null,
        'permis_public_id' => $docs['permis'] ?? null, 'vehicule_public_id' => $docs['carte_grise'] ?? null, 'docs' => json_encode($docs, JSON_UNESCAPED_SLASHES),
        'payout_method' => 'wave', 'photo_url' => $photoUrl, 'payout_number' => $phone, 'source' => 'candidature', 'via' => 'dossier',
        'active' => 0, 'rating' => 0, 'missions' => 0, 'created_at' => now(),
    ]);
    redirect('/envoyer-dossier?ok=1');
}
$title = 'Envoyer mon dossier d’inscription';
$desc = 'Envoyez vos documents à ChapTarif : notre équipe vérifie votre dossier et crée votre compte prestataire.';
$active = 'pro';
view('layout/header', compact('title', 'desc', 'active'));
$rules = array_combine(array_keys($U), array_map('kyc_docs_required', array_keys($U)));
?>
<section class="sd">
  <div class="sd-in">
<?php if ($done): ?>
    <div class="pa card sd-ok">
      <div class="sd-ok-ico"><svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg></div>
      <h1>Dossier envoyé !</h1>
      <p>Merci, nous avons bien reçu votre dossier d’inscription.</p>
      <p class="muted">Notre équipe vérifie vos documents puis <b>crée votre compte prestataire</b>. Nous vous contactons sur le numéro que vous avez indiqué (WhatsApp) dès que c’est prêt.</p>
      <a class="btn btn-primary btn-lg btn-block" href="/">Retour à l’accueil</a>
    </div>
<?php else: ?>
    <div class="pa card">
      <form id="sdForm" class="pa-panel" method="post" enctype="multipart/form-data" novalidate>
        <?= csrf_field() ?>
        <div class="pa-head"><span class="pa-ico"><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M12 17v-6m-3 3 3-3 3 3"/></svg></span>
          <div><h2>Envoyer mon dossier</h2><p>Je transmets mes documents et ChapTarif crée mon compte.</p></div></div>
        <ol class="pa-steps" style="--n:4" aria-label="Étapes">
          <li class="on"><b>1</b><span>Activité</span></li>
          <li><b>2</b><span>Informations</span></li>
          <li><b>3</b><span>Documents</span></li>
          <li><b>4</b><span>Vérification</span></li>
          <i class="pa-bar"><i></i></i>
        </ol>

        <fieldset class="pa-step on" data-step="1">
          <h3 class="sd-h">Choisissez votre activité</h3>
          <div class="pv-acts" role="radiogroup">
            <?php foreach ($U as $k => $x): $ti = is_file(__DIR__ . '/../public/assets/img/tr-' . $k . '.jpg') ? '/assets/img/tr-' . $k . '.jpg' : img($x['img'], 'w_160,h_160,c_fill,q_auto,f_auto'); ?>
              <button type="button" class="pv-act" data-act="<?= e($k) ?>" data-name="<?= e($x['name']) ?>" role="radio" aria-checked="false"><img src="<?= e($ti) ?>" alt="" decoding="async" width="56" height="56"><span><?= e($x['name']) ?></span></button>
            <?php endforeach; ?>
          </div>
          <input type="hidden" name="universe" id="sdUni">
        </fieldset>

        <fieldset class="pa-step" data-step="2" hidden>
          <label class="fld"><span>Nom complet ou nom de l'entreprise</span><input name="name" required maxlength="80" autocomplete="name" placeholder="Ex. Koné Aminata ou Clean Services CI"></label>
          <label class="fld"><span>Téléphone <small>(WhatsApp)</small></span><?= phone_field() ?></label>
          <label class="fld"><span>Commune</span><select name="commune"><?php foreach (communes() as $c): ?><option><?= e($c) ?></option><?php endforeach; ?></select></label>
          <label class="fld"><span>E-mail (facultatif)</span><input type="email" name="email" maxlength="120" placeholder="vous@exemple.com"></label>
          <p class="pa-hint">📱 Indiquez un numéro WhatsApp sur lequel nous pouvons vous joindre : c’est là que nous vous confirmerons la création de votre compte.</p>
        </fieldset>

        <fieldset class="pa-step" data-step="3" hidden>
          <h3 class="sd-h">Documents à fournir</h3>
          <p class="sd-act">Activité sélectionnée : <b class="sd-chip" data-sd-act></b></p>
          <div class="sd-info"><i>i</i><span>Joignez les documents ci-dessous <small>(formats : PDF, JPG ou PNG, max. 5 Mo par fichier)</small>.</span></div>
          <div class="sd-docs">
            <?php foreach ($DL as $dk => [$dt, $dp]): ?>
              <div class="sd-doc" data-doc="<?= $dk ?>" hidden>
                <span class="sd-doc-ico"><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h6"/></svg></span>
                <div class="sd-doc-b">
                  <b><?= e($dt) ?> <em>*</em></b><?php if ($dp): ?><small><?= e($dp) ?></small><?php endif; ?>
                  <label class="sd-add"><input type="file" class="sd-file" name="<?= $dk ?>" accept="<?= $dk === 'photo' ? 'image/*' : 'image/*,application/pdf' ?>"><span data-lbl><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m21 11-8.5 8.5a5 5 0 0 1-7-7L14 4a3.3 3.3 0 0 1 4.7 4.7L10 17.4a1.7 1.7 0 0 1-2.4-2.4L15 7.6"/></svg> Ajouter un document</span></label>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
          <p class="kyc-retenir">À retenir : les documents doivent être lisibles, valides et à jour.</p>
          <p class="fine">🔒 Vos documents sont stockés de façon privée et consultés uniquement par l'équipe de vérification.</p>
        </fieldset>

        <fieldset class="pa-step" data-step="4" hidden>
          <h3 class="sd-h">Vérification du dossier</h3>
          <p class="muted sd-lead">Veuillez vérifier les documents joints avant l’envoi.</p>
          <div class="sd-recap" data-sd-recap></div>
          <b class="sd-sub">Mes documents (<span data-sd-n>0</span>)</b>
          <div class="sd-list" data-sd-list></div>
          <label class="sd-confirm"><input type="checkbox" name="confirm" value="1"><span>Je confirme que les informations et documents transmis sont complets et exacts.</span></label>
        </fieldset>

        <p class="pa-err" data-pa-err hidden></p>
        <div class="pa-nav">
          <button type="button" class="btn btn-ghost btn-lg" data-pa-prev hidden>← Retour</button>
          <button type="button" class="btn btn-primary btn-lg" data-pa-next>Suivant →</button>
          <button type="submit" class="btn btn-primary btn-lg" data-pa-send hidden>Envoyer mon dossier</button>
        </div>
        <p class="pa-alt">Vous préférez créer votre compte vous-même ? <a href="/devenir-prestataire#form">Créer mon compte maintenant</a></p>
      </form>
    </div>
<script>
(function () {
  var f = document.getElementById('sdForm'); if (!f) return;
  var rules = <?= json_encode($rules) ?>, labels = <?= json_encode(array_map(fn($l) => $l[0], $DL), JSON_UNESCAPED_UNICODE) ?>;
  var steps = f.querySelectorAll('.pa-step'), dots = f.querySelectorAll('.pa-steps li'), bar = f.querySelector('.pa-bar i');
  var prev = f.querySelector('[data-pa-prev]'), next = f.querySelector('[data-pa-next]'), send = f.querySelector('[data-pa-send]'), err = f.querySelector('[data-pa-err]');
  var uni = document.getElementById('sdUni'), cur = 1, actName = '';
  function bad(msg, el) { err.textContent = msg; err.hidden = false; if (el) { el.scrollIntoView({ behavior: 'smooth', block: 'center' }); el.classList.add('shake'); setTimeout(function () { el.classList.remove('shake'); }, 500); } return false; }
  function need() { return rules[uni.value] || []; }
  function fileOf(k) { var i = f.querySelector('input[name="' + k + '"]'); return i && i.files[0]; }
  function go(n) {
    cur = n;
    steps.forEach(function (s) { var on = +s.dataset.step === n; s.hidden = !on; s.classList.remove('in-r'); if (on) { void s.offsetWidth; s.classList.add('in-r'); } });
    dots.forEach(function (d, i) { d.classList.toggle('on', i + 1 === n); d.classList.toggle('done', i + 1 < n); });
    bar.style.width = ((n - 1) / 3 * 100) + '%';
    prev.hidden = n === 1; next.hidden = n === 4; send.hidden = n !== 4; err.hidden = true;
    if (n === 3) buildDocs();
    if (n === 4) buildRecap();
    f.closest('.pa').scrollIntoView({ behavior: 'smooth', block: 'start' });
  }
  function valid(n) {
    if (n === 1) { if (!uni.value) return bad('Choisissez votre activité.', f.querySelector('.pv-acts')); return true; }
    if (n === 2) {
      var els = f.querySelectorAll('.pa-step[data-step="2"] input, .pa-step[data-step="2"] select');
      for (var i = 0; i < els.length; i++) if (!els[i].checkValidity()) { els[i].focus(); return bad(els[i].validationMessage || 'Complétez ce champ.', els[i].closest('.fld')); }
      return true;
    }
    if (n === 3) {
      var nd = need();
      for (var j = 0; j < nd.length; j++) if (!fileOf(nd[j])) return bad(labels[nd[j]] + ' : ajoutez le document.', f.querySelector('.sd-doc[data-doc="' + nd[j] + '"]'));
      for (var k = 0; k < nd.length; k++) { var fl = fileOf(nd[k]); if (fl.size > 5 * 1024 * 1024 && !/^image\//.test(fl.type)) return bad(labels[nd[k]] + ' : fichier trop lourd (5 Mo max).', f.querySelector('.sd-doc[data-doc="' + nd[k] + '"]')); }
      return true;
    }
    if (n === 4) { if (!f.confirm.checked) return bad('Cochez la case pour confirmer que les informations et documents sont complets et exacts.', f.querySelector('.sd-confirm')); return true; }
    return true;
  }
  function buildDocs() {
    var nd = need();
    f.querySelectorAll('.sd-doc').forEach(function (d) { var on = nd.indexOf(d.dataset.doc) > -1; d.hidden = !on; });
    f.querySelector('[data-sd-act]').textContent = actName;
  }
  function paint(d) {
    var fl = fileOf(d.dataset.doc), l = d.querySelector('[data-lbl]');
    d.classList.toggle('has', !!fl);
    l.innerHTML = fl ? '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg> ' : '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m21 11-8.5 8.5a5 5 0 0 1-7-7L14 4a3.3 3.3 0 0 1 4.7 4.7L10 17.4a1.7 1.7 0 0 1-2.4-2.4L15 7.6"/></svg> ';
    var t = document.createElement('span'); t.textContent = fl ? fl.name : 'Ajouter un document'; l.appendChild(t);
  }
  f.querySelectorAll('.sd-file').forEach(function (i) { i.addEventListener('change', function () { paint(i.closest('.sd-doc')); err.hidden = true; }); });
  function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
  function buildRecap() {
    var r = f.querySelector('[data-sd-recap]'), tel = f.phone.value;
    r.innerHTML = '<div><span>Activité</span><b>' + esc(actName) + '</b></div><div><span>Nom</span><b>' + esc(f.name.value) + '</b></div><div><span>Téléphone</span><b>' + esc(f.cc.value ? '+' + f.cc.value + ' ' + tel : tel) + '</b></div>';
    var nd = need(), L = f.querySelector('[data-sd-list]'); L.innerHTML = ''; var n = 0;
    nd.forEach(function (k) {
      var fl = fileOf(k); var row = document.createElement('div'); row.className = 'sd-row' + (fl ? '' : ' miss');
      var pdf = fl && (fl.type === 'application/pdf' || /\.pdf$/i.test(fl.name));
      row.innerHTML = '<span class="sd-ft ' + (pdf ? 'pdf' : 'img') + '">' + (pdf ? 'PDF' : 'IMG') + '</span><div><b>' + esc(labels[k]) + '</b><small>' + (fl ? esc(fl.name) + ' · <i>✓ Ajouté</i>' : '<i class="no">Manquant</i>') + '</small></div>';
      var b = document.createElement('button'); b.type = 'button'; b.setAttribute('aria-label', fl ? 'Retirer ce document' : 'Ajouter ce document');
      b.innerHTML = fl ? '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-12M9 7V4h6v3"/></svg>' : '+';
      b.addEventListener('click', function () { if (fl) { f.querySelector('input[name="' + k + '"]').value = ''; paint(f.querySelector('.sd-doc[data-doc="' + k + '"]')); } go(3); });
      row.appendChild(b); L.appendChild(row); if (fl) n++;
    });
    f.querySelector('[data-sd-n]').textContent = n;
  }
  f.querySelectorAll('[data-act]').forEach(function (t) { t.addEventListener('click', function () {
    f.querySelectorAll('[data-act]').forEach(function (o) { var on = o === t; o.classList.toggle('on', on); o.setAttribute('aria-checked', on); });
    if (uni.value !== t.dataset.act) f.querySelectorAll('.sd-file').forEach(function (i) { i.value = ''; paint(i.closest('.sd-doc')); });
    uni.value = t.dataset.act; actName = t.dataset.name; err.hidden = true; }); });
  next.addEventListener('click', function () { if (valid(cur)) go(cur + 1); });
  prev.addEventListener('click', function () { go(cur - 1); });
  dots.forEach(function (d, i) { d.addEventListener('click', function () { if (i + 1 < cur) go(i + 1); }); });
  function resize(file, max, q) {
    return new Promise(function (ok) {
      if (!/^image\//.test(file.type) || file.type === 'image/gif') return ok(file);
      var u = URL.createObjectURL(file), im = new Image();
      im.onload = function () { var k = Math.min(1, max / Math.max(im.width, im.height)), c = document.createElement('canvas'); c.width = Math.round(im.width * k); c.height = Math.round(im.height * k);
        c.getContext('2d').drawImage(im, 0, 0, c.width, c.height); URL.revokeObjectURL(u); c.toBlob(function (b) { ok(b || file); }, 'image/jpeg', q); };
      im.onerror = function () { URL.revokeObjectURL(u); ok(file); }; im.src = u;
    });
  }
  f.addEventListener('submit', function (e) {
    e.preventDefault();
    if (!valid(1)) { go(1); return; } if (!valid(2)) { go(2); return; } if (!valid(3)) { go(3); return; } if (!valid(4)) return;
    var lbl = send.textContent; send.disabled = true; send.textContent = 'Envoi en cours…';
    var fd = new FormData(), jobs = [];
    new FormData(f).forEach(function (v, k) { if (!(v instanceof File)) fd.append(k, v); });
    need().forEach(function (k) { var fl = fileOf(k); if (!fl) return;
      jobs.push(resize(fl, 1800, .85).then(function (b) { fd.append(k, b, b === fl ? fl.name : fl.name.replace(/\.[^.]+$/, '') + '.jpg'); })); });
    Promise.all(jobs).then(function () { return fetch(location.pathname, { method: 'POST', body: fd, credentials: 'same-origin' }); })
      .then(function (r) { location.href = r.url; })
      .catch(function () { send.disabled = false; send.textContent = lbl; bad('Envoi impossible : vérifiez votre connexion et réessayez.'); });
  });
})();
</script>
<?php endif; ?>
  </div>
</section>
<?php view('layout/footer', compact('active'));
