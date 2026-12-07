<?php
$full = can('refunds'); $subtitle = $full ? 'Annulations, litiges et remboursements' : 'Dossiers en litige et annulations'; $period_picker = true; $per = period();
$rows = sall("SELECT b.ref, b.title, b.status, b.updated_at, b.total, b.dispute_reason, b.admin_note FROM bookings b WHERE b.status IN ('ANNULE','REMBOURSE','EN_LITIGE') AND COALESCE(b.updated_at, b.created_at) BETWEEN ? AND ? ORDER BY COALESCE(b.updated_at, b.created_at) DESC LIMIT 200", [$per['from'], $per['to']]);
$tot = $full ? (int) sval("SELECT COALESCE(SUM(amount),0) FROM transactions WHERE type = 'REMBOURSEMENT' AND created_at BETWEEN ? AND ?", [$per['from'], $per['to']]) : 0;
ob_start(); ?>
<?php if ($full): ?><div class="kpis"><div class="kpi k4"><div><strong>Remboursé sur la période</strong><b><?= money($tot) ?></b></div></div></div><?php endif ?>
<section class="card sc"><table class="tbl"><thead><tr><th>Réf.</th><th>Date</th><th>Dossier</th><th>Statut</th><th>Motif</th><?php if ($full): ?><th class="n">Montant</th><?php endif ?></tr></thead><tbody>
<?php foreach ($rows as $x): ?><tr><td><b><?= e($x['ref']) ?></b></td><td><?= e(substr((string) $x['updated_at'], 0, 16)) ?></td><td><?= e($x['title']) ?></td><td><span class="tag t-<?= e($x['status']) ?>"><?= e(STATUTS[$x['status']] ?? $x['status']) ?></span></td><td><?= e($x['dispute_reason']) ?></td><?php if ($full): ?><td class="n"><?= money($x['total']) ?></td><?php endif ?></tr><?php endforeach; if (!$rows): ?><tr><td colspan="6" class="muted">Aucun dossier sur cette période.</td></tr><?php endif ?></tbody></table></section>
<?php finish('Annulations & remboursements');
