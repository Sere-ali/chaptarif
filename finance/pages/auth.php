<?php
/** Connexion en 2 étapes : mot de passe, puis code à 6 chiffres (obligatoire). */

function auth_login(): never
{
    $err = $_SESSION['msg'] ?? ''; unset($_SESSION['msg']);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $recent = (int) fval("SELECT COUNT(*) FROM fin_audit WHERE action = 'login.echec' AND ip = ? AND ts > ?", [ip(), date('Y-m-d H:i:s', time() - 900)]);
        $u = fone('SELECT * FROM fin_users WHERE email = ?', [$email]);
        if ($recent >= 15) {
            $err = 'Trop de tentatives. Réessayez dans 15 minutes.';
        } elseif ($u && $u['locked_until'] && $u['locked_until'] > now()) {
            password_verify((string) $_POST['password'], $u['pass_hash']);
            $err = 'Compte bloqué après plusieurs tentatives. Réessayez dans 15 minutes.';
            audit('login.bloque', $email, $u);
        } elseif ($u && $u['active'] && password_verify((string) ($_POST['password'] ?? ''), $u['pass_hash'])) {
            fq('UPDATE fin_users SET failed = 0, locked_until = NULL WHERE id = ?', [$u['id']]);
            session_regenerate_id(true);
            $_SESSION['pre'] = $u['id']; $_SESSION['csrf'] = bin2hex(random_bytes(24));
            audit('login.mot_de_passe_ok', $email, $u);
            $expired = $u['pass_changed'] && strtotime($u['pass_changed']) < time() - 90 * 86400;
            redirect(($u['must_change'] || $expired) ? '/mot-de-passe' : '/verification');
        } else {
            if (!$u) password_verify((string) ($_POST['password'] ?? ''), '$argon2id$v=19$m=65536,t=4,p=1$YWFhYWFhYWFhYWFhYWFhYQ$' . str_repeat('A', 43));
            if ($u) {
                $f = (int) $u['failed'] + 1;
                fq('UPDATE fin_users SET failed = ?, locked_until = ? WHERE id = ?', [$f, $f >= 5 ? date('Y-m-d H:i:s', time() + 900) : null, $u['id']]);
                if ($f >= 5) fq('UPDATE fin_users SET failed = 0 WHERE id = ?', [$u['id']]);
            }
            audit('login.echec', $email, $u);
            $err = 'Identifiants incorrects.';
        }
    }
    ob_start(); ?>
<h1>Connexion</h1>
<?php if ($err): ?><p class="al"><?= e($err) ?></p><?php endif ?>
<form method="post" autocomplete="off"><?= csrf_field() ?>
  <label>Adresse e-mail<input type="email" name="email" required autofocus autocomplete="username"></label>
  <label>Mot de passe<input type="password" name="password" required autocomplete="current-password"></label>
  <button class="btn">Continuer</button>
</form>
<?php finish('Connexion');
}

function pre_user(): array
{
    $u = fone('SELECT * FROM fin_users WHERE id = ? AND active = 1', [(int) ($_SESSION['pre'] ?? 0)]);
    if (!$u) { $_SESSION = []; redirect(login_path()); }
    return $u;
}

function auth_password(): never
{
    $u = pre_user(); $errs = [];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $a = (string) ($_POST['p1'] ?? ''); $b = (string) ($_POST['p2'] ?? '');
        if ($a !== $b) $errs[] = 'Les deux mots de passe ne sont pas identiques.';
        if ($m = password_problems($a)) $errs[] = 'Le mot de passe doit contenir : ' . implode(', ', $m) . '.';
        if (password_verify($a, $u['pass_hash'])) $errs[] = 'Choisissez un mot de passe différent de l’ancien.';
        if (!$errs) {
            fq('UPDATE fin_users SET pass_hash = ?, must_change = 0, pass_changed = ? WHERE id = ?', [password_hash($a, PASSWORD_ARGON2ID), now(), $u['id']]);
            audit('compte.mot_de_passe_change', $u['email'], $u);
            redirect('/verification');
        }
    }
    ob_start(); ?>
