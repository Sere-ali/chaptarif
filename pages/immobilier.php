<?php
$active = 'immobilier';
$x = universe('immobilier');
$id = (int) ($_GET['id'] ?? 0);
$adId = (int) ($_GET['ad'] ?? 0);

// Fiche d'un logement proposé par un bailleur (annonce validée, loyer fixé par lui).
if ($adId) {
    $ad = one("SELECT ps.*, p.name AS pname, p.commune AS pcommune, p.id AS pid FROM provider_services ps JOIN providers p ON p.id = ps.provider_id WHERE ps.id = ? AND p.universe = 'immobilier' AND p.active = 1 AND p.kyc_status = 'verified' AND ps.active = 1 AND ps.status = 'approved'", [$adId]);
    if (!$ad) not_found();
    if (is_post()) {
        csrf_check();
        $me = require_client('/immobilier?ad=' . $adId);
        $vd = (string) ($_POST['visit_date'] ?? '');
        $vt = (string) ($_POST['visit_time'] ?? '');
        if (!valid_future_date($vd, 60) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $vt)) {
            flash('error', 'Choisissez une date et une heure de visite valides.');
        } else {
            insert('visit_requests', ['service_id' => $adId, 'provider_id' => (int) $ad['pid'], 'user_id' => (int) $me['id'], 'visit_date' => $vd, 'visit_time' => $vt, 'message' => mb_substr(trim((string) ($_POST['message'] ?? '')), 0, 500), 'status' => 'nouvelle', 'created_at' => date('Y-m-d H:i:s')]);
            flash('success', 'Demande de visite envoyée. Le bailleur vous contactera pour confirmer.');
        }
        redirect('/immobilier?ad=' . $adId);
    }
    $title = $ad['title'];
    $desc = mb_substr((string) $ad['description'], 0, 150);
    $ll = listing_lines('immobilier', $ad['attrs'] ?? null);
    $taken = (int) val("SELECT COUNT(*) FROM bookings WHERE universe = 'immobilier' AND item_type = 'listing' AND item_id = ? AND status IN ('BLOQUE','VALIDE','EN_LITIGE')", [$adId]);
    view('layout/header', compact('title', 'desc', 'active'));
    ?>
    <section class="section-tight">
      <div class="container" style="max-width:860px">
        <nav class="crumbs dark"><a href="/">Accueil</a> › <a href="/immobilier">Immobilier</a> › <?= e($ad['title']) ?></nav>
        <?php if ($ad['photo_url']): ?><img src="<?= e(cld($ad['photo_url'], 'w_1200,h_700,c_fill,q_auto,f_auto')) ?>" alt="<?= e($ad['title']) ?>" style="width:100%;border-radius:18px;margin-bottom:14px"><?php endif; ?>
        <div class="two-col wide-left">
          <div>
            <h1 class="h2"><?= e($ad['title']) ?></h1>
            <p class="muted">par <a href="/profil-prestataire?id=<?= (int) $ad['pid'] ?>"><?= e($ad['pname']) ?></a> ·  <?= e($ad['pcommune']) ?></p>
            <?php if ($ll): ?><ul class="ps-attrs" style="display:block"><?php foreach ($ll as [$lk, $lv]): ?><li><b><?= e($lk) ?> :</b> <?= e($lv) ?></li><?php endforeach; ?></ul><?php endif; ?>
            <?php if ($ad['description']): ?><p><?= nl2br(e((string) $ad['description'])) ?></p><?php endif; ?>
          </div>
          <aside class="sticky">
            <form class="card form-card" method="post" action="/immobilier?ad=<?= (int) $ad['id'] ?>">
              <?= csrf_field() ?>
              <div class="big-price"><?= fcfa($ad['price']) ?><em>/ mois</em></div>
              <label class="fld"><span>Date de visite</span><input type="date" name="visit_date" required min="<?= date('Y-m-d', strtotime('+1 day')) ?>" max="<?= date('Y-m-d', strtotime('+60 days')) ?>"></label>
              <label class="fld"><span>Heure de visite</span><input type="time" name="visit_time" required value="10:00"></label>
              <label class="fld"><span>Message (facultatif)</span><textarea name="message" rows="2" maxlength="500"></textarea></label>
              <button class="btn btn-primary btn-block btn-lg">Demande de visite</button>
              <p class="fine">Aucun paiement à cette étape. Le bailleur confirme le créneau avec vous.</p>
            </form>
          </aside>
        </div>
      </div>
    </section>
    <?php
    view('layout/footer', compact('active'));
    return;
}

