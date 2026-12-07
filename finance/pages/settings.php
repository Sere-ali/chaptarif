<?php
$subtitle = 'Comptes, rôles et journal de sécurité'; $me = $_SESSION['u'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = $_POST['a'] ?? '';
    email_confirm('Gestion des comptes (' . ['add' => 'ajout', 'role' => 'changement de rôle', 'toggle' => 'activation/désactivation', 'reset2fa' => 'réinitialisation du code', 'resetpw' => 'réinitialisation du mot de passe'][$a] . ')');
    if ($a === 'add') {
        $em = strtolower(trim((string) ($_POST['email'] ?? ''))); $nm = trim((string) ($_POST['name'] ?? '')); $ro = (string) ($_POST['role'] ?? '');
        if (!filter_var($em, FILTER_VALIDATE_EMAIL) || $nm === '' || !isset(ROLES[$ro])) $_SESSION['msg'] = 'Informations incomplètes.';
        elseif (fone('SELECT 1 FROM fin_users WHERE email = ?', [$em])) $_SESSION['msg'] = 'Cette adresse existe déjà.';
        else {
            $tmp = bin2hex(random_bytes(5)) . 'Aa#' . random_int(10, 99);
            fq('INSERT INTO fin_users (email, name, role, pass_hash, must_change, created_at) VALUES (?,?,?,?,1,?)', [$em, $nm, $ro, password_hash($tmp, PASSWORD_ARGON2ID), now()]);
            audit('compte.cree', "$em · $ro"); $_SESSION['tmp'] = [$em, $tmp];
        }
    } elseif (in_array($a, ['role', 'toggle', 'reset2fa', 'resetpw'], true)) {
        $id = (int) ($_POST['id'] ?? 0); $u = fone('SELECT * FROM fin_users WHERE id = ?', [$id]);
        if ($u && $id !== (int) $me['id']) {
            if ($a === 'role' && isset(ROLES[$_POST['role'] ?? ''])) { fq('UPDATE fin_users SET role = ? WHERE id = ?', [$_POST['role'], $id]); audit('compte.role', $u['email'] . ' → ' . $_POST['role']); }
            if ($a === 'toggle') { fq('UPDATE fin_users SET active = ? WHERE id = ?', [$u['active'] ? 0 : 1, $id]); audit($u['active'] ? 'compte.desactive' : 'compte.reactive', $u['email']); }
            if ($a === 'reset2fa') { fq('UPDATE fin_users SET totp_enabled = 0, totp_secret = NULL, totp_last = 0 WHERE id = ?', [$id]); audit('compte.2fa_reinitialise', $u['email']); }
            if ($a === 'resetpw') { $tmp = bin2hex(random_bytes(5)) . 'Aa#' . random_int(10, 99); fq('UPDATE fin_users SET pass_hash = ?, must_change = 1, failed = 0, locked_until = NULL WHERE id = ?', [password_hash($tmp, PASSWORD_ARGON2ID), $id]); audit('compte.mot_de_passe_reinitialise', $u['email']); $_SESSION['tmp'] = [$u['email'], $tmp]; }
        } elseif ($u) $_SESSION['msg'] = 'Vous ne pouvez pas modifier votre propre compte ici.';
    }
    notify_admins('Modification des comptes', 'Action : ' . $a);
    redirect('/parametres');
}
$msg = $_SESSION['msg'] ?? ''; unset($_SESSION['msg']); $tmp = $_SESSION['tmp'] ?? null; unset($_SESSION['tmp']);
$users = fall('SELECT * FROM fin_users ORDER BY id');
$log = fall('SELECT * FROM fin_audit ORDER BY id DESC LIMIT 60');
// contrôle de la chaîne du journal (60 dernières lignes + précédente)
$chain = true; $prevRow = null;
foreach (array_reverse($log) as $l) { if ($prevRow !== null && $l['prev'] !== $prevRow['hash']) $chain = false; if ($l['hash'] !== hash('sha256', $l['prev'] . '|' . $l['ts'] . '|' . ($l['user_id'] ?? '') . '|' . $l['action'] . '|' . $l['detail'])) $chain = false; $prevRow = $l; }
$bad = (int) fval("SELECT COUNT(*) FROM fin_audit WHERE ts > ? AND action IN ('login.echec','login.bloque','login.code_incorrect')", [date('Y-m-d H:i:s', time() - 86400)]);
ob_start(); ?>
<?php if ($msg): ?><p class="al"><?= e($msg) ?></p><?php endif ?>
<?php if ($tmp): ?><p class="ok">Mot de passe provisoire pour <b><?= e($tmp[0]) ?></b> : <code><?= e($tmp[1]) ?></code><br>Transmettez-le de façon sécurisée. Il sera à changer à la première connexion et ne sera plus affiché.</p><?php endif ?>
<section class="card sc"><h2>Comptes nominatifs</h2><p class="sub">Un compte par personne, aucun compte partagé. Double authentification obligatoire.</p>
<table class="tbl"><thead><tr><th>Nom</th><th>E-mail</th><th>Rôle</th><th>2FA</th><th>Dernière connexion</th><th></th></tr></thead><tbody>
<?php foreach ($users as $u): $self = (int) $u['id'] === (int) $me['id']; ?><tr><td><?= e($u['name']) ?> <?= $u['active'] ? '' : '<span class="tag t-REFUSEE">désactivé</span>' ?></td><td><?= e($u['email']) ?></td>
<td><?php if ($self): echo e(ROLES[$u['role']][0]); else: ?><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $u['id'] ?>"><input type="hidden" name="a" value="role"><select name="role" onchange="this.form.submit()"><?php foreach (ROLES as $k => $r): ?><option value="<?= $k ?>" <?= $k === $u['role'] ? 'selected' : '' ?>><?= e($r[0]) ?></option><?php endforeach ?></select></form><?php endif ?></td>
<td><?= $u['totp_enabled'] ? 'Activée' : 'À activer' ?></td><td><?= e(substr((string) $u['last_login'], 0, 16)) ?: '—' ?></td>
<td class="n"><?php if (!$self): ?><form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $u['id'] ?>"><button class="btn s o" name="a" value="resetpw" onclick="return confirm('Réinitialiser le mot de passe ?')">Mot de passe</button> <button class="btn s o" name="a" value="reset2fa" onclick="return confirm('Réinitialiser le code de sécurité ?')">2FA</button> <button class="btn s <?= $u['active'] ? 'r' : '' ?>" name="a" value="toggle"><?= $u['active'] ? 'Désactiver' : 'Réactiver' ?></button></form><?php endif ?></td></tr><?php endforeach ?></tbody></table></section>
<section class="card"><h2>Ajouter une personne</h2><form method="post" class="fm"><?= csrf_field() ?><input type="hidden" name="a" value="add"><div class="grid2"><label>Nom<input name="name" required></label><label>E-mail<input type="email" name="email" required></label><label>Rôle<select name="role"><?php foreach (ROLES as $k => $r): ?><option value="<?= $k ?>"><?= e($r[0]) ?> — <?= e($r[1]) ?></option><?php endforeach ?></select></label></div><div><button class="btn">Créer le compte</button></div></form></section>
<section class="card sc"><h2>Journal de sécurité</h2><p class="sub">Chaîne d’intégrité : <b><?= $chain ? 'intacte ✔' : 'ALTÉRÉE ✖' ?></b> · <?= $bad ?> échec(s) de connexion sur 24 h · 15 min d’inactivité = déconnexion automatique</p>
<table class="tbl"><thead><tr><th>Date</th><th>Personne</th><th>Action</th><th>Détail</th><th>IP</th></tr></thead><tbody>
<?php foreach ($log as $l): ?><tr><td><?= e($l['ts']) ?></td><td><?= e($l['user_name']) ?></td><td><?= e($l['action']) ?></td><td><?= e(mb_substr((string) $l['detail'], 0, 90)) ?></td><td><?= e($l['ip']) ?></td></tr><?php endforeach ?></tbody></table></section>
<?php finish('Paramètres & sécurité');