<h1>Nouveau mot de passe</h1>
<p class="muted">Pour votre sécurité, choisissez un mot de passe personnel : 12 caractères minimum, avec majuscule, minuscule, chiffre et symbole. Il est à renouveler tous les 90 jours.</p>
<?php foreach ($errs as $x): ?><p class="al"><?= e($x) ?></p><?php endforeach ?>
<form method="post" autocomplete="off"><?= csrf_field() ?>
  <label>Nouveau mot de passe<input type="password" name="p1" required autocomplete="new-password"></label>
  <label>Confirmer<input type="password" name="p2" required autocomplete="new-password"></label>
  <button class="btn">Enregistrer</button>
</form>
<?php finish('Nouveau mot de passe');
}

function auth_step2(): never
{
    $u = pre_user(); $err = '';
    $enroll = !$u['totp_enabled'];
    if ($enroll && empty($_SESSION['new_secret'])) $_SESSION['new_secret'] = b32_encode(random_bytes(20));
    $secret = $enroll ? $_SESSION['new_secret'] : (string) $u['totp_secret'];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (totp_check($u, $secret, (string) ($_POST['code'] ?? ''))) {
            if ($enroll) { fq('UPDATE fin_users SET totp_secret = ?, totp_enabled = 1 WHERE id = ?', [$secret, $u['id']]); unset($_SESSION['new_secret']); audit('compte.2fa_active', $u['email'], $u); }
            session_regenerate_id(true);
            $_SESSION = ['ok' => 1, 'last' => time(), 'csrf' => bin2hex(random_bytes(24)), 'u' => ['id' => (int) $u['id'], 'email' => $u['email'], 'name' => $u['name'], 'role' => $u['role']]];
            fq('UPDATE fin_users SET last_login = ? WHERE id = ?', [now(), $u['id']]);
            $lastIp = fval("SELECT ip FROM fin_audit WHERE action = 'login.ok' AND user_id = ? ORDER BY id DESC LIMIT 1", [$u['id']]);
            audit('login.ok', $u['email'] . ' · ' . ($_SERVER['HTTP_USER_AGENT'] ?? ''));
            if ($lastIp && $lastIp !== ip()) notify_admins('Connexion depuis une nouvelle adresse', 'Compte : ' . $u['email']);
            redirect(can('dash') ? '/' : '/reservations');
        }
        audit('login.code_incorrect', $u['email'], $u);
        $f = (int) $u['failed'] + 1;
        fq('UPDATE fin_users SET failed = ?, locked_until = ? WHERE id = ?', [$f >= 5 ? 0 : $f, $f >= 5 ? date('Y-m-d H:i:s', time() + 900) : null, $u['id']]);
        if ($f >= 5) { $_SESSION = []; redirect(login_path()); }
        $err = 'Code incorrect.';
    }
    $uri = 'otpauth://totp/' . rawurlencode('ChapTarif Finance:' . $u['email']) . '?secret=' . $secret . '&issuer=' . rawurlencode('ChapTarif Finance');
    ob_start(); ?>
<h1><?= $enroll ? 'Activer le code de sécurité' : 'Code de sécurité' ?></h1>
<?php if ($enroll): ?>
  <p class="muted">Dans l’application <b>Google Authenticator</b> ou <b>Microsoft Authenticator</b>, ajoutez un compte et scannez ce QR code.</p>
  <div id="qr" class="qr"></div>
  <p class="muted">Ou saisissez cette clé : <code><?= e(chunk_split($secret, 4, ' ')) ?></code></p>
  <script src="/assets/js/qrcode.min.js"></script>
  <script>try{new QRCode(document.getElementById('qr'),{text:<?= json_encode($uri) ?>,width:180,height:180});}catch(e){}</script>
<?php else: ?>
  <p class="muted">Saisissez le code à 6 chiffres affiché dans votre application d’authentification.</p>
<?php endif ?>
<?php if ($err): ?><p class="al"><?= e($err) ?></p><?php endif ?>
<form method="post" autocomplete="off"><?= csrf_field() ?>
  <label>Code à 6 chiffres<input name="code" inputmode="numeric" pattern="[0-9 ]*" maxlength="7" required autofocus autocomplete="one-time-code"></label>
  <button class="btn">Valider</button>
</form>
<?php finish('Code de sécurité');
}
