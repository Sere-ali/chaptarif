<?php
$subtitle = can('money') ? 'Toutes les réservations du site' : 'Suivi des réservations et statuts';
$money = can('money'); $per = period(); $period_picker = true;
$st = (string) ($_GET['s'] ?? ''); $uv = (string) ($_GET['u'] ?? ''); $qq = trim((string) ($_GET['q'] ?? ''));
$w = 'b.created_at BETWEEN ? AND ?'; $p = [$per['from'], $per['to']];
if (isset(STATUTS[$st])) { $w .= ' AND b.status = ?'; $p[] = $st; }
if ($uv !== '') { $w .= ' AND b.universe = ?'; $p[] = $uv; }
if ($qq !== '') { $w .= ' AND (b.ref LIKE ? OR b.title LIKE ?)'; $p[] = "%$qq%"; $p[] = "%$qq%"; }
$total = (int) sval("SELECT COUNT(*) FROM bookings b WHERE $w", $p);
[$pg, $pages, $o, $n] = pager($total);
$rows = sall("SELECT b.ref, b.universe, b.title, b.details, b.status, b.created_at, b.service_date, b.amount, b.service_fee, b.total, b.commission, b.provider_amount, b.payment_method, pr.name AS pname FROM bookings b LEFT JOIN providers pr ON pr.id = b.provider_id WHERE $w ORDER BY b.id DESC LIMIT $n OFFSET $o", $p);
$unis = array_column(sall('SELECT DISTINCT universe FROM bookings ORDER BY universe'), 'universe');
ob_start(); ?>
<form class="filters" method="get"><input type="hidden" name="m" value="<?= e($per['m']) ?>">
  <label>Statut<select name="s"><option value="">Tous</option><?php foreach (STATUTS as $k => $v): ?><option value="<?= $k ?>" <?= $k === $st ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach ?></select></label>
  <label>Service<select name="u"><option value="">Tous</option><?php foreach ($unis as $x): ?><option <?= $x === $uv ? 'selected' : '' ?>><?= e($x) ?></option><?php endforeach ?></select></label>
  <label>Recherche<input name="q" value="<?= e($qq) ?>" placeholder="Référence, titre"></label><button class="btn s">Filtrer</button></form>
<section class="card sc"><table class="tbl"><thead><tr><th>Réf.</th><th>Date</th><th>Service</th><th>Prestataire</th><th>Statut</th><?php if ($money): ?><th class="n">Prestation</th><th class="n">Frais de gestion</th><th class="n">Total</th><th class="n">Commission</th><th>Moyen</th><?php endif ?></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><b><?= e($r['ref']) ?></b></td><td><?= e(substr((string) $r['created_at'], 0, 16)) ?></td><td><?= e($r['title'] ?: $r['universe']) ?></td><td><?= e($r['pname']) ?></td>
<td><span class="tag t-<?= e($r['status']) ?>"><?= e(STATUTS[$r['status']] ?? $r['status']) ?></span></td>
<?php if ($money): ?><td class="n"><?= money($r['amount']) ?></td><td class="n"><?= money(frais_of($r)) ?></td><td class="n"><?= money($r['total']) ?></td><td class="n"><?= money($r['commission']) ?></td><td><?= e($r['payment_method']) ?></td><?php endif ?></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="10" class="muted">Aucune réservation sur cette période.</td></tr><?php endif ?></tbody></table>
<div class="pg"><?= $total ?> résultat(s) · page <?= $pg ?>/<?= $pages ?> <?php if ($pg > 1): ?><a class="btn s o" href="<?= e(qs(['p' => $pg - 1])) ?>">←</a><?php endif; if ($pg < $pages): ?><a class="btn s o" href="<?= e(qs(['p' => $pg + 1])) ?>">→</a><?php endif ?></div></section>
<?php finish('Réservations & transactions');
