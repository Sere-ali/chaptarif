<?php
/**
 * Avis après prestation, dans les deux sens :
 *  - direction « client »    : le client note le prestataire (visible sur le profil du prestataire après validation par ChapTarif) ;
 *  - direction « prestataire » : le prestataire note le client (consultable par ChapTarif et par les prestataires, après validation).
 * Un seul avis par réservation et par sens. Les avis passent d'abord « en attente » et sont validés par l'équipe.
 */

/** Critères proposés (cases à cocher) selon le sens de l'avis. */
function review_tags(string $dir): array
{
    return $dir === 'prestataire' ? ['Ponctualité', 'Respect', 'Communication', 'Paiement sans souci'] : ['Ponctualité', 'Qualité du service', 'Communication', 'Rapport qualité/prix'];
}

function review_label(int $r): string
{
    return [1 => 'Très insatisfait', 2 => 'Insatisfait', 3 => 'Correct', 4 => 'Satisfait', 5 => 'Très satisfait'][max(1, min(5, $r))];
}

/** L'avis déjà déposé pour cette réservation et ce sens, ou null. */
function review_get(int $bookingId, string $dir): ?array
{
    return one('SELECT * FROM reviews WHERE booking_id = ? AND direction = ?', [$bookingId, $dir]);
}

/** Peut-on donner un avis ? Seulement quand la prestation est terminée (validée) et qu'aucun avis n'existe encore. */
function review_can(array $b, string $dir): bool
{
    return ($b['status'] ?? '') === 'VALIDE' && !empty($b['provider_id']) && !empty($b['user_id']) && !review_get((int) $b['id'], $dir);
}

/** Enregistre un avis (en attente de validation). Renvoie null si OK, sinon le message d'erreur. */
function review_submit(array $b, string $dir, int $authorId, int $rating, string $comment, array $tags): ?string
{
    if (!in_array($dir, ['client', 'prestataire'], true)) return 'Avis invalide.';
    if (!review_can($b, $dir)) return 'Cet avis a déjà été donné, ou la prestation n\'est pas terminée.';
    if ($rating < 1 || $rating > 5) return 'Choisissez une note de 1 à 5 étoiles.';
    $comment = trim(preg_replace('/\s+/u', ' ', $comment));
    if (mb_strlen($comment) > 200) $comment = mb_substr($comment, 0, 200);
    $tags = array_values(array_intersect(review_tags($dir), $tags));
    try {
        insert('reviews', ['booking_id' => (int) $b['id'], 'direction' => $dir, 'author_id' => $authorId, 'provider_id' => (int) $b['provider_id'], 'client_id' => (int) $b['user_id'],
            'rating' => $rating, 'comment' => $comment, 'tags' => implode('|', $tags), 'status' => 'pending', 'created_at' => now()]);
    } catch (Throwable $e) {
        return 'Cet avis a déjà été donné.';
    }
    return null;
}

/** Recalcule la note moyenne d'un prestataire à partir des avis clients validés. */
function review_refresh_provider(int $providerId): void
{
    $avg = val("SELECT AVG(rating) FROM reviews WHERE provider_id = ? AND direction = 'client' AND status = 'published'", [$providerId]);
    if ($avg !== null && $avg !== false) q('UPDATE providers SET rating = ? WHERE id = ?', [round((float) $avg, 1), $providerId]);
}

/** Valide (publie) ou refuse un avis. */
function review_moderate(int $id, bool $publish): bool
{
    $r = one('SELECT * FROM reviews WHERE id = ?', [$id]);
    if (!$r || $r['status'] !== 'pending') return false;
    q('UPDATE reviews SET status = ?, moderated_at = ? WHERE id = ?', [$publish ? 'published' : 'rejected', now(), $id]);
    if ($publish && $r['direction'] === 'client') review_refresh_provider((int) $r['provider_id']);
    if ($publish && $r['direction'] === 'client') {
        $pu = provider_user_id((int) $r['provider_id']);
        if ($pu) notify_user($pu, 'avis', 'Nouvel avis client ⭐', 'Un client vous a laissé ' . (int) $r['rating'] . '/5. Il est visible sur votre profil.', '/espace-prestataire?vue=avis', (int) $r['booking_id']);
    }
    return true;
}

/** Statistiques d'un prestataire : note moyenne, nombre d'avis publiés et moyenne par critère. */
function review_provider_stats(int $providerId): array
{
    $rows = all("SELECT rating, tags FROM reviews WHERE provider_id = ? AND direction = 'client' AND status = 'published'", [$providerId]);
    $n = count($rows); $sum = 0; $crit = [];
    foreach ($rows as $r) {
        $sum += (int) $r['rating'];
        foreach (array_filter(explode('|', (string) $r['tags'])) as $t) { $crit[$t] = ($crit[$t] ?? 0) + 1; }
    }
    return ['count' => $n, 'avg' => $n ? round($sum / $n, 1) : 0.0, 'tags' => $crit];
}

