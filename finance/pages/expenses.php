<?php
$subtitle = 'Dépenses de l’entreprise (double validation au-dessus du seuil)'; $period_picker = true; $per = period();
$thr = (int) env('FIN_APPROVAL_THRESHOLD', '100000'); $me = $_SESSION['u'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = $_POST['a'] ?? '';
    if ($a === 'add' && can('expenses_write')) {
        $amt = (int) preg_replace('/\D/', '', (string) ($_POST['amount'] ?? '')); $lab = trim((string) ($_POST['label'] ?? ''));
        $d = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['date'] ?? '') ? $_POST['date'] : date('Y-m-d');
        if ($amt > 0 && $lab !== '') {
            $status = $amt > $thr ? 'EN_ATTENTE' : 'VALIDEE';
            fq('INSERT INTO fin_expenses (spent_on, label, category, amount, status, created_by, approved_by, created_at, decided_at) VALUES (?,?,?,?,?,?,?,?,?)',
                [$d, $lab, trim((string) ($_POST['category'] ?? '')), $amt, $status, $me['id'], null, now(), $status === 'VALIDEE' ? now() : null]);
            audit('depense.creee', "$lab · $amt FCFA · $status");
            if ($status === 'EN_ATTENTE') notify_admins('Dépense à valider', "$lab — " . money($amt));
            $_SESSION['msg'] = $status === 'EN_ATTENTE' ? 'Dépense enregistrée : elle doit être validée par une deuxième personne.' : 'Dépense enregistrée.';
        }
    } elseif (in_array($a, ['ok', 'no'], true) && can('expenses_approve')) {
        $ex = fone('SELECT * FROM fin_expenses WHERE id = ? AND status = ?', [(int) $_POST['id'], 'EN_ATTENTE']);
        if ($ex && (int) $ex['created_by'] === (int) $me['id']) $_SESSION['msg'] = 'Vous ne pouvez pas valider votre propre dépense : une autre personne doit le faire.';
        elseif ($ex) {
            email_confirm(($a === 'ok' ? 'Validation' : 'Refus') . ' de la dépense « ' . $ex['label'] . ' » (' . money($ex['amount']) . ')');
            fq('UPDATE fin_expenses SET status = ?, approved_by = ?, decided_at = ? WHERE id = ?', [$a === 'ok' ? 'VALIDEE' : 'REFUSEE', $me['id'], now(), $ex['id']]);
            audit($a === 'ok' ? 'depense.validee' : 'depense.refusee', $ex['label'] . ' · ' . $ex['amount'] . ' FCFA');
            notify_admins('Dépense ' . ($a === 'ok' ? 'validée' : 'refusée'), $ex['label'] . ' — ' . money($ex['amount']));
        }
    }
    redirect('/depenses?m=' . $per['m']);
}
$msg = $_SESSION['msg'] ?? ''; unset($_SESSION['msg']);
$rows = fall("SELECT x.*, u.name AS cname FROM fin_expenses x LEFT JOIN fin_users u ON u.id = x.created_by WHERE x.spent_on BETWEEN ? AND ? ORDER BY x.id DESC", [substr($per['from'], 0, 10), substr($per['to'], 0, 10)]);
$tot = 0; foreach ($rows as $x) if ($x['status'] === 'VALIDEE') $tot += (int) $x['amount'];
ob_start(); ?>
<?php if ($msg): ?><p class="ok"><?= e($msg) ?></p><?php endif ?>
<div class="kpis"><div class="kpi k4"><div><strong>Dépenses validées</strong><small><?= e($per['label']) ?></small><b><?= money($tot) ?></b></div></div>
<div class="kpi k3"><div><strong>À valider</strong><small>Seuil : <?= money($thr) ?></small><b><?= count(array_filter($rows, fn($x) => $x['status'] === 'EN_ATTENTE')) ?></b></div></div></div>
<?php if (can('expenses_write')): ?><section class="card"><h2>Nouvelle dépense</h2><form method="post" class="fm"><?= csrf_field() ?><input type="hidden" name="a" value="add">
<div class="grid2"><label>Libellé<input name="label" required maxlength="120"></label><label>Catégorie<input name="category" maxlength="60" placeholder="Salaires, marketing, hébergement…"></label>
<label>Montant (FCFA)<input name="amount" inputmode="numeric" required></label><label>Date<input type="date" name="date" value="<?= date('Y-m-d') ?>"></label></div><div><button class="btn">Enregistrer</button></div></form></section><?php endif ?>
<section class="card sc"><table class="tbl"><thead><tr><th>Date</th><th>Libellé</th><th>Catégorie</th><th>Saisi par</th><th>Statut</th><th class="n">Montant</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $x): ?><tr><td><?= e($x['spent_on']) ?></td><td><?= e($x['label']) ?></td><td><?= e($x['category']) ?></td><td><?= e($x['cname']) ?></td><td><span class="tag t-<?= e($x['status']) ?>"><?= $x['status'] === 'EN_ATTENTE' ? 'À valider' : ($x['status'] === 'VALIDEE' ? 'Validée' : 'Refusée') ?></span></td><td class="n"><?= money($x['amount']) ?></td>
<td class="n"><?php if ($x['status'] === 'EN_ATTENTE' && can('expenses_approve') && (int) $x['created_by'] !== (int) $me['id']): ?><form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $x['id'] ?>"><button class="btn s" name="a" value="ok">Valider</button> <button class="btn s r" name="a" value="no">Refuser</button></form><?php endif ?></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="7" class="muted">Aucune dépense sur cette période.</td></tr><?php endif ?></tbody></table></section>
<?php finish('Dépenses');
