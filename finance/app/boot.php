<?php
/**
 * ChapTarif Finance — noyau : configuration, bases de données, sécurité, journal d'audit.
 * Logiciel indépendant du site : aucune page du site n'y renvoie.
 */
declare(strict_types=1);

define('ROOT', dirname(__DIR__));

// Toute erreur inattendue (ex. paramètre piégé) : page neutre, rien n'est affiché, détail dans le journal du serveur.
set_exception_handler(function (Throwable $e) { error_log('finance: ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine()); if (!headers_sent()) http_response_code(400); echo 'Requête invalide.'; exit; });

function env(string $k, ?string $d = null): ?string
{
    $v = getenv($k);
    return ($v === false || $v === '') ? $d : $v;
}

function e($s): string { return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function now(): string { return date('Y-m-d H:i:s'); }
function money($n): string { return number_format((float) $n, 0, ',', "\u{202F}") . ' FCFA'; }
function ip(): string { $x = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''; return $x !== '' ? trim(explode(',', $x)[0]) : ($_SERVER['REMOTE_ADDR'] ?? ''); }
/** Adresse vue par le dernier relais (non falsifiable par le visiteur, contrairement au début de X-Forwarded-For). Sert à la liste blanche d'adresses. */
function ip_trusted(): string { $x = (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''); if ($x === '') return (string) ($_SERVER['REMOTE_ADDR'] ?? ''); $l = array_map('trim', explode(',', $x)); return (string) end($l); }
/** Valeur de tableau « piégée » (a[]=1) : on la ramène à du texte pour ne jamais provoquer d'erreur. */
function csv_cell($v): string { $v = (string) ($v ?? ''); return ($v !== '' && strpbrk($v[0], "=+-@\t\r") !== false && !is_numeric($v)) ? "'" . $v : $v; }
function login_path(): string { return '/' . trim(env('FIN_LOGIN_PATH', 'acces'), '/'); }

// ---------------------------------------------------------------- bases de données
function pg_pdo(string $url, bool $readonly): PDO
{
    $p = parse_url($url);
    if (empty($p['host']) || empty($p['path'])) { error_log('DATABASE_URL invalide'); http_response_code(503); exit('Service indisponible'); }
    $dsn = sprintf('pgsql:host=%s;port=%d;dbname=%s;sslmode=%s', $p['host'], $p['port'] ?? 5432, ltrim($p['path'], '/'), env('DB_SSLMODE', 'prefer'));
    if ($readonly) $dsn .= ";options='-c default_transaction_read_only=on'";
    try {
        return new PDO($dsn, urldecode($p['user'] ?? ''), urldecode($p['pass'] ?? ''));
    } catch (Throwable $e) { error_log('connexion base : ' . $e->getMessage()); http_response_code(503); exit('Service indisponible'); }
}

function opts(PDO $pdo): PDO
{
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    return $pdo;
}

/** Données du site : connexion en LECTURE SEULE (imposée par la base elle-même). */
function site(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;
    $url = env('SITE_DATABASE_URL', env('DATABASE_URL'));
    if ($url) return $pdo = opts(pg_pdo($url, true));
    $pdo = opts(new PDO('sqlite:' . env('SITE_SQLITE', ROOT . '/storage/site.sqlite')));
    $pdo->exec('PRAGMA query_only = 1');
    return $pdo;
}

/** Connexion en écriture, réservée à la validation des versements (voir pages/queue.php) : une seule requête, champs et statuts fixés. */
function site_rw(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;
    $url = env('SITE_DATABASE_URL', env('DATABASE_URL'));
    if ($url) return $pdo = opts(pg_pdo($url, false));
    return $pdo = opts(new PDO('sqlite:' . env('SITE_SQLITE', ROOT . '/storage/site.sqlite')));
}

/** Données propres à Finance (comptes, journal, dépenses). */
function fin(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;
    if (env('APP_ENV') === 'production' && !env('FIN_DATABASE_URL', env('DATABASE_URL'))) { http_response_code(503); exit('Service indisponible'); }
    $url = env('FIN_DATABASE_URL', env('DATABASE_URL'));
    $pdo = $url ? opts(pg_pdo($url, false)) : opts(new PDO('sqlite:' . env('FIN_SQLITE', ROOT . '/storage/finance.sqlite')));
    migrate($pdo);
    return $pdo;
}

function migrate(PDO $db): void
{
    $pg = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql';
    $PK = $pg ? 'SERIAL PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    foreach ([
        "CREATE TABLE IF NOT EXISTS fin_users (id $PK, email TEXT UNIQUE NOT NULL, name TEXT NOT NULL, role TEXT NOT NULL,
            pass_hash TEXT NOT NULL, must_change INTEGER NOT NULL DEFAULT 1, pass_changed TEXT, totp_secret TEXT, totp_enabled INTEGER NOT NULL DEFAULT 0,
            totp_last INTEGER NOT NULL DEFAULT 0, failed INTEGER NOT NULL DEFAULT 0, locked_until TEXT, active INTEGER NOT NULL DEFAULT 1,
            created_at TEXT, last_login TEXT)",
        "CREATE TABLE IF NOT EXISTS fin_audit (id $PK, ts TEXT NOT NULL, user_id INTEGER, user_name TEXT, action TEXT NOT NULL, detail TEXT, ip TEXT, ua TEXT, prev TEXT, hash TEXT)",
        "CREATE TABLE IF NOT EXISTS fin_expenses (id $PK, spent_on TEXT NOT NULL, label TEXT NOT NULL, category TEXT, amount INTEGER NOT NULL,
            status TEXT NOT NULL, created_by INTEGER, approved_by INTEGER, note TEXT, created_at TEXT, decided_at TEXT)",
        "CREATE TABLE IF NOT EXISTS fin_settings (k TEXT PRIMARY KEY, v TEXT)",
    ] as $sql) $db->exec($sql);

    // Premier compte Super Admin, créé une seule fois depuis les variables d'environnement.
    if ((int) $db->query('SELECT COUNT(*) FROM fin_users')->fetchColumn() === 0 && env('FIN_ADMIN_EMAIL') && env('FIN_ADMIN_PASSWORD')) {
        $st = $db->prepare('INSERT INTO fin_users (email, name, role, pass_hash, must_change, created_at) VALUES (?,?,?,?,1,?)');
        $st->execute([strtolower(env('FIN_ADMIN_EMAIL')), 'Super Admin', 'superadmin', password_hash(env('FIN_ADMIN_PASSWORD'), PASSWORD_ARGON2ID), now()]);
    }

    // Secours « mot de passe oublié » : une seule fois par valeur de FIN_RESET_ADMIN (variable Render, à retirer ensuite).
    // Remet le mot de passe du Super Admin à FIN_ADMIN_PASSWORD, débloque le compte et force le choix d'un nouveau mot de passe.
    $tok = trim((string) env('FIN_RESET_ADMIN', ''));
    $em = strtolower(trim((string) env('FIN_ADMIN_EMAIL', '')));
    $pw = trim((string) env('FIN_ADMIN_PASSWORD', ''));
    if ($tok !== '' && $em !== '' && $pw !== '') {
        $done = $db->prepare('SELECT v FROM fin_settings WHERE k = ?'); $done->execute(['reset_admin_done']);
        if ($done->fetchColumn() !== $tok) {
            $hash = password_hash($pw, PASSWORD_ARGON2ID);
            $up = $db->prepare("UPDATE fin_users SET pass_hash = ?, must_change = 1, failed = 0, locked_until = NULL, active = 1 WHERE email = ? AND role = 'superadmin'");
            $up->execute([$hash, $em]);
            if ($up->rowCount() === 0 && !(int) $db->query("SELECT COUNT(*) FROM fin_users WHERE email = " . $db->quote($em))->fetchColumn()) {
                $db->prepare('INSERT INTO fin_users (email, name, role, pass_hash, must_change, created_at) VALUES (?,?,?,?,1,?)')
                   ->execute([$em, 'Super Admin', 'superadmin', $hash, now()]);
            }
            $db->prepare('DELETE FROM fin_settings WHERE k = ?')->execute(['reset_admin_done']);
            $db->prepare('INSERT INTO fin_settings (k, v) VALUES (?, ?)')->execute(['reset_admin_done', $tok]);
            error_log('finance: mot de passe Super Admin réinitialisé (secours)');
        }
    }
}

