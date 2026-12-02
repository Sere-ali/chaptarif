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
      $chips[] = $type !== '' ? $type : ($cat === 'maison' ? 'Maison / Villa / Duplex' : ($cat === 'appart' ? 'Appartement' : 'Appartement, Villa et Duplex'));
      if ($meuble) $chips[] = 'Meublé';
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
          if ($type === '') $adsTypes = $cat === 'maison' ? ['Villa', 'Duplex'] : ($cat === 'appart' ? array_values(array_diff(PROPERTY_TYPES, ['Villa', 'Duplex'])) : []);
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
      <div><h2>Trouvez votre prochain logement</h2><p>Appartements, villas et duplex à louer en Côte d’Ivoire.</p></div>
      <img src="/assets/img/immo-banner-villa.jpg" alt="" width="502" height="274">
    </div>
    <form class="il-search" method="get" action="/immobilier" novalidate>
      <input type="hidden" name="go" value="1">
      <input type="hidden" name="meuble" value="" disabled>
      <div class="il-fields">
      <label class="il-fld"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#1E7A3E" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s7-6.2 7-11.5A7 7 0 0 0 5 9.5C5 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/></svg><input name="commune" list="immo-communes-l" placeholder="Choisir une commune ou un quartier" aria-label="Commune ou quartier" maxlength="60" autocomplete="off"></label>
      <datalist id="immo-communes-l"><?php foreach (communes() as $cm): ?><option value="<?= e($cm) ?>"><?php endforeach; ?></datalist>
      <label class="il-fld"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#1E7A3E" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3.5" y="5" width="17" height="15" rx="2.5"/><path d="M3.5 10h17M8 3v4M16 3v4"/></svg><input type="date" name="dispo" aria-label="Date de disponibilité" min="<?= date('Y-m-d') ?>"><em>Date de disponibilité</em></label>
      </div>
      <div class="il-modes">
        <button type="button" class="il-mode" data-mode="0"><svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="#1E7A3E" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M3 11.5 12 4l9 7.5V20a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1z"/><path d="M9 21v-6h6v6M9.5 11h1M13.5 11h1"/></svg><b>Appartement, Villa et Duplex</b></button>
        <button type="button" class="il-mode" data-mode="1"><svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="#1E7A3E" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M5 11V8a3 3 0 0 1 3-3h8a3 3 0 0 1 3 3v3"/><path d="M3 13a2 2 0 0 1 4 0v1h10v-1a2 2 0 0 1 4 0v5H3z"/><path d="M6 18v2M18 18v2"/></svg><b>Meublé</b><small>(Appartement, villa, duplex)</small></button>
      </div>
      <button class="btn btn-primary btn-block btn-lg"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><circle cx="11" cy="11" r="6.5"/><path d="m16 16 4.5 4.5"/></svg> Trouver un logement</button>
    </form>
    <div class="il-sheet" id="ilSheet" hidden>
      <div class="il-sheet-bg" data-close-sheet></div>
      <form class="il-sheet-box il-villa" method="get" action="/immobilier" role="dialog" aria-modal="true" aria-label="Affinez votre recherche">
        <input type="hidden" name="go" value="1">
        <input type="hidden" name="meuble" value="" disabled>
        <input type="hidden" name="chambres" value="">
        <img class="il-villa-img" src="/assets/img/immo-card-appart.jpg" alt="" width="958" height="306" data-sh-img>
        <div class="il-sheet-head">
          <span class="il-hico"><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 11.5 12 4l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/></svg></span>
          <b>Affinez votre recherche<small data-sh-sub>Trouvez le logement qui vous convient.</small></b>
          <button type="button" class="il-x" data-close-sheet aria-label="Fermer">&times;</button>
        </div>
        <label class="il-row"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#148A63" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 11.5 12 4l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/></svg><span>Type de logement</span><select name="cat" data-sh-cat><option value="appart">Appartement</option><option value="maison">Maison / Villa / Duplex</option></select></label>
        <div class="il-row il-bed"><div class="il-bed-t"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#148A63" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 18V8M21 18v-5a3 3 0 0 0-3-3H8v8M3 14h18M3 18h18"/><circle cx="6" cy="11" r="1.5"/></svg><span>Nombre de chambres</span></div>
          <div class="il-chips" role="group" aria-label="Nombre de chambres">
            <?php foreach ([1, 2, 3, 4, 5] as $n): ?><button type="button" class="il-ch" data-ch="<?= $n ?>"><?= $n ?><?= $n === 5 ? '+' : '' ?></button><?php endforeach; ?>
            <button type="button" class="il-ch il-ch-o" data-ch="other">Autre <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg></button>
          </div>
          <input type="number" class="il-other" min="1" max="30" inputmode="numeric" placeholder="Nombre de chambres" aria-label="Autre nombre de chambres" hidden data-ch-other>
        </div>
        <div class="il-extras" data-extras hidden>
          <label class="il-row il-sw"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#148A63" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 17c2 0 2-1.5 4.5-1.5S9.5 17 12 17s2-1.5 4.5-1.5S19 17 21 17M3 21c2 0 2-1.5 4.5-1.5S9.5 21 12 21s2-1.5 4.5-1.5S19 21 21 21M8 14V5a2 2 0 0 1 4 0M16 14V5a2 2 0 0 0-4 0M8 9h8"/></svg><span>Piscine</span><input type="checkbox" name="piscine" value="1" disabled><i></i></label>
          <label class="il-row il-sw"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#148A63" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21v-9M12 12c0-4-3-7-8-7 0 4 3 7 8 7zM12 12c0-4 3-7 8-7 0 4-3 7-8 7z"/></svg><span>Jardin</span><input type="checkbox" name="jardin" value="1" disabled><i></i></label>
          <label class="il-row il-sw"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#148A63" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 17h14M3 13l2-6h14l2 6v4H3zM7 17v2M17 17v2"/></svg><span>Garage</span><input type="checkbox" name="garage" value="1" disabled><i></i></label>
        </div>
        <label class="il-row"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#148A63" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s7-6.2 7-11.5A7 7 0 0 0 5 9.5C5 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/></svg><span>Commune ou quartier</span><input name="commune" list="immo-communes-l" placeholder="Choisir" maxlength="60" autocomplete="off"></label>
        <label class="il-row" data-row-dispo><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#148A63" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3.5" y="5" width="17" height="15" rx="2.5"/><path d="M3.5 10h17M8 3v4M16 3v4"/></svg><span>Date de disponibilité</span><input type="date" name="dispo" min="<?= date('Y-m-d') ?>"></label>
        <label class="il-row" data-row-stay hidden><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#148A63" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3.5" y="5" width="17" height="15" rx="2.5"/><path d="M3.5 10h17M8 3v4M16 3v4"/></svg><span>Date d’arrivée</span><input type="date" name="checkin" min="<?= date('Y-m-d') ?>" disabled></label>
        <label class="il-row" data-row-stay hidden><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#148A63" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3.5" y="5" width="17" height="15" rx="2.5"/><path d="M3.5 10h17M8 3v4M16 3v4"/></svg><span>Date de départ</span><input type="date" name="checkout" min="<?= date('Y-m-d', strtotime('+1 day')) ?>" disabled></label>
        <button type="submit" class="btn btn-primary btn-block btn-lg"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><circle cx="11" cy="11" r="6.5"/><path d="m16 16 4.5 4.5"/></svg> Valider ma recherche</button>
      </form>
    </div>
    <script>
    (function () {
      var main = document.querySelector('.il-search'), sh = document.getElementById('ilSheet'), f = sh.querySelector('form');
      var modes = document.querySelectorAll('.il-mode'), mode = 0;
      var ex = f.querySelector('[data-extras]'), cat = f.querySelector('[data-sh-cat]'), chs = f.querySelectorAll('.il-ch'), oth = f.querySelector('[data-ch-other]');
      function setMode(m) {
        mode = m;
        f.elements.meuble.value = m; f.elements.meuble.disabled = false;
        f.querySelector('[data-sh-sub]').textContent = m ? 'Logements meublés : appartement, villa ou duplex.' : 'Trouvez le logement qui vous convient.';
        f.querySelector('[data-row-dispo]').hidden = !!m; f.elements.dispo.disabled = !!m;
        Array.prototype.forEach.call(f.querySelectorAll('[data-row-stay]'), function (r) { r.hidden = !m; r.querySelector('input').disabled = !m; });
      }
      f.elements.checkin.addEventListener('change', function () {
        var d = f.elements.checkin.value; if (!d) return;
        var n = new Date(d + 'T00:00:00'); n.setDate(n.getDate() + 1);
        var iso = n.getFullYear() + '-' + String(n.getMonth() + 1).padStart(2, '0') + '-' + String(n.getDate()).padStart(2, '0');
        f.elements.checkout.min = iso; if (f.elements.checkout.value && f.elements.checkout.value < iso) f.elements.checkout.value = '';
      });
      function setCat() {
        var maison = cat.value === 'maison';
        ex.hidden = !maison; Array.prototype.forEach.call(ex.querySelectorAll('input'), function (i) { i.disabled = !maison; if (!maison) i.checked = false; });
        f.querySelector('[data-sh-img]').src = maison ? '/assets/img/immo-villa2.jpg' : '/assets/img/immo-card-appart.jpg';
      }
      function setCh(v) {
        Array.prototype.forEach.call(chs, function (b) { b.classList.toggle('on', b.dataset.ch === v); });
        oth.hidden = v !== 'other';
        if (v === 'other') { oth.focus(); f.elements.chambres.value = oth.value || ''; } else f.elements.chambres.value = v || '';
      }
      Array.prototype.forEach.call(chs, function (b) { b.addEventListener('click', function () { setCh(b.classList.contains('on') ? '' : b.dataset.ch); }); });
      oth.addEventListener('input', function () { var n = Math.max(0, Math.min(30, parseInt(oth.value, 10) || 0)); f.elements.chambres.value = n || ''; });
      cat.addEventListener('change', setCat);
      Array.prototype.forEach.call(modes, function (c) {
        c.addEventListener('click', function () {
          setMode(+c.dataset.mode); f.elements.commune.value = main.elements.commune.value; if (!+c.dataset.mode) f.elements.dispo.value = main.elements.dispo.value; sh.hidden = false;
        });
      });
      sh.addEventListener('click', function (e) { if (e.target.closest('[data-close-sheet]')) sh.hidden = true; });
      f.addEventListener('submit', function (e) {
        if (mode && f.elements.checkin.value && !f.elements.checkout.value) { e.preventDefault(); f.elements.checkout.focus(); if (f.elements.checkout.showPicker) try { f.elements.checkout.showPicker(); } catch (x) {} }
      });
      document.addEventListener('keydown', function (e) { if (e.key === 'Escape') sh.hidden = true; });
      var md = main.elements.dispo; md.addEventListener('input', function () { md.classList.toggle('has', !!md.value); }); md.addEventListener('change', function () { md.classList.toggle('has', !!md.value); });
      f.addEventListener('submit', function () { md.classList.toggle('has', !!md.value); });
      setCat();
    })();
    </script>
  </div>
</section>
<?php endif; ?>

<?php view('layout/footer', compact('active'));