if ($id) {
    not_found();
    $p = one('SELECT * FROM properties WHERE id = ? AND active = 1', [$id]);
    if (!$p) not_found();
    $imgs = json_decode((string) $p['images'], true) ?: [];
    $title = $p['title'];
    $desc = mb_substr($p['description'], 0, 150);
    $ci = valid_future_date($_GET['checkin'] ?? null, 365) ? $_GET['checkin'] : date('Y-m-d', strtotime('+1 day'));
    $co = date('Y-m-d', strtotime($ci . ' +2 days'));
    view('layout/header', compact('title', 'desc', 'active'));
    ?>
    <section class="section-tight">
      <div class="container">
        <nav class="crumbs dark"><a href="/">Accueil</a> › <a href="/immobilier">Immobilier</a> › <?= e($p['quartier']) ?></nav>
        <div class="gallery g<?= min(5, max(1, count($imgs))) ?>" data-gallery>
          <?php foreach (array_slice($imgs, 0, 5) as $i => $src): ?>
            <img class="<?= $i === 0 ? 'g-main' : '' ?>" src="<?= e(cld($src, $i === 0 ? 'w_1200,h_800,c_fill,q_auto,f_auto' : 'w_600,h_400,c_fill,q_auto,f_auto')) ?>" alt="<?= e($p['title']) ?> — photo <?= $i + 1 ?>" loading="<?= $i ? 'lazy' : 'eager' ?>">
          <?php endforeach; ?>
        </div>
        <div class="two-col wide-left mt">
          <div>
            <div class="prop-tags"><span class="badge badge-purple"><?= e($p['type']) ?></span><?php if ($p['certified']): ?><span class="badge badge-green">Bailleur certifié ChapTarif ✓</span><?php endif; ?></div>
            <h1 class="h2"><?= e($p['title']) ?></h1>
            <p class="muted"> <?= e($p['quartier']) ?>, <?= e($p['commune']) ?> ·  jusqu'à <?= (int) $p['capacity'] ?> voyageurs</p>
            <p><?= nl2br(e($p['description'])) ?></p>
            <h3 class="h4">Équipements</h3>
            <div class="amen"><?php foreach (array_filter(array_map('trim', explode(',', (string) $p['amenities']))) as $a): ?><span>✓ <?= e($a) ?></span><?php endforeach; ?></div>
            <div class="guard">
              <h4> Fin des faux démarcheurs</h4>
              <ul><li>Le bailleur a fourni son titre foncier ou mandat certifié.</li><li>Le logement a été inspecté physiquement par notre équipe.</li><li>Votre paiement n'est versé au bailleur qu'après la remise des clés en main propre.</li></ul>
            </div>
          </div>
          <aside class="sticky">
            <form class="card form-card" method="post" action="/reserver" data-immo data-night="<?= (int) $p['price_night'] ?>" data-week="<?= (int) $p['price_week'] ?>">
              <?= csrf_field() ?>
              <input type="hidden" name="universe" value="immobilier"><input type="hidden" name="property" value="<?= (int) $p['id'] ?>">
              <div class="big-price"><?= fcfa($p['price_night']) ?><em>/ nuit</em></div>
              <?php if ($p['price_week']): ?><small class="muted">ou <?= fcfa($p['price_week']) ?> / semaine</small><?php endif; ?>
              <div class="row2 mt">
                <label class="fld"><span>Arrivée</span><input type="date" name="checkin" value="<?= e($ci) ?>" min="<?= date('Y-m-d') ?>" required></label>
                <label class="fld"><span>Départ</span><input type="date" name="checkout" value="<?= e($co) ?>" min="<?= date('Y-m-d', strtotime('+1 day')) ?>" required></label>
              </div>
              <label class="fld"><span>Voyageurs</span><select name="guests"><?php for ($i = 1; $i <= (int) $p['capacity']; $i++): ?><option><?= $i ?></option><?php endfor; ?></select></label>
              <div class="total-box"><div><span data-nights>—</span><b data-immo-total>—</b></div></div>
              <button class="btn btn-primary btn-block btn-lg">Réserver mes dates</button>
              <p class="fine"> L'argent est bloqué et versé uniquement à l'arrivée / remise des clés.</p>
            </form>
          </aside>
        </div>
      </div>
    </section>
    <?php
    view('layout/footer', compact('active'));
    return;
}