function fq(string $sql, array $p = []): PDOStatement { $st = fin()->prepare($sql); $st->execute($p); return $st; }
function fall(string $sql, array $p = []): array { return fq($sql, $p)->fetchAll(); }
function fone(string $sql, array $p = []): ?array { $r = fq($sql, $p)->fetch(); return $r ?: null; }
function fval(string $sql, array $p = []) { $r = fq($sql, $p)->fetchColumn(); return $r === false ? null : $r; }
function sall(string $sql, array $p = []): array { $st = site()->prepare($sql); $st->execute($p); return $st->fetchAll(); }
function sval(string $sql, array $p = []) { $st = site()->prepare($sql); $st->execute($p); $r = $st->fetchColumn(); return $r === false ? null : $r; }

// ---------------------------------------------------------------- rôles et droits (RBAC)
const ROLES = [
    'superadmin' => ['Super Admin', 'Accès complet, gestion des rôles, paramètres et audit'],
    'finance'    => ['Finance', 'Paiements, commissions, remboursements, reversements'],
    'operation'  => ['Opération', 'Suivi des réservations et statuts (sans données financières)'],
    'support'    => ['Support', 'Litiges et dossiers (sans accès aux paiements)'],
    'audit'      => ['Lecture (Audit)', 'Consultation des rapports uniquement (aucune modification)'],
];
const PERMS = [
    'superadmin' => ['*'],
    'finance'    => ['dash', 'bookings', 'money', 'payments', 'commissions', 'garantie', 'refunds', 'payouts', 'payouts_validate', 'ledger', 'expenses', 'expenses_write', 'expenses_approve', 'invoices', 'reports'],
    'operation'  => ['bookings'],
    'support'    => ['bookings', 'refunds_lite'],
    'audit'      => ['dash', 'bookings', 'money', 'payments', 'commissions', 'garantie', 'refunds', 'payouts', 'ledger', 'expenses', 'invoices', 'reports'],
];
function can(string $perm): bool
{
    $u = $_SESSION['u'] ?? null;
    if (!$u) return false;
    $p = PERMS[$u['role']] ?? [];
    return in_array('*', $p, true) || in_array($perm, $p, true);
}
function require_perm(string $perm): void { if (!can($perm)) not_found(); }

