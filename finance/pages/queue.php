<?php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_perm('payouts_validate');
    $a = (string) ($_POST['a'] ?? ''); $id = (int) ($_POST['id'] ?? 0);
    $t = sall("SELECT t.id, t.status, t.amount, b.ref FROM transactions t JOIN bookings b ON b.id = t.booking_id WHERE t.id = ? AND t.type = 'REVERSEMENT'", [$id])[0] ?? null;
    $who = ($_SESSION['u']['name'] ?? '') ?: ($_SESSION['u']['email'] ?? '');
    if ($t && $a === 'valider' && $t['status'] === 'A_VALIDER_FINANCE') {
        email_confirm('Validation définitive du versement ' . $t['ref'] . ' (' . money($t['amount']) . ')');
        $n = site_rw()->prepare("UPDATE transactions SET status = 'A_VIRER', note = COALESCE(note,'') || ? WHERE id = ? AND type = 'REVERSEMENT' AND status = 'A_VALIDER_FINANCE'");
        $n->execute([' · validé définitivement par Finance (' . $who . ') le ' . now(), $id]);
        audit('versement.valide', $t['ref'] . ' · ' . $t['amount'] . ' FCFA');
        $_SESSION['msg'] = 'Versement ' . $t['ref'] . ' validé : effectuez maintenant le virement sur SasPay.';
    } elseif ($t && $a === 'verse' && $t['status'] === 'A_VIRER') {
        $ref = mb_substr(trim((string) ($_POST['reference'] ?? '')), 0, 80);
        if ($ref === '') $_SESSION['msg'] = 'Indiquez la référence SasPay du virement.';
        else {
            email_confirm('Virement effectué ' . $t['ref'] . ' (' . money($t['amount']) . ') — réf. ' . $ref);
            $n = site_rw()->prepare("UPDATE transactions SET status = 'EFFECTUE', reference = ?, note = COALESCE(note,'') || ? WHERE id = ? AND type = 'REVERSEMENT' AND status = 'A_VIRER'");
            $n->execute([$ref, ' · virement SasPay effectué, enregistré par Finance (' . $who . ') le ' . now(), $id]);
            // Réveille le site : il prévient aussitôt le prestataire (« Versement effectué »).
            $u = rtrim((string) (env('SITE_PUBLIC_URL') ?: 'https://chaptarif.com'), '/') . '/sante';
            if (function_exists('curl_init') && env('APP_ENV') !== 'local') { $c = curl_init($u); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 4, CURLOPT_NOBODY => true]); @curl_exec($c); curl_close($c); }
            audit('versement.effectue', $t['ref'] . ' · ' . $t['amount'] . ' FCFA · réf. ' . $ref);
            $_SESSION['msg'] = 'Virement ' . $t['ref'] . ' enregistré.';
        }
    }
    redirect('/paiements-a-valider');
}
$subtitle = 'Paiements validés par Gestion, à contrôler puis à reverser (24 h maximum)'; $period_picker = false;
$rows = sall("SELECT t.id, t.status, t.amount, t.created_at, b.id AS bid, b.ref, b.universe, b.total, b.commission, b.validated_at, pr.name AS pname, pr.payout_method, pr.payout_number
   FROM transactions t JOIN bookings b ON b.id = t.booking_id LEFT JOIN providers pr ON pr.id = t.provider_id
   WHERE t.type = 'REVERSEMENT' AND t.status IN ('A_VALIDER_GESTION','A_VALIDER_FINANCE','A_VIRER') ORDER BY t.id");
$fee = (int) (sval("SELECT value FROM settings WHERE key = 'gestion_fee'") ?: 500);
$lbl = ['A_VALIDER_GESTION' => 'En attente de Gestion', 'A_VALIDER_FINANCE' => 'À valider par la Finance', 'A_VIRER' => 'Validé : virement SasPay à faire'];
$nbF = 0; $totF = 0; $nbLate = 0;
foreach ($rows as $r) { if ($r['status'] === 'A_VALIDER_FINANCE') { $nbF++; $totF += (int) $r['amount']; } if (strtotime((string) ($r['validated_at'] ?: $r['created_at'])) < time() - 86400) $nbLate++; }
ob_start(); ?>
<div class="kpis"><div class="kpi k1"><div><strong>Paiements à valider (Finance)</strong><b><?= $nbF ?></b></div></div><div class="kpi k2"><div><strong>Montant net à valider</strong><b><?= money($totF) ?></b></div></div>
<div class="kpi k3"><div><strong>Dossiers dans le circuit</strong><b><?= count($rows) ?></b></div></div><div class="kpi k3"><div><strong>En retard (&gt; 24 h)</strong><b><?= $nbLate ?></b></div></div></div>
<section class="card sc"><table class="tbl"><thead><tr><th>Mission</th><th>Service</th><th>Prestataire</th><th class="n">Montant TTC</th><th class="n">Commission</th><th class="n">Frais de gestion</th><th class="n">Net à verser</th><th>Statut</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): $late = strtotime((string) ($r['validated_at'] ?: $r['created_at'])) < time() - 86400; ?>
<tr<?= $late ? ' style="background:#FFF4F2"' : '' ?>><td><b><?= e($r['ref']) ?></b></td><td><?= e(group_of((string) $r['universe'])) ?></td><td><?= e($r['pname'] ?: '—') ?><br><small><?= e(trim(($r['payout_method'] ?? '') . ' ' . ($r['payout_number'] ?? ''))) ?></small></td>
<td class="n"><?= money($r['total']) ?></td><td class="n"><?= money($r['commission']) ?></td><td class="n"><?= money($fee) ?></td><td class="n"><b><?= money($r['amount']) ?></b></td><td><?= e($lbl[$r['status']] ?? $r['status']) ?><?= $late ? ' · <b style="color:#B42318">en retard</b>' : '' ?></td>
<td><?php if (can('payouts_validate') && $r['status'] === 'A_VALIDER_FINANCE'): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn" name="a" value="valider" onclick="return confirm('Valider définitivement ce versement ?')">Valider</button></form>
<?php elseif (can('payouts_validate') && $r['status'] === 'A_VIRER'): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input name="reference" placeholder="Réf. SasPay" maxlength="80" style="width:110px" required> <button class="btn" name="a" value="verse" onclick="return confirm('Le virement a-t-il bien été fait sur SasPay ?')">Virement effectué</button></form><?php endif; ?></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="9" style="text-align:center;padding:18px;color:#667">Aucun paiement à valider pour le moment.</td></tr><?php endif; ?>
</tbody></table></section>
<p class="muted" style="margin:12px 4px">Étapes : Gestion valide le montant, vous validez ici, puis le virement SasPay est fait et enregistré ici avec sa référence.</p>
<?php finish('Paiements à valider');
