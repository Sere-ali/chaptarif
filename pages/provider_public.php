<?php
// Page publique d'un prestataire : profil + annonces validées.
$id = (int) ($_GET['id'] ?? 0);
$p = $id ? one("SELECT * FROM providers WHERE id = ? AND active = 1 AND kyc_status = 'verified'", [$id]) : null;
if (!$p) not_found();
$x = universe($p['universe']);
$ads = all("SELECT * FROM provider_services WHERE provider_id = ? AND active = 1 AND status = 'approved' ORDER BY sort, id", [$p['id']]);
$title = $p['name'];
$desc = mb_substr((string) $p['bio'], 0, 150) ?: ($x['name'] . ' à ' . $p['commune']);
$active = $p['universe'];
$book = '/' . str_replace('_', '-', $p['universe']) . '?provider=' . (int) $p['id'];
view('layout/header', compact('title', 'desc', 'active'));
?>
<section class="section-tight">
  <div class="container" style="max-width:860px">
    <div class="card ps-head" style="padding:20px">
      <?= avatar($p, 'lg') ?>
      <div style="flex:1"><h1 class="h2" style="margin:0"><?= e($p['name']) ?></h1>
        <small class="muted"> <?= e($p['commune']) ?> · <?= stars((float) $p['rating']) ?> · <?= (int) $p['missions'] ?> missions</small>
        <div style="margin-top:6px"><?= kyc_badge($p['kyc_status'], $p) ?><?php if (is_sponsored($p)): ?> <span class="badge badge-gold">★ Recommandé</span><?php endif; ?></div></div>
      <a class="btn btn-soft" href="/chat?prestataire=<?= (int) $p['id'] ?>">Écrire au prestataire</a>
      <a class="btn btn-primary" href="<?= e($book) ?>"><?= $p['universe'] === 'immobilier' ? 'Demande de visite' : 'Réserver' ?></a>
    </div>
    <?php if ($p['bio']): ?><p class="mt"><?= nl2br(e($p['bio'])) ?></p><?php endif; ?>
    <?php $st = review_provider_stats((int) $p['id']); if ($st['count']): $rl = review_provider_list((int) $p['id'], 10); ?>
      <h2 class="h3 mt">Avis clients (<?= (int) $st['count'] ?>)</h2>
      <div class="rv-sum"><div class="rv-big"><b><?= e(number_format($st['avg'], 1, ',', '')) ?></b><small>/ 5</small></div><div><?= review_stars_html((int) round($st['avg'])) ?><small class="muted" style="display:block"><?= (int) $st['count'] ?> avis vérifié<?= $st['count'] > 1 ? 's' : '' ?> · de clients ayant réellement réservé sur ChapTarif</small></div></div>
      <?php foreach ($rl as $r): ?><div class="rv-item"><span class="rv-av"><?= e(mb_strtoupper(mb_substr((string) ($r['cname'] ?: 'C'), 0, 1))) ?></span><div><b><?= e(review_short_name($r['cname'])) ?></b> <?= review_stars_html((int) $r['rating']) ?><small class="muted" style="display:block"><?= fmt_date($r['created_at']) ?></small><?php if ($r['comment']): ?><p><?= e($r['comment']) ?></p><?php endif; ?></div></div><?php endforeach; ?>
    <?php endif; ?>
    <?php if ($ads): ?><h2 class="h3 mt">Ses annonces</h2><?php endif; ?>
    <div class="ps-grid">
      <?php foreach ($ads as $a): ?>
        <article class="ps-card">
          <?php if ($a['photo_url']): ?><img src="<?= e(cld($a['photo_url'], 'w_600,h_400,c_fill,q_auto,f_auto')) ?>" alt="<?= e($a['title']) ?>" loading="lazy"><?php endif; ?>
          <div class="ps-card-b"><h3 class="h4"><?= e($a['title']) ?></h3>
            <?php $ll = listing_lines($p['universe'], $a['attrs'] ?? null); if ($ll): ?><ul class="ps-attrs"><?php foreach ($ll as [$lk, $lv]): ?><li><b><?= e($lk) ?> :</b> <?= e($lv) ?></li><?php endforeach; ?></ul><?php endif; ?>
            <?php if ($a['price']): ?><div class="ps-price"><?= fcfa($a['price']) ?><?= $a['unit'] ? ' / ' . e($a['unit']) : '' ?></div><?php endif; ?>
            <p><?= nl2br(e((string) $a['description'])) ?></p>
            <?php if ($p['universe'] !== 'covoiturage' && $a['price']): ?><a class="btn btn-primary btn-sm" href="<?= e($p['universe'] === 'immobilier' ? '/immobilier?ad=' . (int) $a['id'] : '/' . str_replace('_', '-', $p['universe']) . '?listing=' . (int) $a['id']) ?>"><?= $p['universe'] === 'immobilier' ? 'Demande de visite' : 'Réserver' ?></a><?php endif; ?></div>
        </article>
      <?php endforeach; ?>
    </div>
    <?php if ($ads): ?><p class="fine">Prix indicatifs : le tarif final est confirmé à la réservation. Paiement sécurisé, bloqué jusqu'à la fin du service.</p><?php endif; ?>
  </div>
</section>
<?php view('layout/footer', compact('active'));