// ---------------------------------------------------------------- sécurité
function not_found(): never
{
    http_response_code(404);
    header('Content-Type: text/html; charset=iso-8859-1');
    echo "<!DOCTYPE HTML PUBLIC \"-//IETF//DTD HTML 2.0//EN\">\n<html><head><title>404 Not Found</title></head><body><h1>Not Found</h1><p>The requested URL was not found on this server.</p></body></html>";
    exit;
}

function security_headers(): void
{
    header('X-Robots-Tag: noindex, nofollow, noarchive, nosnippet, noimageindex');
    header('Cache-Control: no-store, no-cache, must-revalidate, private');
    header('Pragma: no-cache');
    header('Referrer-Policy: no-referrer');
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Strict-Transport-Security: max-age=63072000; includeSubDomains');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");
    header('Permissions-Policy: geolocation=(), camera=(), microphone=()');
}

function start_session(): void
{
    $https = (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') || !empty($_SERVER['HTTPS']);
    session_name('ft_s');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']);
    session_start();
    $idle = max(1, (int) env('FIN_IDLE_MIN', '15')) * 60;
    if (isset($_SESSION['last']) && time() - $_SESSION['last'] > $idle) { audit('session.expiree', 'inactivité', $_SESSION['u'] ?? null); $_SESSION = []; session_regenerate_id(true); $_SESSION['msg'] = 'Session expirée après une période d’inactivité.'; }
    $_SESSION['last'] = time();
}

function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(24)); }
function csrf_field(): string { return '<input type="hidden" name="_t" value="' . e(csrf()) . '">'; }
function csrf_check(): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && (empty($_SESSION['csrf']) || !hash_equals((string) $_SESSION['csrf'], (string) ($_POST['_t'] ?? '')))) { http_response_code(400); exit('Requête invalide. Rechargez la page.'); }
}

function password_problems(string $p): array
{
    $m = [];
    if (strlen($p) < 12) $m[] = '12 caractères minimum';
    if (!preg_match('/[a-z]/', $p)) $m[] = 'une minuscule';
    if (!preg_match('/[A-Z]/', $p)) $m[] = 'une majuscule';
    if (!preg_match('/\d/', $p)) $m[] = 'un chiffre';
    if (!preg_match('/[^a-zA-Z0-9]/', $p)) $m[] = 'un symbole';
    return $m;
}