$title = 'Location d\'appartements et de villas certifiés à Abidjan';
$desc = 'Appartements, studios et villas à louer à Abidjan, inspectés et certifiés. Photos réelles, paiement sous séquestre jusqu\'à la remise des clés.';
$commune = (string) ($_GET['commune'] ?? '');
$type = (string) ($_GET['type'] ?? '');
$cat = (string) ($_GET['cat'] ?? '');
$catType = ['studio' => 'Studio', 'villa' => 'Villa', 'duplex' => 'Duplex'];
if ($type === '' && isset($catType[$cat])) $type = $catType[$cat];
$catMap = [
    'appart' => ['label' => 'Appartement et Villa', 'desc' => 'Studios, chambres et appartements à louer', 'types' => ['Studio', '1 chambre salon', '2 chambres salon', '3 chambres salon', '4 chambres salon'], 'img' => 'univers-immobilier', 'color' => '#2E7D5B'],
];
// Écran de sélection façon app, affiché uniquement sur mobile et seulement
// tant qu'aucun filtre n'est actif (avant que la personne ait choisi une famille de biens).
$meuble = ($_GET['meuble'] ?? '') === '1';
$classique = ($_GET['meuble'] ?? '') === '0';
$checkin = valid_future_date($_GET['checkin'] ?? null, 730) ? (string) $_GET['checkin'] : '';
$checkout = ($checkin !== '' && valid_future_date($_GET['checkout'] ?? null, 760) && $_GET['checkout'] > $checkin) ? (string) $_GET['checkout'] : '';
$bodyClass = (!isset($_GET['go']) && $cat === '' && $type === '' && $commune === '' && !$meuble && !$classique) ? 'immo-m' : '';
$tph = implode(',', array_fill(0, count(PROPERTY_TYPES), '?'));
$sql = "SELECT * FROM properties WHERE active = 1 AND type IN ($tph)";
$params = PROPERTY_TYPES;
if ($commune !== '') { $sql .= ' AND commune = ?'; $params[] = $commune; }
if ($type !== '') {
    $sql .= ' AND type = ?';
    $params[] = $type;
} elseif ($cat !== '' && isset($catMap[$cat])) {
    $ph = implode(',', array_fill(0, count($catMap[$cat]['types']), '?'));
    $sql .= " AND type IN ($ph)";
    array_push($params, ...$catMap[$cat]['types']);
}
$chooser = false;
$counts = [];
foreach (all("SELECT type, COUNT(*) n FROM properties WHERE active = 1 GROUP BY type") as $r) $counts[$r['type']] = (int) $r['n'];
$props = all($sql . ' ORDER BY certified DESC, price_night', $params);
$ci = valid_future_date($_GET['checkin'] ?? null, 365) ? $_GET['checkin'] : '';
view('layout/header', compact('title', 'desc', 'active', 'bodyClass'));
?>
<section class="section-tight">
  <div class="container">
    <?php if ($chooser): ?>
      <h2 class="h3">Recherche appartement</h2>
      <p class="muted">Choisissez le type de logement :</p>
      <div class="d-list" style="max-width:760px">
        <?php foreach (PROPERTY_TYPES as $t): ?>
          <a class="d-item" href="/immobilier?<?= http_build_query(['cat' => 'appart', 'type' => $t]) ?>" style="--c:#2E7D5B">
            <span class="d-item-body"><b><?= e($t) ?></b><small><?= ($counts[$t] ?? 0) ? (int) $counts[$t] . ' logement' . ($counts[$t] > 1 ? 's' : '') . ' disponible' . ($counts[$t] > 1 ? 's' : '') : 'Bientôt disponible' ?></small></span>
            <span class="d-item-btn">Voir <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 5l7 7-7 7"/></svg></span>
          </a>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
    <?php
      $dispo = valid_future_date($_GET['dispo'] ?? null, 730) ? (string) $_GET['dispo'] : '';
      $nch = max(0, min(30, (int) ($_GET['chambres'] ?? 0)));
      $chips = [];
      $chips[] = $type !== '' ? $type : ($cat === 'maison' ? 'Villa ou Duplex' : (in_array($cat, ['appart', 'apt'], true) ? 'Appartement' : 'Appartement, Villa et Duplex'));
      $pers = max(0, min(30, (int) ($_GET['pers'] ?? 0)));
      if ($meuble) $chips[] = 'Meublé';
      if ($meuble && $pers > 1) $chips[] = $pers . ' personnes';
      if ($nch) $chips[] = $nch . ($nch >= 5 ? '+' : '') . ' chambre' . ($nch > 1 ? 's' : '');
      if (!empty($_GET['piscine'])) $chips[] = 'Piscine';
      if (!empty($_GET['jardin'])) $chips[] = 'Jardin';
      if (!empty($_GET['garage'])) $chips[] = 'Garage';
      if ($commune !== '') $chips[] = $commune;
      if ($dispo !== '') $chips[] = 'Dès le ' . fmt_date($dispo);
      if ($meuble && $checkin !== '') $chips[] = 'Du ' . fmt_date($checkin) . ($checkout !== '' ? ' au ' . fmt_date($checkout) : '');
    ?>
    <div class="res-top">
      <h1 class="h3">Logements disponibles</h1>
      <a href="/immobilier" class="res-edit">Modifier</a>
    </div>
    <div class="res-chips"><?php foreach ($chips as $c): ?><span><?= e($c) ?></span><?php endforeach; ?></div>
    <?php
      {
          $adsTitle = ''; $adsEmptyMsg = 'Aucun logement disponible pour cette sélection pour le moment. Essayez une autre commune ou un autre type de logement.';
          $adsUniverse = 'immobilier'; $adsType = $type; $adsCommune = $commune; $adsDispo = ($meuble && $checkin !== '') ? $checkin : $dispo;
          $adsChambres = $nch; $adsPiscine = !empty($_GET['piscine']); $adsJardin = !empty($_GET['jardin']); $adsGarage = !empty($_GET['garage']); $adsMeuble = $meuble ? 'oui' : ($classique ? 'non' : '');
          $adsPers = $meuble ? $pers : 0;
          if ($type === '') $adsTypes = $cat === 'maison' ? ['Villa', 'Duplex'] : ($cat === 'apt' ? array_values(array_diff(PROPERTY_TYPES, ['Villa', 'Duplex', 'Studio'])) : ($cat === 'appart' ? array_values(array_diff(PROPERTY_TYPES, ['Villa', 'Duplex'])) : []));
          include __DIR__ . '/../views/provider_ads.php';
      } ?>
    <?php endif; ?>
  </div>