/** Derniers avis publiés sur un prestataire (nom du client abrégé : « Prénom N. »). */
function review_provider_list(int $providerId, int $limit = 20): array
{
    return all("SELECT r.*, u.name AS cname FROM reviews r LEFT JOIN users u ON u.id = r.client_id WHERE r.provider_id = ? AND r.direction = 'client' AND r.status = 'published' ORDER BY r.id DESC LIMIT " . (int) $limit, [$providerId]);
}

/** Note moyenne d'un client, donnée par les prestataires (avis validés). */
function review_client_stats(int $clientId): array
{
    $row = one("SELECT COUNT(*) AS n, AVG(rating) AS a FROM reviews WHERE client_id = ? AND direction = 'prestataire' AND status = 'published'", [$clientId]);
    $n = (int) ($row['n'] ?? 0);
    return ['count' => $n, 'avg' => $n ? round((float) $row['a'], 1) : 0.0];
}

function review_short_name(?string $n): string
{
    $w = preg_split('/\s+/', trim((string) $n), -1, PREG_SPLIT_NO_EMPTY);
    if (!$w) return 'Client';
    return count($w) > 1 ? $w[0] . ' ' . mb_strtoupper(mb_substr($w[count($w) - 1], 0, 1)) . '.' : $w[0];
}

function review_stars_html(int $r): string
{
    return '<span class="rv-stars" aria-label="' . $r . ' sur 5">' . str_repeat('★', $r) . '<i>' . str_repeat('★', 5 - $r) . '</i></span>';
}

/** Formulaire d'avis (étoiles, commentaire, critères). $action = URL de réception, $extra = champs cachés. */
function review_form(string $dir, string $action, array $hidden): string
{
    $id = 'rv' . substr(md5($action . json_encode($hidden)), 0, 8);
    ob_start(); ?>
    <form method="post" action="<?= e($action) ?>" class="rv-form" id="<?= $id ?>"><?= csrf_field() ?>
      <?php foreach ($hidden as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e((string) $v) ?>"><?php endforeach; ?>
      <input type="hidden" name="rating" value="0">
      <p class="rv-q"><?= $dir === 'prestataire' ? 'Comment s\'est passée la prestation avec ce client ?' : 'Êtes-vous satisfait de la prestation ?' ?></p>
      <p class="rv-sub"><?= $dir === 'prestataire' ? 'Votre avis aide ChapTarif à garder une communauté de confiance.' : 'Donnez votre avis pour aider les autres clients.' ?></p>
      <div class="rv-pick" role="radiogroup" aria-label="Note"><?php for ($i = 1; $i <= 5; $i++): ?><button type="button" class="rv-s" data-v="<?= $i ?>" aria-label="<?= $i ?> étoile<?= $i > 1 ? 's' : '' ?>">★</button><?php endfor; ?></div>
      <p class="rv-lab" aria-live="polite">Touchez une étoile</p>
      <label class="rv-c"><span>Votre commentaire <small>(facultatif)</small></span><textarea name="comment" rows="3" maxlength="200" placeholder="<?= $dir === 'prestataire' ? 'Ex. client aimable et ponctuel.' : 'Ex. ponctuel, courtois et service de qualité. Je recommande !' ?>"></textarea><em class="rv-n">0 / 200</em></label>
      <div class="rv-tags"><?php foreach (review_tags($dir) as $t): ?><label><input type="checkbox" name="tags[]" value="<?= e($t) ?>"> <?= e($t) ?></label><?php endforeach; ?></div>
      <button class="btn btn-primary rv-go" disabled>Publier mon avis</button>
    </form>
    <script>
    (function(){var f=document.getElementById('<?= $id ?>');if(!f)return;var L={1:'Très insatisfait',2:'Insatisfait',3:'Correct',4:'Satisfait',5:'Très satisfait'};
    var s=f.querySelectorAll('.rv-s'),r=f.querySelector('[name=rating]'),lab=f.querySelector('.rv-lab'),go=f.querySelector('.rv-go'),ta=f.querySelector('textarea'),n=f.querySelector('.rv-n');
    function set(v){r.value=v;s.forEach(function(b){b.classList.toggle('on',+b.dataset.v<=v)});lab.textContent=L[v]||'Touchez une étoile';go.disabled=!v}
    s.forEach(function(b){b.addEventListener('click',function(){set(+b.dataset.v)})});
    ta.addEventListener('input',function(){n.textContent=ta.value.length+' / 200'});})();
    </script>
    <?php return (string) ob_get_clean();
}
