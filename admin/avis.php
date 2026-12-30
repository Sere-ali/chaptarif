<?php
/** Avis clients et prestataires : validation par l'équipe avant publication sur le profil. */
$me = require_admin();
scope_page([]);
if (is_post()) {
    $act = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    if (in_array($act, ['publier', 'refuser'], true) && review_moderate($id, $act === 'publier')) {
        audit('avis.' . $act, 'review#' . $id);
        flash('success', $act === 'publier' ? 'Avis publié.' : 'Avis refusé (non publié).');
    }
    redirect('/admin/avis');
}
$f = in_array($_GET['f'] ?? '', ['pending', 'published', 'rejected'], true) ? $_GET['f'] : 'pending';
$rows = all("SELECT r.*, b.ref, b.title, pr.name AS pname, cu.name AS cname FROM reviews r LEFT JOIN bookings b ON b.id = r.booking_id LEFT JOIN providers pr ON pr.id = r.provider_id LEFT JOIN users cu ON cu.id = r.client_id WHERE r.status = ? ORDER BY r.id DESC LIMIT 100", [$f]);
$cnt = fn(string $s) => (int) val('SELECT COUNT(*) FROM reviews WHERE status = ?', [$s]);
$page = 'Avis clients';
$nav = 'reviews';
view('admin/header', compact('page', 'nav'));
?>
<div class="panel">
  <div class="panel-h"><h2>Avis à valider avant publication</h2>
    <span class="muted small"><a href="?f=pending"<?= $f === 'pending' ? ' style="font-weight:800"' : '' ?>>En attente (<?= $cnt('pending') ?>)</a> · <a href="?f=published"<?= $f === 'published' ? ' style="font-weight:800"' : '' ?>>Publiés (<?= $cnt('published') ?>)</a> · <a href="?f=rejected"<?= $f === 'rejected' ? ' style="font-weight:800"' : '' ?>>Refusés (<?= $cnt('rejected') ?>)</a></span></div>
  <p class="muted small">Avis « Client → Prestataire » : publié sur le profil du prestataire et compté dans sa note. Avis « Prestataire → Client » : interne, visible par l'équipe.</p>
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>Date</th><th>Sens</th><th>Réservation</th><th>Prestataire</th><th>Client</th><th>Note</th><th>Commentaire</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><?= fmt_date($r['created_at']) ?></td>
        <td><?= $r['direction'] === 'client' ? 'Client → Prestataire' : 'Prestataire → Client' ?></td>
        <td class="mono"><a href="/admin/reservation?id=<?= (int) $r['booking_id'] ?>"><?= e((string) $r['ref']) ?></a></td>
        <td><?= e((string) $r['pname']) ?></td>
        <td><?= e((string) $r['cname']) ?></td>
        <td><?= review_stars_html((int) $r['rating']) ?></td>
        <td><?= e((string) $r['comment']) ?><?php if ($r['tags']): ?><small class="muted" style="display:block"><?= e(str_replace('|', ' · ', (string) $r['tags'])) ?></small><?php endif; ?></td>
        <td class="acts"><?php if ($r['status'] === 'pending'): ?>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn btn-primary btn-sm" name="action" value="publier">Publier</button> <button class="btn btn-ghost btn-sm" name="action" value="refuser" onclick="return confirm('Refuser cet avis ?')">Refuser</button></form>
        <?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="8" class="muted" style="text-align:center;padding:18px">Aucun avis dans cette catégorie.</td></tr><?php endif; ?>
    </tbody></table></div>
</div>
<?php view('admin/footer');