/** Journal d'audit chaîné : chaque ligne contient l'empreinte de la précédente (toute modification se voit). */
function audit(string $action, string $detail = '', ?array $user = null): void
{
    try {
        $u = $user ?? ($_SESSION['u'] ?? null);
        $db = fin();
        $prev = (string) ($db->query('SELECT hash FROM fin_audit ORDER BY id DESC LIMIT 1')->fetchColumn() ?: '');
        $ts = now();
        $h = hash('sha256', $prev . '|' . $ts . '|' . ($u['id'] ?? '') . '|' . $action . '|' . $detail);
        $st = $db->prepare('INSERT INTO fin_audit (ts, user_id, user_name, action, detail, ip, ua, prev, hash) VALUES (?,?,?,?,?,?,?,?,?)');
        $st->execute([$ts, $u['id'] ?? null, $u['name'] ?? ($u['email'] ?? ''), $action, $detail, ip(), substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 200), $prev, $h]);
    } catch (Throwable $e) { error_log('audit: ' . $e->getMessage()); }
}

// ---------------------------------------------------------------- TOTP (RFC 6238)
function b32_encode(string $bin): string
{
    $al = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $bits = ''; $out = '';
    foreach (str_split($bin) as $c) $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    foreach (str_split($bits, 5) as $ch) $out .= $al[bindec(str_pad($ch, 5, '0'))];
    return $out;
}
function b32_decode(string $s): string
{
    $al = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $bits = ''; $out = '';
    foreach (str_split(strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $s))) as $c) $bits .= str_pad(decbin((int) strpos($al, $c)), 5, '0', STR_PAD_LEFT);
    foreach (str_split($bits, 8) as $byte) if (strlen($byte) === 8) $out .= chr(bindec($byte));
    return $out;
}
function totp_code(string $secret, int $step): string
{
    $h = hash_hmac('sha1', pack('N*', 0, $step), b32_decode($secret), true);
    $o = ord($h[19]) & 0xf;
    $n = ((ord($h[$o]) & 0x7f) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3]);
    return str_pad((string) ($n % 1000000), 6, '0', STR_PAD_LEFT);
}
function totp_check(array $user, string $secret, string $code): bool
{
    $code = preg_replace('/\D/', '', $code);
    if (strlen($code) !== 6 || $secret === '') return false;
    $now = intdiv(time(), 30);
    foreach ([0, -1, 1] as $d) {
        $step = $now + $d;
        if ($step <= (int) ($user['totp_last'] ?? 0)) continue; // un code ne sert qu'une fois
        if (hash_equals(totp_code($secret, $step), $code)) { fq('UPDATE fin_users SET totp_last = ? WHERE id = ?', [$step, $user['id']]); return true; }
    }
    return false;
}

// ---------------------------------------------------------------- gabarit
/** Termine la page : le HTML mis en mémoire tampon est placé dans le gabarit. */
function finish(string $title): never
{
    $content = ob_get_clean();
    $nav = $GLOBALS['nav'] ?? '';
    require ROOT . '/pages/' . (!empty($_SESSION['ok']) ? '_layout' : '_auth') . '.php';
    exit;
}

function redirect(string $to): never { header('Location: ' . $to); exit; }

function icon(string $n): string
{
    $p = [
        'home' => 'M3 11l9-8 9 8M5 10v10h14V10M10 20v-6h4v6', 'cal' => 'M4 6h16v14H4zM4 10h16M8 3v4M16 3v4', 'card' => 'M3 6h18v12H3zM3 10h18M7 15h4',
        'pct' => 'M19 5L5 19M7.5 8a1.5 1.5 0 100-.01M16.5 17a1.5 1.5 0 100-.01', 'shield' => 'M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z',
        'undo' => 'M4 9h11a5 5 0 010 10H8M4 9l4-4M4 9l4 4', 'swap' => 'M4 8h14l-3-3M20 16H6l3 3', 'book' => 'M12 6c-2-2-5-2-8-1v14c3-1 6-1 8 1 2-2 5-2 8-1V5c-3-1-6-1-8 1zM12 6v14',
        'db' => 'M5 6c0-2 14-2 14 0v12c0 2-14 2-14 0zM5 6c0 2 14 2 14 0M5 12c0 2 14 2 14 0', 'doc' => 'M7 3h8l4 4v14H7zM15 3v4h4M10 12h6M10 16h6',
        'chart' => 'M5 20V10M11 20V4M17 20v-7M3 20h18', 'gear' => 'M12 9a3 3 0 100 6 3 3 0 000-6zM4 12h2M18 12h2M12 4v2M12 18v2M6.3 6.3l1.4 1.4M16.3 16.3l1.4 1.4M6.3 17.7l1.4-1.4M16.3 7.7l1.4-1.4',
        'user' => 'M12 12a4 4 0 100-8 4 4 0 000 8zM4 21c0-4 4-6 8-6s8 2 8 6',
    ];
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' . ($p[$n] ?? '') . '"/></svg>';
}