</section>

<?php if (str_contains($bodyClass, 'immo-m')): ?>
<!-- Écran de sélection mobile façon application -->
<section class="d-home">
  <div class="container d-top">
    <a href="/" class="d-back" aria-label="Retour à l'accueil"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M15 18l-6-6 6-6"/></svg></a>
    <h1 class="d-top-title">Immobilier</h1>
    <a href="/" class="d-home-link"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M3 11.5 12 4l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/></svg><span class="dh-t"> Chez vous</span></a>
    <button class="lang-btn d-lang" type="button" data-lang-toggle aria-label="Langue / Language"><?= ($_COOKIE['ct_lang'] ?? '') === 'en' ? 'EN' : 'FR' ?></button>
  </div>
  <div class="immo-land">
    <div class="il-banner">
      <div><h2>Trouvez votre logement en Côte d’Ivoire</h2><i class="il-ul"></i></div>
      <img src="/assets/img/immo-banner-villa.jpg" alt="" width="502" height="274">
    </div>
    <form class="il-search" id="ilMain" method="get" action="/immobilier" novalidate>
      <input type="hidden" name="go" value="1">
      <input type="hidden" name="meuble" value="0">
      <?php foreach (['cat', 'chambres', 'commune', 'dispo', 'checkin', 'checkout', 'pers'] as $hn): ?><input type="hidden" name="<?= $hn ?>" value=""><?php endforeach; ?>
      <?php foreach (['piscine', 'jardin', 'garage'] as $hn): ?><input type="hidden" name="<?= $hn ?>" value="" disabled><?php endforeach; ?>
      <div class="ilc-grid" role="radiogroup" aria-label="Type de location">
        <button type="button" class="ilc ilc-on" data-mode="0" role="radio" aria-checked="true"><i class="ilc-chk"></i><svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="#1E7A3E" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M3 11.5 12 4l9 7.5V20a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1z"/><path d="M9 21v-6h6v6M9.5 11h1M13.5 11h1"/></svg><b>Location classique</b><small>Appartement, villa, duplex</small><img src="/assets/img/immo-card-classique.jpg" alt="" width="378" height="148" loading="lazy"></button>
        <button type="button" class="ilc" data-mode="1" role="radio" aria-checked="false"><i class="ilc-chk"></i><svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="#1E7A3E" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M5 11V8a3 3 0 0 1 3-3h8a3 3 0 0 1 3 3v3"/><path d="M3 13a2 2 0 0 1 4 0v1h10v-1a2 2 0 0 1 4 0v5H3z"/><path d="M6 18v2M18 18v2"/></svg><b>Location meublée</b><small>Appartement, villa, duplex meublés</small><img src="/assets/img/immo-card-meuble.jpg" alt="" width="374" height="146" loading="lazy"></button>
      </div>
      <button class="btn btn-primary btn-block btn-lg"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><circle cx="11" cy="11" r="6.5"/><path d="m16 16 4.5 4.5"/></svg> Trouver un logement</button>
    </form>

    <div class="il-sheet" id="ilSheet" hidden>
      <div class="il-sheet-bg" data-close-sheet></div>
      <div class="il-sheet-box il-villa" role="dialog" aria-modal="true" aria-label="Location classique">
        <img class="il-villa-img" src="/assets/img/immo-card-appart.jpg" alt="" width="958" height="306">
        <button type="button" class="ils-x" data-close-sheet aria-label="Fermer">&times;</button>
        <div class="il-sheet-head">
          <span class="il-hico"><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 11.5 12 4l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/></svg></span>
          <b>Location classique<small>Définissez vos critères de recherche</small></b>
        </div>
        <label class="il-row"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#148A63" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s7-6.2 7-11.5A7 7 0 0 0 5 9.5C5 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/></svg><span>Commune ou quartier</span><input data-s-commune list="immo-communes-l" placeholder="Choisir" maxlength="60" autocomplete="off"><svg class="il-chev" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#0F1B2D" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="m9 6 6 6-6 6"/></svg></label>
        <datalist id="immo-communes-l"><?php foreach (communes() as $cm): ?><option value="<?= e($cm) ?>"><?php endforeach; ?></datalist>
        <div class="il-row ils-date" data-datebox><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#148A63" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3.5" y="5" width="17" height="15" rx="2.5"/><path d="M3.5 10h17M8 3v4M16 3v4"/></svg><span>À partir de</span><span class="ils-pill"><em data-show>Choisir une date</em><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#4B5B6E" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3.5" y="5" width="17" height="15" rx="2.5"/><path d="M3.5 10h17M8 3v4M16 3v4"/></svg><input type="date" data-s-dispo min="<?= date('Y-m-d') ?>" aria-label="À partir de"></span></div>
        <div class="il-row ils-type"><div class="il-bed-t"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#148A63" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M3 11.5 12 4l9 7.5V20a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1z"/><path d="M9 21v-6h6v6M9.5 11h1M13.5 11h1"/></svg><span>Type de logement</span></div>
          <div class="ils-types">
            <button type="button" class="ils-t" data-cat="studio"><i class="ilc-chk"></i><svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="#1E7A3E" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 18V8M21 18v-5a3 3 0 0 0-3-3H8v8M3 14h18M3 18h18"/><circle cx="6" cy="11" r="1.5"/></svg><span>Studio</span></button>
            <button type="button" class="ils-t" data-cat="apt"><i class="ilc-chk"></i><svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="#1E7A3E" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="3" width="14" height="18" rx="1.5"/><path d="M9 7h1.5M13.5 7H15M9 11h1.5M13.5 11H15M9 15h1.5M13.5 15H15M10.5 21v-3h3v3"/></svg><span>Appartement</span></button>
            <button type="button" class="ils-t" data-cat="maison"><i class="ilc-chk"></i><svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="#1E7A3E" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 11.5 12 4l9 7.5V20a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1z"/><path d="M9 21v-6h6v6"/></svg><span>Villa ou Duplex</span></button>
          </div>
        </div>
        <div class="il-row il-bed"><div class="il-bed-t"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#148A63" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 18V8M21 18v-5a3 3 0 0 0-3-3H8v8M3 14h18M3 18h18"/><circle cx="6" cy="11" r="1.5"/></svg><span>Nombre de chambres</span></div>
          <div class="il-chips il-chips5" role="group" aria-label="Nombre de chambres">
            <?php foreach ([1, 2, 3, 4, 5] as $n): ?><button type="button" class="il-ch" data-ch="<?= $n ?>"><?= $n ?><?= $n === 5 ? '+' : '' ?></button><?php endforeach; ?>
          </div>
        </div>
        <div class="il-extras" data-extras hidden>
          <label class="il-row il-sw"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#148A63" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 17c2 0 2-1.5 4.5-1.5S9.5 17 12 17s2-1.5 4.5-1.5S19 17 21 17M3 21c2 0 2-1.5 4.5-1.5S9.5 21 12 21s2-1.5 4.5-1.5S19 21 21 21M8 14V5a2 2 0 0 1 4 0M16 14V5a2 2 0 0 0-4 0M8 9h8"/></svg><span>Piscine</span><input type="checkbox" data-s-x="piscine"><i></i></label>
          <label class="il-row il-sw"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#148A63" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21v-9M12 12c0-4-3-7-8-7 0 4 3 7 8 7zM12 12c0-4 3-7 8-7 0 4-3 7-8 7z"/></svg><span>Jardin</span><input type="checkbox" data-s-x="jardin"><i></i></label>
          <label class="il-row il-sw"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#148A63" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 17h14M3 13l2-6h14l2 6v4H3zM7 17v2M17 17v2"/></svg><span>Garage</span><input type="checkbox" data-s-x="garage"><i></i></label>
        </div>
        <button type="button" class="btn btn-primary btn-block btn-lg" data-sheet-ok><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="6.5"/><path d="m16 16 4.5 4.5"/></svg> Rechercher</button>
      </div>
    </div>

    <div class="ilm" id="ilMeuble" hidden>
      <form class="ilm-box" method="get" action="/immobilier" novalidate role="dialog" aria-modal="true" aria-label="Location meublée">
        <input type="hidden" name="go" value="1"><input type="hidden" name="meuble" value="1"><input type="hidden" name="pers" value="1">
        <div class="ilm-top"><button type="button" class="ilm-back" data-close-meuble aria-label="Retour"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg></button><b>Immobilier</b><span></span></div>
        <div class="ilm-ban">
          <span class="ilm-bico"><svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="#0F3FB0" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 18V8M21 18v-5a3 3 0 0 0-3-3H8v8M3 14h18M3 18h18"/><circle cx="6" cy="11" r="1.5"/></svg></span>
          <div><h2>Location meublée</h2><p>Trouvez un logement meublé pour un court ou moyen séjour.</p><i class="il-ul"></i></div>
          <img src="/assets/img/immo-meuble-banner.jpg" alt="" width="375" height="246">
        </div>
        <div class="ilm-tabs" role="tablist">
          <button type="button" class="ilm-tab" role="tab" aria-selected="false" data-tab-classic><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 11.5 12 4l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/></svg><span>Appartement, Villa et Duplex</span></button>
          <button type="button" class="ilm-tab ilm-on" role="tab" aria-selected="true"><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 18V8M21 18v-5a3 3 0 0 0-3-3H8v8M3 14h18M3 18h18"/><circle cx="6" cy="11" r="1.5"/></svg><span>Location meublée</span><i class="ilm-ok"></i></button>
        </div>
        <div class="ilm-card"><div class="ilm-ct"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#0F3FB0" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M3 11.5 12 4l9 7.5V20a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1z"/><path d="M9 21v-6h6v6M9.5 11h1M13.5 11h1"/></svg><b>Type de logement</b></div>
          <div class="ilm-radios">
            <label><input type="radio" name="cat" value="appart" checked><i></i><span>Appartement</span></label>
            <label><input type="radio" name="cat" value="villa"><i></i><span>Villa</span></label>
            <label><input type="radio" name="cat" value="duplex"><i></i><span>Duplex</span></label>
          </div>
        </div>
        <label class="ilm-card ilm-line"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#0F3FB0" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s7-6.2 7-11.5A7 7 0 0 0 5 9.5C5 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/></svg><span class="ilm-lt"><b>Commune ou quartier</b><input name="commune" list="immo-communes-l" placeholder="Ex. : Cocody, Abobo, Zone 4…" maxlength="60" autocomplete="off"></span><svg class="il-chev" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#0F1B2D" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="m9 6 6 6-6 6"/></svg></label>
        <div class="ilm-card ilm-line ilm-date" data-datebox><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#0F3FB0" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3.5" y="5" width="17" height="15" rx="2.5"/><path d="M3.5 10h17M8 3v4M16 3v4"/></svg><span class="ilm-lt"><b>Date d’arrivée</b><em data-show>Sélectionnez la date</em></span><svg class="ilm-cal" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#0F3FB0" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3.5" y="5" width="17" height="15" rx="2.5"/><path d="M3.5 10h17M8 3v4M16 3v4"/></svg><input type="date" name="checkin" min="<?= date('Y-m-d') ?>" aria-label="Date d’arrivée"></div>
        <div class="ilm-card ilm-line ilm-date" data-datebox><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#0F3FB0" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3.5" y="5" width="17" height="15" rx="2.5"/><path d="M3.5 10h17M8 3v4M16 3v4"/></svg><span class="ilm-lt"><b>Date de départ</b><em data-show>Sélectionnez la date</em></span><svg class="ilm-cal" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#0F3FB0" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3.5" y="5" width="17" height="15" rx="2.5"/><path d="M3.5 10h17M8 3v4M16 3v4"/></svg><input type="date" name="checkout" min="<?= date('Y-m-d', strtotime('+1 day')) ?>" aria-label="Date de départ"></div>
        <div class="ilm-card ilm-line"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#0F3FB0" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="8" r="3.2"/><path d="M3 20c0-3.2 2.7-5.5 6-5.5s6 2.3 6 5.5"/><circle cx="17" cy="9" r="2.4"/><path d="M17 14.3c2.4.2 4 1.9 4 4.2"/></svg><span class="ilm-lt"><b>Nombre de personnes</b></span>
          <span class="ilm-step"><button type="button" data-pers="-1" aria-label="Moins">−</button><output data-pers-out>1</output><button type="button" data-pers="1" aria-label="Plus">+</button></span></div>
        <p class="ilm-err" data-ilm-err hidden></p>
        <button type="submit" class="btn btn-block btn-lg ilm-go"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><circle cx="11" cy="11" r="6.5"/><path d="m16 16 4.5 4.5"/></svg> Rechercher</button>
      </form>
    </div>

    <script>
    (function () {
      var main = document.getElementById('ilMain'), sh = document.getElementById('ilSheet'), ml = document.getElementById('ilMeuble');
      var cards = document.querySelectorAll('.ilc'), mf = ml.querySelector('form');
      function q(el, s) { return el.querySelector(s); }
      function setMode(m) {
        Array.prototype.forEach.call(cards, function (c) { var on = +c.dataset.mode === m; c.classList.toggle('ilc-on', on); c.setAttribute('aria-checked', on); });
        main.elements.meuble.value = m;
      }
      function fmt(v) { var d = v.split('-'); return d.length === 3 ? d[2] + '/' + d[1] + '/' + d[0] : v; }
      // Champs date : texte d'aide remplacé par la date choisie, sélecteur ouvert au toucher
      Array.prototype.forEach.call(document.querySelectorAll('[data-datebox]'), function (b) {
        var i = q(b, 'input[type=date]'), t = q(b, '[data-show]'), ph = t.textContent;
        function upd() { t.textContent = i.value ? fmt(i.value) : ph; b.classList.toggle('has', !!i.value); }
        i.addEventListener('change', upd); i.addEventListener('input', upd);
        b.addEventListener('click', function (e) { if (e.target !== i && i.showPicker) try { i.showPicker(); } catch (x) {} });
      });
      // --- fenêtre « Location classique »
      var cat = '', ch = '', cats = sh.querySelectorAll('.ils-t'), chs = sh.querySelectorAll('.il-ch'), ex = q(sh, '[data-extras]');
      Array.prototype.forEach.call(cats, function (b) { b.addEventListener('click', function () {
        cat = (cat === b.dataset.cat) ? '' : b.dataset.cat;
        Array.prototype.forEach.call(cats, function (o) { o.classList.toggle('on', o.dataset.cat === cat); });
        var mz = cat === 'maison'; ex.hidden = !mz; if (!mz) Array.prototype.forEach.call(ex.querySelectorAll('input'), function (i) { i.checked = false; });
      }); });
      Array.prototype.forEach.call(chs, function (b) { b.addEventListener('click', function () {
        ch = (ch === b.dataset.ch) ? '' : b.dataset.ch;
        Array.prototype.forEach.call(chs, function (o) { o.classList.toggle('on', o.dataset.ch === ch); });
      }); });
      q(sh, '[data-sheet-ok]').addEventListener('click', function () {
        var e = main.elements;
        e.cat.value = cat; e.chambres.value = ch; e.commune.value = q(sh, '[data-s-commune]').value.trim(); e.dispo.value = q(sh, '[data-s-dispo]').value;
        ['piscine', 'jardin', 'garage'].forEach(function (k) { var on = q(sh, '[data-s-x="' + k + '"]').checked; e[k].disabled = !on; e[k].value = on ? '1' : ''; });
        e.checkin.value = ''; e.checkout.value = ''; e.pers.value = '';
        sh.hidden = true;
        main.submit();
      });
      // --- page « Location meublée »
      var pers = 1, out = q(ml, '[data-pers-out]'), err = q(ml, '[data-ilm-err]');
      Array.prototype.forEach.call(ml.querySelectorAll('[data-pers]'), function (b) { b.addEventListener('click', function () {
        pers = Math.max(1, Math.min(30, pers + +b.dataset.pers)); out.textContent = pers; mf.elements.pers.value = pers;
      }); });
      mf.elements.checkin.addEventListener('change', function () {
        var d = mf.elements.checkin.value; if (!d) return;
        var n = new Date(d + 'T00:00:00'); n.setDate(n.getDate() + 1);
        var iso = n.getFullYear() + '-' + String(n.getMonth() + 1).padStart(2, '0') + '-' + String(n.getDate()).padStart(2, '0');
        mf.elements.checkout.min = iso;
        if (mf.elements.checkout.value && mf.elements.checkout.value < iso) { mf.elements.checkout.value = ''; mf.elements.checkout.dispatchEvent(new Event('change')); }
      });
      mf.addEventListener('submit', function (e) {
        if (mf.elements.checkin.value && !mf.elements.checkout.value) {
          e.preventDefault(); err.textContent = 'Choisissez aussi votre date de départ.'; err.hidden = false;
          var b = ml.querySelectorAll('.ilm-date')[1]; if (b && b.scrollIntoView) b.scrollIntoView({ block: 'center' });
        }
      });
      // --- ouverture / fermeture
      function openMeuble() { ml.hidden = false; document.body.classList.add('ilm-open'); ml.scrollTop = 0; }
      function closeMeuble() { ml.hidden = true; document.body.classList.remove('ilm-open'); }
      Array.prototype.forEach.call(cards, function (c) { c.addEventListener('click', function () {
        var m = +c.dataset.mode; setMode(m);
        if (m) openMeuble(); else sh.hidden = false;
      }); });
      q(ml, '[data-close-meuble]').addEventListener('click', closeMeuble);
      q(ml, '[data-tab-classic]').addEventListener('click', function () { closeMeuble(); setMode(0); sh.hidden = false; });
      sh.addEventListener('click', function (e) { if (e.target.closest('[data-close-sheet]')) sh.hidden = true; });
      document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { sh.hidden = true; closeMeuble(); } });
    })();
    </script>
  </div>
</section>
<?php endif; ?>

<?php view('layout/footer', compact('active'));
