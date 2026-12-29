<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/boot.php';
require dirname(__DIR__) . '/app/data.php';

// Liste blanche d'adresses IP (optionnelle) : toute autre adresse reçoit une page « introuvable ».
$allow = array_filter(array_map('trim', explode(',', (string) env('FIN_ALLOWED_IPS', ''))));
if ($allow && !in_array(ip_trusted(), $allow, true)) not_found();

security_headers();
start_session();

$path = rtrim(strtok($_SERVER['REQUEST_URI'] ?? '/', '?') ?: '/', '/') ?: '/';
$ok = !empty($_SESSION['ok']);
$login = login_path();

// Sans connexion : seules l'adresse secrète et les étapes de connexion existent (tout le reste = 404, même en POST).
if (!$ok && $path !== $login && !($path === '/deconnexion' || (!empty($_SESSION['pre']) && in_array($path, ['/verification', '/mot-de-passe'], true)))) not_found();
csrf_check();

// --- pages publiques (avant connexion complète) : seule l'adresse secrète existe
if ($path === $login) { require ROOT . '/pages/auth.php'; auth_login(); }
if ($path === '/verification' && !empty($_SESSION['pre'])) { require ROOT . '/pages/auth.php'; auth_step2(); }
if ($path === '/mot-de-passe' && !empty($_SESSION['pre'])) { require ROOT . '/pages/auth.php'; auth_password(); }
if ($path === '/deconnexion') { if ($ok) audit('logout'); $_SESSION = []; session_destroy(); redirect($login); }

if (!$ok) not_found(); // sans connexion, toute autre adresse = 404 (rien ne révèle l'existence du logiciel)

$routes = [
    '/' => ['dashboard', 'dash'], '/reservations' => ['bookings', 'bookings'], '/paiements' => ['payments', 'payments'],
    '/commissions' => ['commissions', 'commissions'], '/garantie-dommage' => ['garantie', 'garantie'],
    '/remboursements' => ['refunds', 'refunds_lite'], '/reversements' => ['payouts', 'payouts'], '/paiements-a-valider' => ['queue', 'payouts'], '/grand-livre' => ['ledger', 'ledger'],
    '/depenses' => ['expenses', 'expenses'], '/facturation' => ['invoices', 'invoices'], '/facture' => ['invoice', 'invoices'],
    '/rapports' => ['reports', 'reports'], '/parametres' => ['settings', '*'],
];
if (!isset($routes[$path])) not_found();
[$page, $perm] = $routes[$path];
if ($path === '/remboursements' && can('refunds')) $perm = 'refunds';
if (!can($perm) && !($perm === 'refunds_lite' && can('refunds'))) {
    // pas de droit sur la page d'accueil : on envoie vers la première page autorisée
    if ($path === '/') redirect(can('bookings') ? '/reservations' : '/deconnexion');
    not_found();
}
$nav = $path;
require ROOT . '/pages/' . $page . '.php';
