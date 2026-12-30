<?php
/**
 * Contrôleur frontal ChapTarif.
 */
require dirname(__DIR__) . '/app/bootstrap.php';

$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$path = '/' . trim($path, '/');

$routes = [
    // Site public
    '/'                     => 'pages/home.php',
    '/menage'               => 'pages/services.php',
    '/pressing'             => 'pages/services.php',
    '/location-car'         => 'pages/services.php',
    '/location-camion'      => 'pages/services.php',
    '/location-vehicule'    => 'pages/services.php',
    '/chauffeur'            => 'pages/services.php',
    '/coiffeuse'            => 'pages/services.php',
    '/maquilleuse'          => 'pages/services.php',
    '/onglerie'             => 'pages/services.php',
    '/covoiturage'          => 'pages/covoiturage.php',
    '/cars'                 => 'pages/cars.php',
    '/transport'            => 'pages/domaine.php',
    '/beaute'               => 'pages/domaine.php',
    '/services-a-domicile'   => 'pages/domaine.php',
    '/service-a-la-personne' => 'pages/gone.php', // ancienne adresse retirée de Google (410)
    '/immobilier'           => 'pages/immobilier.php',
    '/reserver'             => 'pages/checkout.php',
    '/reserver/code'        => 'pages/checkout_code.php',
    '/admin/codes'          => 'admin/codes.php',
    '/admin/supprimer'      => 'admin/delete.php',
    '/paiement'             => 'pages/pay.php',
    '/paiement/simulateur'  => 'pages/pay_simulator.php',
    '/paiement/manuel'      => 'pages/pay_manual.php',
    '/webhook/saspay'       => 'pages/webhook_saspay.php',
    '/cron/run'             => 'pages/cron_run.php',
    '/paiement/retour'      => 'pages/pay_return.php',
    '/connexion'            => 'pages/login.php',
    '/otp/envoyer'          => 'pages/otp_send.php',
    '/deconnexion'          => 'pages/logout.php',
    '/compte'               => 'pages/account.php',
    '/profil'               => 'pages/profile.php',
    '/compte-cree'          => 'pages/account_created.php',
    '/cle-de-securite'      => 'pages/passkey_setup.php',
    '/passkey'              => 'pages/passkey.php',
    '/billet'               => 'pages/ticket.php',
    '/devenir-prestataire'  => 'pages/become_provider.php',
    '/envoyer-dossier'      => 'pages/send_dossier.php',
    '/espace-prestataire'   => 'pages/provider_space.php',
    '/api/notifications'    => 'pages/push_api.php',
    '/chat'                 => 'pages/chat.php',
    '/admin/chat'           => 'admin/chat.php',
    '/admin/equipe'         => 'admin/team.php',
    '/admin/traduire'       => 'admin/translate.php',
    '/profil-prestataire'   => 'pages/provider_public.php',
    '/admin/annonces'       => 'admin/listings.php',
    '/prestataire/valider'  => 'pages/provider_validate.php',
    '/comment-ca-marche'    => 'pages/how.php',
    '/garantie-dommage'     => 'pages/garantie_dommage.php',
    '/contact'              => 'pages/contact.php',
    '/devis-menage'         => 'pages/devis_menage.php',
    '/devis-maquillage'     => 'pages/devis_maquillage.php',
    '/mentions-legales'     => 'pages/legal.php',
    '/conditions-generales' => 'pages/legal.php',
    '/confidentialite'      => 'pages/legal.php',
    '/sante'                => 'pages/health.php',

    // Back-office
    '/admin'                => 'admin/dashboard.php',
    '/admin/login'          => 'admin/login.php',
    '/admin/logout'         => 'admin/logout.php',
    '/admin/mot-de-passe'   => 'admin/password.php',
    '/admin/2fa'            => 'admin/twofa.php',
    '/admin/2fa/activer'    => 'admin/twofa.php',
    '/admin/securite'       => 'admin/security.php',
    '/admin/taches'         => 'admin/tasks.php',
    '/admin/reservations'   => 'admin/bookings.php',
    '/admin/reservation'    => 'admin/booking.php',
    '/admin/litiges'        => 'admin/litiges.php',
    '/admin/avis'           => 'admin/avis.php',
    '/admin/candidatures'   => 'admin/candidatures.php',
    '/admin/prestataires'   => 'admin/providers.php',
    '/admin/prestataire'    => 'admin/provider_edit.php',
    '/admin/prestataire/voir' => 'admin/provider_view.php',
    '/admin/document'       => 'admin/document.php',
    '/admin/offres'         => 'admin/offers.php',
    '/admin/cars'           => 'admin/trips.php',
    '/admin/covoiturage'    => 'admin/covoiturage.php',
    '/admin/immobilier'     => 'admin/properties.php',
    '/admin/bien'           => 'admin/property_edit.php',
    '/admin/zones'          => 'admin/zones.php',
    '/admin/clients'        => 'admin/clients.php',
    '/admin/reservations-non-abouties' => 'admin/abandoned.php',
    '/admin/client'         => 'admin/client_view.php',
    '/admin/finances'       => 'admin/finances.php',
    '/admin/paiements'      => 'admin/paiements.php',
    '/admin/controle'       => 'admin/control.php',
    '/admin/messages'       => 'admin/messages.php',
    // Super admin uniquement
    '/admin/administrateurs'=> 'admin/admins.php',
    '/admin/parametres'     => 'admin/settings.php',
    '/admin/transfert-fichiers' => 'admin/migrate_files.php',
    '/admin/journal'        => 'admin/audit.php',
];

// Fichiers publics stockés sur le disque (photos) : /f/chaptarif/<dossier>/<id>.<ext>
if (str_starts_with($path, '/f/')) {
    $id = substr($path, 3);
    if (!files_id_ok($id) || !files_exists($id, false)) { http_response_code(404); exit; }
    $ext = strtolower(pathinfo($id, PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'heic', 'pdf', 'webm', 'ogg', 'mp3', 'm4a', 'wav', 'mp4', 'ogv', 'txt', 'doc', 'docx', 'xls', 'xlsx'], true)) { http_response_code(404); exit; }
    $fp = files_path($id, false);
    header('Content-Type: ' . files_mime($ext));
    header('Content-Length: ' . filesize($fp));
    header('Cache-Control: public, max-age=31536000, immutable');
    header('X-Content-Type-Options: nosniff');
    if (in_array($ext, ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'txt'], true)) header('Content-Disposition: inline; filename="' . basename($id) . '"');
    readfile($fp);
    exit;
}

// Services pas encore ouverts : le public ne voit qu'une page « Bientôt disponible ».
$soonMap = ['/cars' => 'cars', '/covoiturage' => 'covoiturage', '/location-car' => 'location_car', '/location-camion' => 'location_camion'];
if (isset($soonMap[$path]) && universe_closed($soonMap[$path])) { $soonUk = $soonMap[$path]; $routes[$path] = 'pages/soon.php'; }

if (!isset($routes[$path])) not_found();

// Mode maintenance (le back-office reste accessible)
if (setting('maintenance') === '1' && !str_starts_with($path, '/admin') && !is_admin() && !in_array($path, ['/sante', '/webhook/saspay', '/cron/run', '/pulse.php'], true)) {
    http_response_code(503);
    require ROOT . '/views/maintenance.php';
    exit;
}

if (!in_array($path, ['/webhook/saspay', '/cron/run'], true)) csrf_check();

require ROOT . '/' . $routes[$path];