// ---------------------------------------------------------------- validation et alertes par e-mail (pas de SMS)
require_once __DIR__ . '/mail.php';

/** Prévient les Super Admin par e-mail (action sensible). Silencieux si l'e-mail n'est pas configuré. */
function notify_admins(string $subject, string $body): void
{
    if (!mail_configured()) return;
    foreach (fall("SELECT email FROM fin_users WHERE role = 'superadmin' AND active = 1") as $u) send_mail($u['email'], '[ChapTarif Finance] ' . $subject, $body . "\n\nPersonne connectée : " . ($_SESSION['u']['name'] ?? '—') . "\nAdresse IP : " . ip() . "\nDate : " . now());
}

/**
 * Confirmation par code envoyé par e-mail avant une opération sensible.
 * Retourne true quand le code saisi est correct ; sinon affiche la page de saisie du code (et ne revient pas).
 * Si l'e-mail n'est pas encore configuré, l'opération passe (le code TOTP de connexion reste obligatoire).
 */
function email_confirm(string $label): bool
{
    if (!mail_configured()) return true;
    $ec = $_SESSION['ec'] ?? null; $err = '';
    if (isset($_POST['_ec'])) {
        if (!$ec || $ec['exp'] < time() || $ec['tries'] >= 5) { unset($_SESSION['ec']); $err = 'Code expiré. Un nouveau code vous a été envoyé.'; $ec = null; }
        elseif (hash_equals($ec['h'], hash('sha256', preg_replace('/\D/', '', (string) $_POST['_ec']) . session_id()))) { unset($_SESSION['ec']); audit('validation.email_ok', $label); return true; }
        else { $_SESSION['ec']['tries']++; $err = 'Code incorrect.'; audit('validation.email_echec', $label); }
    }
    if (!$ec) {
        $code = (string) random_int(100000, 999999);
        $_SESSION['ec'] = ['h' => hash('sha256', $code . session_id()), 'exp' => time() + 600, 'tries' => 0];
        [$ok] = send_mail($_SESSION['u']['email'], 'Code de validation ChapTarif Finance', "Code de validation : $code\n\nOpération : $label\nValable 10 minutes. Si vous n'êtes pas à l'origine de cette demande, ne communiquez ce code à personne et prévenez l'administrateur.");
        if (!$ok) { $_SESSION['msg'] = 'Impossible d’envoyer le code par e-mail. Opération non effectuée.'; redirect($_SERVER['REQUEST_URI']); }
    }
    $post = $_POST; unset($post['_ec']);
    ob_start(); ?>
<div class="card" style="max-width:460px;margin:30px auto"><h2>Confirmer par e-mail</h2><p class="muted">Opération : <b><?= e($label) ?></b><br>Un code à 6 chiffres vient d’être envoyé à <b><?= e($_SESSION['u']['email']) ?></b>.</p>
<?php if ($err): ?><p class="al"><?= e($err) ?></p><?php endif ?>
<form method="post" class="fm"><?php foreach ($post as $k => $v): if (is_array($v)) continue; ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endforeach ?>
<label>Code reçu par e-mail<input name="_ec" inputmode="numeric" maxlength="7" required autofocus autocomplete="one-time-code"></label><div><button class="btn">Confirmer</button> <a class="btn o" href="<?= e(strtok($_SERVER['REQUEST_URI'], '?')) ?>">Annuler</a></div></form></div>
<?php finish('Confirmation');
}
