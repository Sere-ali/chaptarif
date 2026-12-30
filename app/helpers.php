<?php
/**
 * Fonctions utilitaires communes.
 */

function e($s): string
{
    return htmlspecialchars((string) ($s ?? ''), ENT_QUOTES, 'UTF-8');
}

function fcfa($n): string
{
    return number_format((int) $n, 0, ',', "\u{202F}") . "\u{00A0}F";
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

/** Numéro client « C-0001 » / prestataire « P-0001 ». */
function client_code(?array $u): string
{
    return !empty($u['client_no']) ? 'C-' . str_pad((string) $u['client_no'], 4, '0', STR_PAD_LEFT) : '';
}

function provider_code(?array $p): string
{
    return !empty($p['provider_no']) ? 'P-' . str_pad((string) $p['provider_no'], 4, '0', STR_PAD_LEFT) : '';
}

/** Recherche par numéro : « C-12 », « c0012 », « P-0003 »… → [type, n] */
function parse_member_code(string $s): ?array
{
    return preg_match('/^\s*([CP])\s*-?\s*0*(\d{1,7})\s*$/i', $s, $m) ? [strtoupper($m[1]), (int) $m[2]] : null;
}

/** Chemin interne sûr (anti redirection ouverte : refuse //, \\, schémas et caractères de contrôle). */
function safe_path(string $p, string $default = '/'): string
{
    $d = rawurldecode($p);
    if ($p === '' || $p[0] !== '/' || strlen($p) > 500) return $default;
    foreach ([$p, $d] as $x) {
        if (str_starts_with($x, '//') || str_contains($x, '\\') || preg_match('/[\x00-\x1f\x7f]/', $x)) return $default;
    }
    return $p;
}

function redirect(string $to): never
{
    header('Location: ' . $to);
    exit;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function input(string $k, $default = null)
{
    $v = $_POST[$k] ?? $_GET[$k] ?? $default;
    return is_string($v) ? trim($v) : $v;
}

function client_ip(): string
{
    // Derrière Cloudflare : l'IP réelle (CF-Connecting-IP) n'est crue que si la requête porte
    // l'en-tête secret ajouté par Cloudflare (règle de transformation) — impossible à falsifier.
    $sec = (string) env('CF_EDGE_SECRET', '');
    if ($sec !== '' && hash_equals($sec, (string) ($_SERVER['HTTP_X_CT_EDGE'] ?? ''))) {
        $cf = trim((string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''));
        if (filter_var($cf, FILTER_VALIDATE_IP)) return $cf;
    }
    $f = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';
    if ($f) return trim(explode(',', $f)[0]);
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

/** La requête est-elle passée par le pare-feu Cloudflare de ChapTarif ? */
function via_cloudflare(): bool
{
    $sec = (string) env('CF_EDGE_SECRET', '');
    return $sec !== '' && hash_equals($sec, (string) ($_SERVER['HTTP_X_CT_EDGE'] ?? ''));
}

// ---- CSRF --------------------------------------------------------------------
function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    if (!is_post()) return;
    $t = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($t) || !hash_equals(csrf_token(), $t)) {
        http_response_code(419);
        exit('Session expirée. Veuillez recharger la page et réessayer.');
    }
}

// ---- Flash messages -----------------------------------------------------------
function flash(string $type, string $msg): void
{
    $_SESSION['_flash'][] = [$type, $msg];
}

function has_flash(string $type): bool
{
    foreach ($_SESSION['_flash'] ?? [] as $f) if (($f[0] ?? '') === $type) return true;
    return false;
}

function flashes(): array
{
    $f = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $f;
}

// ---- Paramètres ---------------------------------------------------------------
function setting(string $key, $default = null)
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach (all('SELECT key, value FROM settings') as $r) $cache[$r['key']] = $r['value'];
    }
    return $cache[$key] ?? $default;
}

function setting_set(string $key, string $value): void
{
    q('DELETE FROM settings WHERE key = ?', [$key]);
    q('INSERT INTO settings (key, value) VALUES (?, ?)', [$key, $value]);
}

// ---- Journal d'audit ----------------------------------------------------------
function audit(string $action, string $target = '', $details = ''): void
{
    $u = current_user();
    insert('audit_logs', [
        'user_id'    => $u['id'] ?? null,
        'user_label' => $u ? ($u['email'] ?: $u['phone']) . ' (' . $u['role'] . ')' : 'système',
        'action'     => $action,
        'target'     => $target,
        'details'    => is_string($details) ? $details : json_encode($details, JSON_UNESCAPED_UNICODE),
        'ip'         => client_ip(),
        'created_at' => now(),
    ]);
}

// ---- Univers ------------------------------------------------------------------
function universes(): array
{
    return [
        //  Transports
        'cars' => ['name' => 'Cars interurbains', 'dpitch' => 'Réservez votre billet de car pour voyager d’une ville à une autre en toute simplicité.', 'short' => 'Cars', 'emoji' => '', 'sub' => 'Lignes CI (UTB…)', 'color' => '#1F5C8C', 'bg' => '#EEF2F7', 'img' => 'univers-cars', 'url' => '/cars', 'group' => 'Transports',
            'pitch' => 'Billets interurbains en 3 clics. E-billet QR code, zéro file en gare.'],
        'location_car' => ['name' => 'Location de car', 'dpitch' => 'Louez un car ou un minibus avec chauffeur pour vos événements, sorties et déplacements en groupe.', 'short' => 'Car', 'emoji' => '', 'sub' => 'Groupes & Événements', 'color' => '#3A6EA5', 'bg' => '#EEF4FA', 'img' => 'univers-car-bus', 'url' => '/location-car', 'group' => 'Transports',
            'pitch' => 'Réservez un car ou un minibus avec chauffeur expérimenté pour vos événements.'],
        'location_vehicule' => ['name' => 'Location de véhicule', 'short' => 'Véhicule', 'emoji' => '', 'sub' => 'Voitures, 4x4 & minibus', 'color' => '#2F7FBF', 'bg' => '#EAF3FB', 'img' => 'univers-vehicule-4x4', 'url' => '/location-vehicule', 'group' => 'Transports',
            'pitch' => 'Louez votre véhicule en toute tranquillité.'],
        'chauffeur' => ['name' => 'Louer un chauffeur', 'dname' => 'Réserver un chauffeur', 'dpitch' => 'Bénéficiez d’un chauffeur pour vos déplacements, à Abidjan et à l’intérieur du pays.', 'short' => 'Chauffeur', 'emoji' => '', 'sub' => 'Chauffeur privé à la demande', 'color' => '#35557A', 'bg' => '#ECF1F7', 'img' => 'univers-chauffeur', 'url' => '/chauffeur', 'group' => 'Transports',
            'pitch' => 'Déplacez-vous en toute sérénité avec un chauffeur.'],
        'location_camion' => ['name' => 'Cargo', 'short' => 'Cargo', 'emoji' => '', 'sub' => 'Fret & Déménagement', 'color' => '#8A5A2B', 'bg' => '#FBF2E9', 'img' => 'univers-location-camion', 'url' => '/location-camion', 'group' => 'Transports',
            'pitch' => 'Un camion et son chauffeur pour vos déménagements, ramassage de gravier, meubles ou marchandises, etc.'],
        'covoiturage' => ['name' => 'Covoiturage', 'short' => 'Covoit.', 'emoji' => '', 'sub' => 'Trajets économiques partagés', 'color' => '#0E9F8E', 'bg' => '#E9FAF6', 'img' => 'univers-covoiturage', 'url' => '/covoiturage', 'group' => 'Transports',
            'pitch' => 'Voyagez à prix réduit, en toute sécurité, et partagez votre trajet avec des personnes qui vont dans la même direction que vous.'],
        //  Immobilier (Location)
        'immobilier' => ['name' => 'Immobilier', 'short' => 'Immobilier', 'emoji' => '', 'sub' => 'Studios, villas & appartements', 'color' => '#C98512', 'bg' => '#FFF7E8', 'img' => 'univers-immobilier', 'url' => '/immobilier', 'group' => 'Immobilier',
            'pitch' => 'Appartements, villas & studios à louer, inspectés, contrats et dépôts de garantie 100% sécurisés.'],
        //  Service à la personne
        'menage' => ['name' => 'Ménage ou aide à domicile', 'short' => 'Ménage', 'emoji' => '', 'sub' => 'Femmes de ménage pro', 'color' => '#C2407F', 'bg' => '#FCEFF5', 'img' => 'univers-menage', 'url' => '/menage', 'group' => 'Service à la personne',
            'pitch' => 'Aides ménagères aux profils CNI vérifiés, tarif fixe à la séance.'],
        'pressing' => ['name' => 'Pressing & repassage', 'short' => 'Pressing', 'emoji' => '', 'sub' => 'Collecte & Livraison', 'color' => '#2F6FB0', 'bg' => '#EEF5FC', 'img' => 'univers-pressing', 'url' => '/pressing', 'group' => 'Service à la personne',
            'pitch' => 'Collecte à domicile, lavage pro et retour sous 24 à 48h.'],
        //  Beauté à domicile
        'coiffeuse' => ['name' => 'Coiffeuse à domicile', 'short' => 'Coiffure', 'emoji' => '', 'sub' => 'Tresses & soins sans déplacement', 'color' => '#C2185B', 'bg' => '#FCE9F1', 'img' => 'univers-coiffeuse', 'url' => '/coiffeuse', 'group' => 'Beauté',
            'pitch' => 'Tresses, soins et coiffures réalisés chez vous.'],
        'maquilleuse' => ['name' => 'Maquilleuse à domicile', 'short' => 'Maquillage', 'emoji' => '', 'sub' => 'Cérémonies & Événements', 'color' => '#D6336C', 'bg' => '#FDEEF3', 'img' => 'univers-maquilleuse', 'url' => '/maquilleuse', 'group' => 'Beauté',
            'pitch' => 'Maquillage professionnel pour vos mariages, cérémonies et événements.'],
        'onglerie' => ['name' => 'Onglerie à domicile', 'short' => 'Onglerie', 'emoji' => '', 'sub' => 'Pose capsules & Vernis', 'color' => '#AD1457', 'bg' => '#FCE8EF', 'img' => 'univers-onglerie', 'url' => '/onglerie', 'group' => 'Beauté',
            'pitch' => 'Pose de capsules, vernis semi-permanent et soins des ongles.'],
    ];
}

function universe(string $key): array
{
    return universes()[$key] ?? ['name' => $key, 'emoji' => '•', 'color' => '#555', 'bg' => '#eee', 'short' => $key];
}

// ---- Domaines (regroupements pour la navigation) -------------------------------
// Certains univers sont réunis derrière un seul bouton (page /transport, /beaute)
// qui liste ensuite les univers concernés ; les autres restent affichés individuellement.
function domaines(): array
{
    return [
        'transport' => ['name' => 'Transport', 'short' => 'Transports', 'emoji' => '', 'sub' => 'Cars, location & chauffeur', 'color' => '#1F5C8C', 'bg' => '#EEF2F7', 'img' => 'univers-cars', 'url' => '/transport', 'group' => 'Transports',
            'pitch' => 'Cars interurbains, covoiturage, location de car ou de camion : comparez et réservez en un clic.',
            'tagline' => 'Voyagez simplement !',
            'select_h2' => 'Sélectionnez votre besoin', 'select_sub' => 'Trouvez le meilleur tarif, en quelques clics.',
            'trust_title' => 'Paiement sécurisé après confirmation :', 'trust_text' => 'Votre paiement est bloqué sur ChapTarif et n\'est versé au prestataire qu\'après la réalisation du service.',
            'keys' => ['cars', 'covoiturage', 'location_car', 'location_vehicule', 'chauffeur', 'location_camion']],
        'beaute' => ['name' => 'Beauté à domicile', 'short' => 'Beauté', 'title_m' => 'Beauté à Domicile', 'emoji' => '', 'sub' => 'Coiffure & maquillage', 'color' => '#C2185B', 'bg' => '#FCE9F1', 'img' => 'univers-coiffeuse', 'url' => '/beaute', 'group' => 'Beauté',
            'pitch' => 'Coiffeuse, maquilleuse et prothésiste ongulaire à domicile, prestataires vérifiés.',
            'tagline' => 'La beauté vient à vous !',
            'select_h2' => 'Sélectionnez votre prestation', 'select_sub' => 'La prestataire se déplace directement à votre adresse.',
            'trust_title' => 'Paiement débloqué après prestation :', 'trust_text' => 'Vous validez sur votre téléphone une fois votre coiffure, maquillage ou manucure terminée.',
            'keys' => ['coiffeuse', 'maquilleuse', 'onglerie']],
        'service-a-la-personne' => ['name' => 'Service à la personne', 'short' => 'Service à la personne', 'title_m' => 'Service à la personne', 'emoji' => '', 'sub' => 'Ménage & pressing', 'color' => '#7A4FB5', 'bg' => '#F3EEFB', 'img' => 'univers-menage', 'url' => '/services-a-domicile', 'group' => 'Service à la personne',
            'pitch' => 'Ménage à domicile et pressing & repassage de linge, prestataires vérifiés, tarif fixe.',
            'tagline' => 'Un intérieur propre, un quotidien plus serein !',
            'select_h2' => 'Sélectionnez votre besoin', 'select_sub' => 'Trouvez le service idéal, en quelques clics.',
            'trust_title' => 'Paiement sécurisé après prestation :', 'trust_text' => 'Votre paiement est bloqué sur ChapTarif et n\'est versé au prestataire qu\'après la confirmation du service.',
            'keys' => ['menage', 'pressing']],
    ];
}

function domaine(string $key): array
{
    return domaines()[$key] ?? ['name' => $key, 'emoji' => '•', 'color' => '#555', 'bg' => '#eee', 'short' => $key, 'keys' => []];
}

// Entrées affichées dans la navigation et sur la page d'accueil : les univers d'un
// même domaine "regroupé" (Transport, Beauté) apparaissent sous un seul bouton qui
// mène vers la page du domaine ; les autres univers (Immobilier, Ménage, Pressing)
// restent affichés chacun avec leur propre bouton, comme avant.
function nav_entries(): array
{
    $U = universes();
    $D = domaines();
    $grouped = [];
    foreach ($D as $dk => $d) {
        foreach ($d['keys'] as $k) $grouped[$k] = $dk;
    }
    $out = [];
    foreach ($U as $k => $x) {
        if (isset($grouped[$k])) {
            $dk = $grouped[$k];
            if (!isset($out[$dk])) $out[$dk] = $D[$dk];
        } else {
            $out[$k] = $x;
        }
    }
    return $out;
}

// ---- Tâches internes (attribution du Super Admin aux administrateurs) --------
// Une catégorie de tâche par « bouton » du site (les mêmes entrées que la
// navigation : Transport, Immobilier, Beauté, Service à la personne), plus
// une catégorie « Général » pour tout ce qui ne concerne pas un service précis.
function task_categories(): array
{
    return array_merge(
        ['general' => ['name' => 'Général / Autre', 'short' => 'Général', 'emoji' => '', 'color' => '#5A6778']],
        nav_entries()
    );
}

function task_category(string $key): array
{
    return task_categories()[$key] ?? ['name' => $key, 'short' => $key, 'emoji' => '•', 'color' => '#555'];
}

function task_statuses(): array
{
    return [
        'a_faire'  => ['À faire', 'gray'],
        'en_cours' => ['En cours', 'blue'],
        'termine'  => ['Terminé', 'green'],
        'annule'   => ['Annulé', 'red'],
    ];
}

function task_status_badge(string $s): string
{
    [$label, $c] = task_statuses()[$s] ?? [$s, 'gray'];
    return '<span class="badge badge-' . $c . '">' . e($label) . '</span>';
}

function task_priorities(): array
{
    return [
        'basse'   => ['Basse', 'gray'],
        'normale' => ['Normale', 'blue'],
        'haute'   => ['Haute', 'amber'],
        'urgente' => ['Urgente', 'red'],
    ];
}

function task_priority_badge(string $p): string
{
    [$label, $c] = task_priorities()[$p] ?? [$p, 'gray'];
    return '<span class="badge badge-' . $c . '">' . e($label) . '</span>';
}

// ---- Statuts de réservation ---------------------------------------------------
function statuses(): array
{
    return [
        'EN_ATTENTE_PAIEMENT' => ['En attente de paiement', 'gray'],
        'BLOQUE'              => ['Paiement confirmé · En attente de validation', 'blue'],
        'VALIDE'              => ['Terminé · Fonds versés', 'green'],
        'EN_LITIGE'           => ['En litige', 'red'],
        'REMBOURSE'           => ['Remboursé', 'amber'],
        'ANNULE'              => ['Annulé', 'gray'],
    ];
}

function status_badge(string $s): string
{
    [$label, $c] = statuses()[$s] ?? [$s, 'gray'];
    return '<span class="badge badge-' . $c . '">' . e($label) . '</span>';
}

/** Statut d'un versement prestataire (transactions.status) : [libellé, couleur]. */
function payout_labels(): array
{
    return [
        'A_VALIDER_GESTION' => ['Versement en cours', 'amber'],
        'A_VALIDER_FINANCE' => ['Versement en cours', 'amber'],
        'EN_COURS' => ['Versement en cours', 'amber'],
        'EFFECTUE' => ['Terminé · Fonds versés', 'green'],
        'ECHEC'    => ['Échec du versement', 'red'],
        'A_VIRER'  => ['Versement en cours', 'amber'],
    ];
}

/** Badge d'une réservation entière : pour une prestation validée, le libellé suit l'état réel du versement (SasPay). */
function booking_badge(array $b): string
{
    if (($b['status'] ?? '') === 'VALIDE') {
        $st = (string) val("SELECT status FROM transactions WHERE booking_id = ? AND type = 'REVERSEMENT' ORDER BY id DESC LIMIT 1", [$b['id']]);
        if ($st !== '' && isset(payout_labels()[$st])) {
            [$label, $c] = payout_labels()[$st];
            return '<span class="badge badge-' . $c . '">' . e($label) . '</span>';
        }
    }
    return status_badge((string) ($b['status'] ?? ''));
}

function kyc_badge(string $s, ?array $p = null): string
{
    $m = ['verified' => ['CNI vérifiée', 'green'], 'pending' => ['KYC en attente', 'amber'], 'rejected' => ['KYC refusé', 'red']];
    [$l, $c] = $m[$s] ?? [$s, 'gray'];
    $h = '<span class="badge badge-' . $c . '">' . e($l) . '</span>';
    // Casier judiciaire vérifié : dossier validé et casier fourni.
    if ($s === 'verified' && $p && !empty(provider_docs($p)['casier'])) $h .= ' <span class="badge badge-green">Casier judiciaire vérifié</span>';
    return $h;
}

function is_sponsored(?array $p): bool
{
    return $p && !empty($p['sponsored_until']) && $p['sponsored_until'] >= date('Y-m-d');
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name));
    $s = mb_substr($parts[0] ?? '', 0, 1) . mb_substr($parts[1] ?? '', 0, 1);
    return mb_strtoupper($s ?: '?');
}

function avatar(array $p, string $cls = ''): string
{
    // Photo de profil, sinon photo d'identité fournie à l'inscription (lien signé).
    if (empty($p['photo_url']) && !empty($p['docs'])) {
        $pd = json_decode((string) $p['docs'], true) ?: [];
        if (!empty($pd['photo']) && !str_ends_with((string) $pd['photo'], '.pdf')) {
            return '<img class="avatar ' . $cls . '" src="' . e(cld_doc_url($pd['photo'], 'c_fill,g_face,h_200,w_200/q_auto')) . '" alt="' . e($p['name']) . '" loading="lazy" style="object-fit:cover">';
        }
    }
    if (!empty($p['photo_url'])) {
        return '<img class="avatar ' . $cls . '" src="' . e(cld($p['photo_url'], 'w_160,h_160,c_fill,g_face,q_auto,f_auto')) . '" alt="' . e($p['name']) . '" loading="lazy">';
    }
    $hue = crc32($p['name']) % 360;
    return '<span class="avatar avatar-txt ' . $cls . '" style="--h:' . $hue . '">' . e(initials($p['name'])) . '</span>';
}

function stars(float $r): string
{
    return '<span class="stars" aria-label="Note ' . e(number_format($r, 1)) . ' sur 5">★ ' . e(number_format($r, 1, ',', '')) . '</span>';
}

function ref_gen(string $prefix = 'CT'): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $s = '';
    for ($i = 0; $i < 6; $i++) $s .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    return $prefix . '-' . $s;
}

/** Indicatifs proposés dans les champs téléphone (code => [pays, drapeau]). */
function phone_countries(): array
{
    return [
        '225' => ["Côte d'Ivoire", '🇨🇮'], '33' => ['France', '🇫🇷'], '226' => ['Burkina Faso', '🇧🇫'], '223' => ['Mali', '🇲🇱'],
        '221' => ['Sénégal', '🇸🇳'], '224' => ['Guinée', '🇬🇳'], '228' => ['Togo', '🇹🇬'], '229' => ['Bénin', '🇧🇯'],
        '227' => ['Niger', '🇳🇪'], '233' => ['Ghana', '🇬🇭'], '231' => ['Liberia', '🇱🇷'], '237' => ['Cameroun', '🇨🇲'],
        '234' => ['Nigeria', '🇳🇬'], '241' => ['Gabon', '🇬🇦'], '242' => ['Congo', '🇨🇬'], '243' => ['RD Congo', '🇨🇩'],
        '212' => ['Maroc', '🇲🇦'], '216' => ['Tunisie', '🇹🇳'], '32' => ['Belgique', '🇧🇪'], '41' => ['Suisse', '🇨🇭'],
        '44' => ['Royaume-Uni', '🇬🇧'], '49' => ['Allemagne', '🇩🇪'], '39' => ['Italie', '🇮🇹'], '34' => ['Espagne', '🇪🇸'],
        '1' => ['États-Unis / Canada', '🇺🇸'], '971' => ['Émirats', '🇦🇪'], '961' => ['Liban', '🇱🇧'], '86' => ['Chine', '🇨🇳'],
    ];
}

/**
 * Numéro au format international (+indicatif…). Accepte les numéros du monde entier :
 * « +33 6… » / « 0033 6… » saisis en entier, ou un numéro local avec l'indicatif choisi (champ « cc »).
 */
function normalize_phone(string $p, ?string $cc = null): ?string
{
    $raw = trim($p);
    $d = preg_replace('/\D+/', '', $raw);
    if ($d === '') return null;
    if (str_starts_with($raw, '+') || str_starts_with($d, '00')) {
        $d = ltrim(str_starts_with($d, '00') ? substr($d, 2) : $d, '0');
    } else {
        $cc = preg_replace('/\D+/', '', (string) ($cc ?? ($_POST['cc'] ?? '225'))) ?: '225';
        if ($cc === '225') {
            if (str_starts_with($d, '225') && strlen($d) === 13) $d = substr($d, 3);
            if (strlen($d) !== 10) return null;
            return '+225' . $d;
        }
        if (str_starts_with($d, $cc) && strlen($d) > strlen($cc) + 6) $d = substr($d, strlen($cc));
        $d = $cc . ltrim($d, '0');
    }
    if (str_starts_with($d, '225')) return strlen($d) === 13 ? '+' . $d : null;
    return (strlen($d) >= 8 && strlen($d) <= 15) ? '+' . $d : null;
}

function fmt_phone(?string $p): string
{
    if (!$p) return '';
    $d = preg_replace('/\D+/', '', $p);
    if (str_starts_with($d, '225') && strlen($d) === 13) return '+225 ' . trim(chunk_split(substr($d, 3), 2, ' '));
    if (strlen($d) === 10 && !str_starts_with((string) $p, '+')) return '+225 ' . trim(chunk_split($d, 2, ' '));
    foreach (array_keys(phone_countries()) as $cc) {
        $cc = (string) $cc;
        if ($cc !== '225' && str_starts_with($d, $cc) && strlen($d) > strlen($cc) + 5) { $l = substr($d, strlen($cc)); $h = strlen($l) % 2 ? $l[0] . ' ' : ''; return '+' . $cc . ' ' . $h . trim(chunk_split(strlen($l) % 2 ? substr($l, 1) : $l, 2, ' ')); }
    }
    return '+' . $d;
}

/** Champ téléphone international : liste d'indicatifs + numéro. */
function phone_field(string $name = 'phone', string $placeholder = '07 00 00 00 00', bool $required = true, string $value = ''): string
{
    $opts = '';
    foreach (phone_countries() as $cc => [$n, $f]) $opts .= '<option value="' . $cc . '"' . ($cc === '225' ? ' selected' : '') . '>' . $f . ' +' . $cc . ' · ' . e($n) . '</option>';
    return '<div class="tel tel-intl"><select name="cc" aria-label="Indicatif du pays" data-cc>' . $opts . '</select><input name="' . e($name) . '" inputmode="tel" autocomplete="tel" placeholder="' . e($placeholder) . '"' . ($required ? ' required' : '') . ' value="' . e($value) . '"></div>';
}

function fmt_date(?string $d, bool $time = false): string
{
    if (!$d) return '—';
    $ts = strtotime($d);
    $mois = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
    $s = date('j', $ts) . ' ' . $mois[(int) date('n', $ts) - 1] . ' ' . date('Y', $ts);
    return $time ? $s . ' · ' . date('H:i', $ts) : $s;
}

function zones_list(): array
{
    return all('SELECT * FROM zones WHERE active = 1 ORDER BY commune, name');
}

function zone_options(?int $selected = null): string
{
    $out = '';
    $group = null;
    foreach (zones_list() as $z) {
        if ($group !== $z['commune']) {
            if ($group !== null) $out .= '</optgroup>';
            $group = $z['commune'];
            $out .= '<optgroup label="' . e($group) . '">';
        }
        $out .= '<option value="' . (int) $z['id'] . '"' . ($selected === (int) $z['id'] ? ' selected' : '') . '>' . e($z['name']) . '</option>';
    }
    return $out . ($group !== null ? '</optgroup>' : '');
}

function communes(): array
{
    return array_column(all('SELECT DISTINCT commune FROM zones WHERE active = 1 ORDER BY commune'), 'commune');
}

function view(string $file, array $vars = []): void
{
    extract($vars);
    require ROOT . '/views/' . $file . '.php';
}

function not_found(): never
{
    http_response_code(404);
    $title = 'Page introuvable';
    view('layout/header', compact('title'));
    echo '<section class="container section center"><div class="empty"><div class="empty-ico"></div><h1>Page introuvable</h1><p>Cette page n\'existe pas ou a été déplacée.</p><a class="btn btn-primary" href="/">Retour à l\'accueil</a></div></section>';
    view('layout/footer');
    exit;
}

function paginate(int $total, int $per = 25): array
{
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $pages = max(1, (int) ceil($total / $per));
    $page = min($page, $pages);
    return [$page, $pages, ($page - 1) * $per, $per];
}

function pager(int $page, int $pages): string
{
    if ($pages <= 1) return '';
    $qs = $_GET;
    $h = '<nav class="pager">';
    for ($i = 1; $i <= $pages; $i++) {
        $qs['page'] = $i;
        $h .= '<a class="' . ($i === $page ? 'on' : '') . '" href="?' . e(http_build_query($qs)) . '">' . $i . '</a>';
    }
    return $h . '</nav>';
}


/**
 * Cible du bouton « Retour » : la page parente logique (jamais vide hors accueil).
 * @return array{0:string,1:string}|null  [url, libellé] ou null (accueil)
 */
function back_target(string $path): ?array
{
    $path = '/' . trim($path, '/');
    if ($path === '/') return null;
    $key = str_replace('-', '_', trim($path, '/'));
    foreach (domaines() as $d) {
        if (in_array($key, $d['keys'], true)) return [$d['url'], $d['name']];
    }
    if ($path === '/immobilier') return !empty($_GET['id']) || !empty($_GET['cat']) || !empty($_GET['type']) || !empty($_GET['commune']) ? ['/immobilier', 'Immobilier'] : ['/', 'Accueil'];
    if ($path === '/profil-prestataire') {
        $p = one('SELECT universe FROM providers WHERE id = ?', [(int) ($_GET['id'] ?? 0)]);
        return $p ? ['/' . str_replace('_', '-', $p['universe']), 'la liste'] : ['/', 'Accueil'];
    }
    if (str_starts_with($path, '/reserver') || str_starts_with($path, '/paiement') || $path === '/billet') return ['history', 'Retour'];
    return ['/', 'Accueil'];
}


/** Reçoit la pièce jointe d'un message de chat (fichier ou note vocale). @return array{ok:bool,error?:string,data?:array} */
function chat_attachment(): array
{
    if (empty($_FILES['file']) || ($_FILES['file']['error'] ?? 4) === UPLOAD_ERR_NO_FILE) return ['ok' => true, 'data' => []];
    $f = $_FILES['file'];
    $extra = ['audio/webm', 'audio/ogg', 'audio/mpeg', 'audio/mp4', 'audio/x-m4a', 'audio/wav', 'audio/x-wav', 'video/webm', 'video/mp4', 'video/ogg', 'application/ogg',
        'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'text/plain', 'image/gif'];
    $r = cld_upload($f, 'chaptarif/chat', 'upload', $extra);
    if (!$r['ok']) return $r;
    $voice = !empty($_POST['voice']);
    $m = $r['mime'] ?? '';
    $type = ($voice && (str_starts_with($m, 'audio/') || str_starts_with($m, 'video/'))) ? 'audio' : (str_starts_with($m, 'audio/') ? 'audio' : (str_starts_with($m, 'image/') ? 'image' : 'file'));
    if (str_starts_with($m, 'video/') && !$voice) return ['ok' => false, 'error' => 'Les vidéos ne sont pas acceptées.'];
    return ['ok' => true, 'data' => ['att_url' => $r['url'], 'att_type' => $type, 'att_name' => mb_substr(basename((string) $f['name']), 0, 80)]];
}

/** Ajoute à chaque message : mine, read, quote (message cité). $admin = vue de l'équipe. */
function chat_decorate(array $rows, bool $admin, string $otherName): array
{
    $mineSender = $admin ? 'admin' : 'user';
    $ids = array_values(array_filter(array_map(fn($r) => (int) ($r['reply_to'] ?? 0), $rows)));
    $quoted = [];
    if ($ids) {
        foreach (all('SELECT id, sender, body, att_type, att_name FROM chat_messages WHERE id IN (' . implode(',', array_map('intval', $ids)) . ')') as $q) $quoted[(int) $q['id']] = $q;
    }
    $viewer = current_user();
    $allIds = array_map(fn($r) => (int) $r['id'], $rows);
    $rx = reactions_for('chat', $allIds, (int) ($viewer['id'] ?? 0), $admin ? 'admin' : 'user');
    $rc = chat_reply_counts($allIds);
    foreach ($rows as &$r) {
        $r['rx'] = $rx[(int) $r['id']] ?? [];
        $r['rc'] = $rc[(int) $r['id']] ?? 0;
        $r['mine'] = $r['sender'] === $mineSender;
        $r['sname'] = (!$admin && !$r['mine'] && $r['sender'] === 'admin') ? $otherName : '';
        $r['about_admin'] = $admin ? ($r['about'] ?? null) : null; // mention réservée à l'équipe
        $r['about_uid'] = $r['about_admin'] ? chat_about_uid((string) $r['about_admin']) : null;
        $r['read'] = $r['mine'] && (int) ($admin ? $r['read_by_user'] : $r['read_by_admin']) === 1;
        $r['quote'] = null;
        if (!empty($r['reply_to']) && isset($quoted[(int) $r['reply_to']])) {
            $q = $quoted[(int) $r['reply_to']];
            $txt = $q['body'] !== '' ? mb_substr($q['body'], 0, 120) : match ($q['att_type']) { 'image' => ' Photo', 'audio' => ' Message vocal', default => ' ' . ($q['att_name'] ?: 'Fichier') };
            $r['quote'] = ['who' => $q['sender'] === $mineSender ? 'Vous' : $otherName, 'text' => $txt, 'id' => (int) $q['id']];
        }
    }
    return $rows;
}

/** Rendu HTML d'un message de chat (déjà décoré). */
/** Nombre de réponses (messages qui citent ce message) : [id => n]. */
function chat_reply_counts(array $ids): array
{
    $ids = array_values(array_filter(array_map('intval', $ids)));
    if (!$ids) return [];
    $o = [];
    foreach (all('SELECT reply_to, COUNT(*) AS n FROM chat_messages WHERE in_thread = 1 AND reply_to IN (' . implode(',', $ids) . ') GROUP BY reply_to') as $r) $o[(int) $r['reply_to']] = (int) $r['n'];
    return $o;
}

/** Réactions et nombres de réponses des derniers messages d'une conversation (pour la mise à jour en direct). */
function chat_meta(int $userId, bool $admin, ?string $scope = null): array
{
    $ids = array_map('intval', array_column(all('SELECT id FROM chat_messages WHERE user_id = ?' . ($scope ? ' AND ' . $scope : '') . ' ORDER BY id DESC LIMIT 200', [$userId]), 'id'));
    $viewer = current_user();
    $rx = reactions_for('chat', $ids, (int) ($viewer['id'] ?? 0), $admin ? 'admin' : 'user');
    return ['rx' => (object) $rx, 'rc' => (object) chat_reply_counts($ids)];
}

/** Démarchage commercial / spam typique des formulaires de contact (liens + vocabulaire de prospection). */
function contact_is_spam(string $msg, string $email = ''): bool
{
    $t = mb_strtolower($msg);
    $kw = 0;
    foreach (['seo', 'ranking', 'backlink', 'followers', 'instagram', 'unsubscribe', 'free trial', 'proposal', 'quote/package', 'traffic', 'organically', 'outreach', 'guest post', 'domain', 'digital marketing', 'we recently built', 'our team helps', 'i took a quick look', 'your website', 'web design', 'crypto', 'bitcoin', 'casino', 'backlinks', 'lead generation'] as $w) if (str_contains($t, $w)) $kw++;
    $links = preg_match_all('~https?://|www\\.~i', $t);
    if ($kw >= 3 || ($kw >= 2 && $links) || str_contains($t, 'unsubscribe')) return true;
    return $links >= 3;
}

function chat_msg_html(array $m): string
{
    if (($m['body'] ?? '') !== '' && preg_match('/^(✔ Demande résolue|↻ Demande rouverte) · (Dossier .+)$/u', (string) $m['body'], $sy)) {
        return '<div class="wa-msg wa-sys' . (str_starts_with($sy[1], '✔') ? ' ok' : '') . '" data-id="' . (int) $m['id'] . '"><div class="wa-sys-box"><b>' . (str_starts_with($sy[1], '✔') ? '<i>✓</i>' : '<i>↻</i>') . e(mb_substr($sy[1], 2)) . '</b><small>' . e($sy[2]) . ' · ' . e(substr($m['created_at'], 11, 5)) . '</small></div></div>';
    }
    $h = '<div class="wa-msg ' . ($m['mine'] ? 'me' : 'them') . (!empty($m['in_thread']) ? ' wa-in-thread' : '') . '" data-id="' . (int) $m['id'] . '"' . (!empty($m['reply_to']) ? ' data-reply-to="' . (int) $m['reply_to'] . '"' : '') . '>';
    if (!empty($m['sname'])) $h .= '<div class="wa-sn"><i class="wa-sn-av"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 14v-2a8 8 0 0 1 16 0v2"/><rect x="2.5" y="13" width="4" height="6" rx="1.5"/><rect x="17.5" y="13" width="4" height="6" rx="1.5"/></svg></i><b>' . e($m['sname']) . '</b></div>';
    if (!empty($m['about_admin'])) $h .= !empty($m['about_uid'])
        ? '<a class="wa-about" href="/admin/chat?u=' . (int) $m['about_uid'] . '" title="Ouvrir la conversation">✉️ ' . e($m['about_admin']) . ' →</a>'
        : '<div class="wa-about">✉️ ' . e($m['about_admin']) . '</div>';
    if (!empty($m['quote'])) $h .= '<div class="wa-quote"><b>' . e($m['quote']['who']) . '</b><span>' . e($m['quote']['text']) . '</span></div>';
    if (!empty($m['att_url'])) {
        $u = e($m['att_url']);
        $h .= match ($m['att_type']) {
            'image' => '<a href="' . $u . '" target="_blank" rel="noopener"><img class="wa-img" src="' . e(cld($m['att_url'], 'w_480,q_auto,f_auto')) . '" alt="Photo" loading="lazy"></a>',
            'audio' => '<audio controls preload="none" src="' . $u . '"></audio>',
            default => '<a class="wa-file" href="' . $u . '" target="_blank" rel="noopener"> ' . e($m['att_name'] ?: 'Fichier') . '</a>',
        };
    }
    if ($m['body'] !== '') $h .= '<span class="wa-txt">' . nl2br(e($m['body'])) . '</span>';
    $h .= '<span class="wa-meta">' . e(substr($m['created_at'], 11, 5)) . ($m['mine'] ? ' <i class="wa-tick' . ($m['read'] ? ' read' : '') . '">✓✓</i>' : '') . '</span>';
    $h .= reactions_html($m['rx'] ?? [], (int) $m['id']);
    $h .= '<button type="button" class="wa-thread" data-thread="' . (int) $m['id'] . '"' . (empty($m['rc']) ? ' hidden' : '') . '>🧵 <span>' . (int) ($m['rc'] ?? 0) . '</span> réponse' . (($m['rc'] ?? 0) > 1 ? 's' : '') . '</button>';
    return $h . '<button type="button" class="wa-reply" aria-label="Répondre" title="Répondre">↩</button><button type="button" class="wa-thr" data-thread-open="' . (int) $m['id'] . '" aria-label="Répondre dans un fil" title="Répondre dans un fil">🧵</button></div>';
}

function chat_json(array $r): array
{
    return ['id' => (int) $r['id'], 'reply_to' => (int) ($r['reply_to'] ?? 0), 'th' => (int) ($r['in_thread'] ?? 0), 'rx' => $r['rx'] ?? [], 'rc' => (int) ($r['rc'] ?? 0), 'me' => $r['mine'], 'read' => $r['read'], 'body' => (string) $r['body'], 'time' => substr($r['created_at'], 11, 5), 'quote' => $r['quote'], 'about' => $r['about_admin'] ?? null, 'about_uid' => $r['about_uid'] ?? null,
        'att' => empty($r['att_url']) ? null : ['type' => $r['att_type'], 'url' => $r['att_url'], 'name' => $r['att_name'], 'img' => $r['att_type'] === 'image' ? cld($r['att_url'], 'w_480,q_auto,f_auto') : null]];
}

/** Mention « Pour le prestataire / Pour le client … » → compte de la personne visée (pour ouvrir son chat). */
function chat_about_uid(string $about): ?int
{
    static $cache = [];
    if (array_key_exists($about, $cache)) return $cache[$about];
    $uid = null;
    $ref = preg_match('/\(réservation ([^)]+)\)/u', $about, $m) ? $m[1] : null;
    if (str_starts_with($about, 'Pour le client') && $ref) {
        $uid = (int) val('SELECT user_id FROM bookings WHERE ref = ?', [$ref]) ?: null;
    } elseif (str_starts_with($about, 'Pour le prestataire')) {
        $phone = $ref ? val('SELECT p.phone FROM bookings b JOIN providers p ON p.id = b.provider_id WHERE b.ref = ?', [$ref]) : null;
        if (!$phone && preg_match('/^Pour le prestataire (.+?)(?: \(réservation [^)]*\))?$/u', $about, $n)) $phone = val('SELECT phone FROM providers WHERE name = ? ORDER BY id LIMIT 1', [$n[1]]);
        if ($phone) $uid = (int) val('SELECT id FROM users WHERE phone = ?', [$phone]) ?: null;
    }
    return $cache[$about] = $uid;
}

/** Valide l'identifiant du message auquel on répond (même conversation). */
function chat_reply_id(int $userId): ?int
{
    $id = (int) ($_POST['reply_to'] ?? 0);
    return ($id && one('SELECT id FROM chat_messages WHERE id = ? AND user_id = ?', [$id, $userId])) ? $id : null;
}

/** Pièces à fournir à l'inscription d'un prestataire, selon son activité. */
function kyc_docs_required(string $universe): array
{
    return match ($universe) {
        'pressing', 'coiffeuse', 'maquilleuse', 'onglerie' => ['cni_recto', 'cni_verso', 'photo'],
        'menage' => ['cni_recto', 'cni_verso', 'photo', 'casier'],
        'covoiturage' => ['permis', 'photo', 'carte_grise', 'assurance'],
        'chauffeur' => ['permis', 'photo'],
        'cars', 'location_car', 'location_camion' => ['rccm', 'statuts', 'cni_rep_recto', 'cni_rep_verso'],
        'location_vehicule' => ['cni_recto', 'cni_verso', 'photo'], // carte grise, assurance et visite technique : par véhicule
        'immobilier' => ['titre_propriete', 'cni_proprio_recto', 'cni_proprio_verso'],
        default => ['cni_recto', 'cni_verso', 'photo'],
    };
}

/** Documents KYC d'un prestataire (JSON docs + anciennes colonnes, ancienne clé « cni » = recto). */
function provider_docs(array $p): array
{
    $d = json_decode((string) ($p['docs'] ?? ''), true) ?: [];
    $d += array_filter(['cni_recto' => $p['cni_public_id'] ?? null, 'casier' => $p['casier_public_id'] ?? null, 'permis' => $p['permis_public_id'] ?? null, 'carte_grise' => $p['vehicule_public_id'] ?? null]);
    foreach (['cni', 'cni_rep', 'cni_proprio'] as $o) if (!empty($d[$o]) && empty($d[$o . '_recto'])) $d[$o . '_recto'] = $d[$o];
    if (!empty($p['cni_verso_public_id'])) $d['cni_verso'] ??= $p['cni_verso_public_id'];
    return $d;
}

/** Les 4 grands services du back office : [libellé, univers, couleur, icône SVG].
 *  Un administrateur spécialisé (ex. Transport) ne voit que le sien. */
function admin_services(bool $all = false): array
{
    $sv = [
    'transport' => ['Transport', domaine('transport')['keys'], '#1F5C8C', '<path d="M4 16V7a3 3 0 0 1 3-3h10a3 3 0 0 1 3 3v9M4 16h16v2a1 1 0 0 1-1 1h-1a1 1 0 0 1-1-1v-1H7v1a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1zM4 11h16"/><circle cx="8" cy="14" r=".6"/><circle cx="16" cy="14" r=".6"/>'],
    'immobilier' => ['Immobilier', ['immobilier'], '#C98512', '<path d="M3 11.5 12 4l9 7.5V20H3z"/><path d="M10 20v-5h4v5"/>'],
    'service-a-la-personne' => ['Service à la personne', domaine('service-a-la-personne')['keys'], '#7A4FB5', '<path d="M4 10h11l-1.5 10h-8z"/><path d="M6.5 10a3 3 0 0 1 6 0"/><path d="M20 3l-2.5 11M16 14h3l1 6h-5z"/>'],
    'beaute' => ['Beauté', domaine('beaute')['keys'], '#C2185B', '<path d="M12 19c-3-2-4-5-4-8 0-2 1.5-4.5 4-6 2.5 1.5 4 4 4 6 0 3-1 6-4 8z"/><path d="M12 19c-4 0-8-2-9-6 2-.5 4 0 5 .8M12 19c4 0 8-2 9-6-2-.5-4 0-5 .8"/>'],
];
    $sc = $all ? '' : admin_scope();
    return $sc === '' ? $sv : array_intersect_key($sv, [$sc => 1]);
}

/** Lien d'affichage d'un document KYC dans le back office. */
function doc_url(array $p, string $k, bool $thumb = false): string
{
    return '/admin/document?id=' . (int) $p['id'] . '&k=' . rawurlencode($k) . ($thumb ? '&t=1' : '');
}

/** Libellés des documents demandés aux prestataires (clé => [titre, précision]). */
function kyc_doc_labels(): array
{
    return [
        'cni_recto' => ['Pièce d’identité — recto', 'face avant : CNI, passeport ou titre de séjour'],
        'cni_verso' => ['Pièce d’identité — verso', 'face arrière'],
        'photo' => ['Photo d’identité', ''],
        'casier' => ['Casier judiciaire', 'moins de 3 mois'],
        'permis' => ['Permis de conduire valide', ''],
        'carte_grise' => ['Carte grise du véhicule', ''],
        'assurance' => ['Assurance du véhicule valide', ''],
        'rccm' => ['Extrait du RCCM', 'entreprise de transport ou de location'],
        'statuts' => ['Statuts de la société', ''],
        'cni_rep_recto' => ['Pièce d’identité du représentant légal — recto', 'face avant'],
        'cni_rep_verso' => ['Pièce d’identité du représentant légal — verso', 'face arrière'],
        'titre_propriete' => ['Titre de propriété ou attestation de mise à disposition du bien', 'contrat de gestion, mandat, etc.'],
        'cni_proprio_recto' => ['Pièce d’identité du propriétaire — recto', 'face avant : CNI, passeport ou titre de séjour'],
        'cni_proprio_verso' => ['Pièce d’identité du propriétaire — verso', 'face arrière'],
    ];
}

/**
 * Champs d'une annonce prestataire selon l'activité.
 * Retourne ['title_ph' => ..., 'price_label' => ..., 'units' => [...], 'fields' => [clé => [label, type, options|placeholder, required]]]
 * Types : text, number, select, multi (cases à cocher), yesno, date, textarea.
 */
function listing_schema(string $universe): array
{
    $yn = ['Oui', 'Non'];
    $zones = ['zones', ' Zones / quartiers desservis', 'text', 'Ex. Cocody, Marcory, Plateau'];
    $S = [
        'immobilier' => [
            'title_ph' => 'Ex. Appartement 2 chambres salon — Cocody Angré', 'price_label' => 'Loyer mensuel (F CFA)', 'units' => ['mois'],
            'fields' => [
                'type' => ['Type de logement', 'select', ['Studio', '1 chambre salon', '2 chambres salon', '3 chambres salon', '4 chambres salon', 'Villa', 'Duplex'], true],
                'quartier' => [' Quartier', 'text', 'Ex. Angré 8e tranche', true],
                'chambres' => ['Nombre de chambres', 'number', '2'],
                'piscine' => ['Piscine', 'select', ['Oui', 'Non']],
                'jardin' => ['Jardin', 'select', ['Oui', 'Non']],
                'garage' => ['Garage', 'select', ['Oui', 'Non']],
                'meuble' => ['Logement meublé', 'select', ['Non', 'Oui']],
                'personnes' => ['Nombre de personnes accueillies (meublé)', 'number', '2'],
                'sdb' => ['Salles de bain / douches', 'number', '1'],
                'surface' => ['Superficie (m²)', 'number', '60'],
                'etage' => ['Étage', 'text', 'Ex. 3e étage / rez-de-chaussée'],
                'caution' => ['Caution (nombre de mois)', 'number', '2'],
                'avance' => ['Avance sur loyer (nombre de mois)', 'number', '2'],
                'dispo' => ['Disponible à partir du', 'date'],
                'equip' => ['Équipements & atouts', 'multi', ['Climatisation', 'Compteur électrique individuel', 'Compteur d\'eau (SODECI)', 'Parking', 'Gardien / sécurité 24/7', 'Clôture / portail', 'Groupe électrogène', 'Cuisine équipée', 'Balcon / terrasse', 'Internet / fibre']],
            ],
        ],
        'pressing' => [
            'title_ph' => 'Ex. Pressing costumes & chemises avec collecte', 'price_label' => 'Prix (F CFA)', 'units' => ['pièce', 'kg', 'forfait'],
            'fields' => [
                'linge' => ['Linge pris en charge', 'multi', ['Chemises', 'Costumes', 'Robes', 'Pagnes / tenues traditionnelles', 'Grand boubou / Bazin', 'Draps & housses', 'Couettes / couvertures', 'Rideaux', 'Tapis']],
                'prestation' => ['Prestations', 'multi', ['Lavage', 'Repassage', 'Nettoyage à sec', 'Détachage', 'Amidonnage']],
                'delai' => ['Délai de retour', 'select', ['24 h', '48 h', '72 h', '1 semaine']],
                'collecte' => ['Collecte à domicile', 'yesno', $yn],
                'livraison' => ['Livraison à domicile', 'yesno', $yn],
                $zones[0] => array_slice($zones, 1),
            ],
        ],
        'menage' => [
            'title_ph' => 'Ex. Ménage complet 3 pièces', 'price_label' => 'Prix (F CFA)', 'units' => ['séance', 'heure', 'jour', 'forfait'],
            'fields' => [
                'prestation' => ['Type de prestation', 'select', ['Ménage standard', 'Ménage grand logement', 'Repassage', 'Nettoyage des vitres', 'Nettoyage après travaux', 'Aide à domicile (garde, courses…)'], true],
                'pieces' => ['Nombre de pièces maximum', 'number', '3'],
                'duree' => ['Durée de la séance (heures)', 'number', '4'],
                'produits' => ['Produits & matériel fournis', 'yesno', $yn],
                'repassage' => ['Repassage inclus', 'yesno', $yn],
                'jours' => ['Jours de disponibilité', 'multi', ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche']],
                $zones[0] => array_slice($zones, 1),
            ],
        ],
        'coiffeuse' => [
            'title_ph' => 'Ex. Tissage ou pose de perruque à domicile', 'price_label' => 'Tarif (F CFA)', 'units' => ['séance', 'forfait'],
            'fields' => [
                'prestation' => ['Type de coiffure', 'select', ['Tissage', 'Pose de perruque', 'Nattes / tresses', 'Chignon', 'Knotless / Boho braids', 'Twists / Vanilles', 'Wash and Go', 'Soins capillaires', 'Autre'], true],
                'duree' => ['Durée estimée (heures)', 'number', '3'],
                'meches' => ['Mèches / produits fournis', 'yesno', $yn],
                'domicile' => ['Se déplace à domicile', 'yesno', $yn],
                'experience' => ['Années d\'expérience', 'number', '5'],
                $zones[0] => array_slice($zones, 1),
            ],
        ],
        'maquilleuse' => [
            'title_ph' => 'Ex. Maquillage mariée à domicile', 'price_label' => 'Tarif (F CFA)', 'units' => ['séance', 'forfait'],
            'fields' => [
                'prestation' => ['Type de maquillage', 'select', ['Maquillage de jour', 'Maquillage soirée / événement', 'Maquillage mariage', 'Maquillage artistique', 'Cours de maquillage'], true],
                'duree' => ['Durée estimée (heures)', 'number', '1'],
                'produits' => ['Produits fournis', 'yesno', $yn],
                'domicile' => ['Se déplace à domicile', 'yesno', $yn],
                'experience' => ['Années d\'expérience', 'number', '5'],
                $zones[0] => array_slice($zones, 1),
            ],
        ],
        'onglerie' => [
            'title_ph' => 'Ex. Pose de gel et nail art', 'price_label' => 'Tarif (F CFA)', 'units' => ['séance', 'forfait'],
            'fields' => [
                'prestation' => ['Type de prestation', 'select', ['Manucure / beauté des ongles', 'Vernis classique', 'Vernis semi-permanent', 'Pose de capsules', 'Gel / acrygel', 'Remplissage', 'Nail art', 'Dépose'], true],
                'duree' => ['Durée estimée (heures)', 'number', '2'],
                'produits' => ['Produits & matériel fournis', 'yesno', $yn],
                'domicile' => ['Se déplace à domicile', 'yesno', $yn],
                'experience' => ['Années d\'expérience', 'number', '3'],
                $zones[0] => array_slice($zones, 1),
            ],
        ],
        'cars' => [
            'title_ph' => 'Ex. Abidjan → Yamoussoukro, départ 07h', 'price_label' => 'Prix par place (F CFA)', 'units' => ['personne'],
            'fields' => [
                'compagnie' => ['Compagnie', 'text', 'Ex. UTB', true],
                'depart' => ['Ville de départ', 'text', 'Ex. Abidjan', true],
                'arrivee' => ['Ville d\'arrivée', 'text', 'Ex. Bouaké', true],
                'horaire' => ['Heure de départ', 'text', 'Ex. 07:00'],
                'classe' => ['Classe', 'select', ['Standard', 'VIP', 'Climatisé']],
                'places' => ['Nombre de places', 'number', '55'],
                'bagages' => ['Bagages inclus', 'yesno', $yn],
            ],
        ],
        'covoiturage' => [
            'title_ph' => 'Ex. Abidjan → Grand-Bassam, tous les matins', 'price_label' => 'Prix par personne (F CFA)', 'units' => ['personne'],
            'fields' => [
                'depart' => ['Lieu de départ', 'text', 'Ex. Cocody Riviera', true],
                'arrivee' => ['Lieu d\'arrivée', 'text', 'Ex. Plateau', true],
                'horaire' => ['Date / heure de départ', 'text', 'Ex. Tous les jours à 07:30'],
                'places' => ['Places disponibles (4 maximum)', 'select', ['1', '2', '3', '4'], true],
                'voiture' => ['Voiture (marque, modèle)', 'text', 'Ex. Toyota Corolla'],
                'clim' => ['Climatisation', 'yesno', $yn],
                'bagages' => ['Bagages acceptés', 'yesno', $yn],
            ],
        ],
        'location_car' => [
            'title_ph' => 'Ex. Minibus 18 places climatisé avec chauffeur', 'price_label' => 'Tarif (F CFA)', 'units' => ['jour', 'trajet'],
            'fields' => [
                'type' => ['Type', 'select', ['Minibus', 'Car 30 places', 'Car 50+ places', 'Car VIP'], true],
                'places' => ['Nombre de places', 'number', '18', true],
                'clim' => ['Climatisation', 'yesno', $yn],
                'chauffeur' => ['Chauffeur inclus', 'yesno', $yn],
                'carburant' => ['Carburant inclus', 'yesno', $yn],
                'usage' => ['Utilisations acceptées', 'multi', ['Mariage', 'Excursion / voyage', 'Sortie scolaire', 'Événement d\'entreprise', 'Transfert aéroport']],
                $zones[0] => [' Destinations / zones couvertes', 'text', 'Ex. Abidjan et intérieur du pays'],
            ],
        ],
        'location_vehicule' => [
            'title_ph' => 'Ex. Toyota Prado 4x4 — location à la journée', 'price_label' => 'Tarif par jour (F CFA)', 'units' => ['jour'],
            'fields' => [
                'modele' => ['Marque & modèle', 'text', 'Ex. Toyota Prado', true],
                'categorie' => ['Catégorie', 'select', array_column(vehicle_catalog(), 1), true],
                'annee' => ['Année', 'number', '2020'],
                'boite' => ['Boîte de vitesses', 'select', ['Manuelle', 'Automatique']],
                'carburant' => ['Carburant', 'select', ['Essence', 'Diesel', 'Hybride']],
                'places' => ['Nombre de places', 'number', '5'],
                'clim' => ['Climatisation', 'yesno', $yn],
                'chauffeur' => ['Chauffeur disponible en option', 'yesno', $yn],
                'caution' => ['Caution demandée (F CFA)', 'number', '100000'],
                'km' => ['Kilométrage', 'select', ['Illimité', 'Limité (selon contrat)']],
            ],
        ],
        'chauffeur' => [
            'title_ph' => 'Ex. Chauffeur privé expérimenté, disponible 7j/7', 'price_label' => 'Tarif par jour (F CFA)', 'units' => ['jour'],
            'fields' => [
                'experience' => ['Années d\'expérience', 'number', '8', true],
                'boite' => ['Boîte maîtrisée', 'select', ['Manuelle', 'Automatique', 'Les deux']],
                'permis' => ['Catégorie de permis', 'text', 'Ex. B'],
                'langues' => ['Langues parlées', 'multi', ['Français', 'Anglais', 'Dioula', 'Baoulé', 'Bété', 'Autre']],
                'vehicule' => ['Avec son propre véhicule', 'yesno', $yn],
                'dispo' => ['Disponibilité', 'multi', ['Jour', 'Nuit', 'Week-end', 'Semaine', 'Mois']],
                $zones[0] => array_slice($zones, 1),
            ],
        ],
        'location_camion' => [
            'title_ph' => 'Ex. Camion plateau 10 tonnes avec manutention', 'price_label' => 'Tarif (F CFA)', 'units' => ['jour', 'trajet'],
            'fields' => [
                'type' => ['Type de camion', 'select', ['Fourgon', 'Plateau', 'Benne', 'Frigorifique', 'Porte-char / semi-remorque'], true],
                'tonnage' => ['Tonnage (tonnes)', 'number', '10', true],
                'volume' => ['Volume (m³)', 'number', '30'],
                'chauffeur' => ['Chauffeur inclus', 'yesno', $yn],
                'manutention' => ['Manutention (porteurs)', 'yesno', $yn],
                'carburant' => ['Carburant inclus', 'yesno', $yn],
                $zones[0] => [' Zones couvertes', 'text', 'Ex. Abidjan et intérieur du pays'],
            ],
        ],
    ];
    return $S[$universe] ?? ['title_ph' => 'Ex. Mon service', 'price_label' => 'Prix indicatif (F CFA)', 'units' => ['séance', 'heure', 'jour', 'pièce', 'forfait', 'nuit', 'trajet', 'personne'], 'fields' => []];
}

/** Nettoie les valeurs envoyées pour une annonce selon le schéma de l'activité. Retourne [attrs, erreur|null]. */
function listing_collect(string $universe, array $post): array
{
    $out = [];
    foreach (listing_schema($universe)['fields'] as $k => $f) {
        [$label, $type] = [$f[0], $f[1]];
        $raw = $post[$k] ?? null;
        $req = !empty($f[3]);
        if ($type === 'multi') {
            $vals = array_values(array_intersect((array) $raw, $f[2]));
            if ($vals) $out[$k] = $vals;
            continue;
        }
        $v = is_array($raw) ? '' : trim((string) $raw);
        if ($type === 'select' || $type === 'yesno') {
            $opts = $f[2];
            if ($v !== '' && !in_array($v, $opts, true)) $v = '';
        } elseif ($type === 'number') {
            $v = preg_replace('/\D/', '', $v);
            $v = $v === '' ? '' : (string) min((int) $v, 100000000);
        } elseif ($type === 'date') {
            $v = preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : '';
        } else {
            $v = mb_substr($v, 0, 120);
        }
        if ($v === '' && $req) return [[], $label . ' : champ obligatoire.'];
        if ($v !== '') $out[$k] = $v;
    }
    if ($universe === 'covoiturage' && (int) ($out['places'] ?? 0) > 4) return [[], 'Covoiturage : 4 places maximum.'];
    return [$out, null];
}

/** Lignes « Libellé : valeur » d'une annonce, pour l'affichage. */
function listing_lines(string $universe, ?string $json): array
{
    $a = json_decode((string) $json, true) ?: [];
    $lines = [];
    foreach (listing_schema($universe)['fields'] as $k => $f) {
        if (!isset($a[$k]) || $a[$k] === '' || $a[$k] === []) continue;
        $v = is_array($a[$k]) ? implode(', ', $a[$k]) : $a[$k];
        if ($f[1] === 'date') $v = date('d/m/Y', strtotime($v));
        $lines[] = [preg_replace('/^[^\p{L}\p{N}]+/u', '', $f[0]), $v];
    }
    return $lines;
}


/** Formules proposées pour le maquillage à domicile (prix en FCFA ; per_person = prix par personne ; devis = sur devis). */
function maquillage_formules(): array
{
    return [
        'formule_mariee' => ['title' => 'Formule Mariée', 'desc' => 'Coiffure et maquillage et retouches incluses', 'price' => 150000, 'per_person' => false, 'icon' => 'bride'],
        'mariee' => ['title' => 'Maquillage de la mariée', 'desc' => 'Pour la mariée – prestation individuelle.', 'price' => 50000, 'per_person' => false, 'icon' => 'crown'],
        'invitees' => ['title' => 'Mariage (invités, famille, proches…)', 'desc' => 'Pour les proches et le cortège.', 'price' => 15000, 'per_person' => true, 'icon' => 'group'],
        'evenementiel' => ['title' => 'Maquillage Événementiel', 'desc' => 'Soirée, festival, anniversaire, etc.', 'price' => 15000, 'per_person' => true, 'icon' => 'glass'],
        'jour_nude' => ['title' => 'Maquillage de Jour', 'desc' => 'Maquillage naturel et discret.', 'price' => 10000, 'per_person' => true, 'icon' => 'sun'],
        'sfx' => ['title' => 'Effets spéciaux / Artistique', 'desc' => 'Maquillage créatif (shooting, scène, etc.).', 'price' => 0, 'per_person' => false, 'icon' => 'sparkle', 'devis' => true],
    ];
}


/** Ménage à domicile : formules selon le logement (prix en FCFA). */
function menage_formules(): array
{
    return [
        'studio' => ['title' => 'Studio', 'price' => 5000, 'popular' => false],
        '2p' => ['title' => '2 pièces', 'price' => 7500, 'popular' => true],
        '3p' => ['title' => '3 pièces', 'price' => 10000, 'popular' => false],
        '4p' => ['title' => '4 pièces', 'price' => 12500, 'popular' => false],
        '5p' => ['title' => '5 pièces', 'price' => 15000, 'popular' => false],
    ];
}

/** Pressing & repassage : forfaits (prix en FCFA). */
function pressing_forfaits(): array
{
    return [
        'essentiel' => ['title' => 'Essentiel', 'sub' => 'Maximum 5 vêtements (lavés et repassés)', 'price' => 4500, 'color' => 'green', 'icon' => 'stack', 'popular' => false],
        'confort' => ['title' => 'Confort', 'sub' => 'Maximum 10 vêtements (lavés et repassés)', 'price' => 8500, 'color' => 'pink', 'icon' => 'shirt', 'popular' => true],
        'famille' => ['title' => 'Famille', 'sub' => 'Maximum 18 vêtements (lavés et repassés)', 'price' => 16500, 'color' => 'blue', 'icon' => 'basket', 'popular' => false],
    ];
}

/** Coiffure à domicile : prestations proposées et prix (FCFA). */
function coiffure_options(): array
{
    return [
        'Pose de perruque (avec ou sans colle)' => 10000,
        'Nattes tous modèles' => 10000,
        'Tresses tous modèles' => 15000,
    ];
}

/** Onglerie à domicile : prestations (libellé => détails, prix en FCFA). */
function onglerie_options(): array
{
    return [
        'Pose d’ongles — Avec dépose' => ['title' => 'Pose d’ongles', 'desc' => 'Capsules, gel ou acrygel', 'tag' => 'Avec dépose', 'tagIcon' => 'trash', 'price' => 11000, 'color' => 'pink', 'icon' => 'nails'],
        'Pose d’ongles — Sans dépose' => ['title' => 'Pose d’ongles', 'desc' => 'Capsules, gel ou acrygel', 'tag' => 'Sans dépose', 'tagIcon' => 'minus', 'price' => 10000, 'color' => 'purple', 'icon' => 'nails'],
        'Pédicure — Avec nettoyage' => ['title' => 'Pédicure', 'desc' => 'Soin des pieds', 'tag' => 'Avec nettoyage', 'tagIcon' => 'sparkle', 'price' => 6000, 'color' => 'green', 'icon' => 'foot'],
        'Pédicure — Sans nettoyage' => ['title' => 'Pédicure', 'desc' => 'Soin des pieds', 'tag' => 'Sans nettoyage', 'tagIcon' => 'minus', 'price' => 5000, 'color' => 'blue', 'icon' => 'foot'],
    ];
}

/** Prestations proposées pour la coiffure et l'onglerie à domicile (groupes => choix). */
function beaute_prestations(string $uk): array
{
    $all = [
        'coiffeuse' => [
            'Forfait 1 — Tissage ou perruque' => ['Tissage', 'Pose de perruque'],
            'Forfait 2 — Nattes, tresses ou chignon' => [
                'Knotless Braids (tresses sans nœuds)',
                'Boho Braids / Goddess Braids',
                'Fulani Braids',
                'Cornrows artistiques et graphiques (tresses plaquées avec traçage)',
                'Wash and Go',
                'Twists / Vanilles sur cheveux naturels',
                'Puff (chignon bouffant)',
                'Bantu Knots',
                'Autres coiffures',
            ],
        ],
        'onglerie' => [
            'Option 1 — Beauté de l’ongle naturel' => [
                'Manucure et entretien de l’ongle naturel',
                'Pose de vernis classique',
                'Pose de vernis semi-permanent',
            ],
            'Option 2 — Pose et stylisme ongulaire' => [
                'Pose de capsules',
                'Gel et acrygel',
                'Gainage de l’ongle naturel',
                'Remplissage',
                'Extensions et rallongement',
                'Nail art et décorations',
                'Dépose de faux ongles ou de gel',
            ],
        ],
    ];
    return $all[$uk] ?? [];
}


/** Bouton « Supprimer » des listes de l'admin : affiché uniquement au Super Administrateur. */
function del_btn(string $type, int $id, string $what = 'cet élément', array $extra = []): string
{
    if (!is_super()) return '';
    $back = $_SERVER['REQUEST_URI'] ?? '/admin';
    return '<form method="post" action="/admin/supprimer" class="del-form" data-stepup data-del-what="' . e($what) . '">'
        . csrf_field() . '<input type="hidden" name="type" value="' . e($type) . '"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="back" value="' . e($back) . '">' . implode('', array_map(fn($k, $v) => '<input type="hidden" name="' . e((string) $k) . '" value="' . e((string) $v) . '">', array_keys($extra), $extra))
        . '<button class="btn btn-danger btn-xs del-btn del-ico" title="Supprimer" aria-label="Supprimer"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16M10 11v6M14 11v6M5 7l1 13h12l1-13M9 7V4h6v3"/></svg></button></form>';
}

/** Condition SQL : une candidature non validée n'apparaît ni dans Prestataires/KYC ni dans les compteurs (elle reste dans Candidatures). */
function prov_listed_sql(string $a = ''): string
{
    $p = $a === '' ? '' : $a . '.';
    return " AND (COALESCE({$p}source, '') <> 'candidature' OR {$p}kyc_status = 'verified')";
}


/** Un dossier de prestataire n'est transmis à l'équipe qu'une fois l'empreinte (passkey) enregistrée. */
/** Téléphone ou tablette (l'empreinte n'est proposée que là ; sur ordinateur : mot de passe uniquement). */
function is_mobile_ua(): bool
{
    return (bool) preg_match('/Android|iPhone|iPad|iPod|Mobile|Windows Phone/i', (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
}

function provider_has_passkey(array $u): bool
{
    return (int) val('SELECT COUNT(*) FROM passkeys WHERE user_id = ?', [$u['id']]) > 0;
}

function provider_promote_pending(array $u): int
{
    if (empty($u['phone']) || (is_mobile_ua() && !provider_has_passkey($u))) return 0;
    $n = (int) val("SELECT COUNT(*) FROM providers WHERE phone = ? AND kyc_status = 'incomplete'", [$u['phone']]);
    if ($n) q("UPDATE providers SET kyc_status = 'pending' WHERE phone = ? AND kyc_status = 'incomplete'", [$u['phone']]);
    return $n;
}


/** Services pas encore ouverts au public (page « Bientôt disponible »). Réglage « soon_universes » modifiable, administrateurs exceptés. */
function universe_soon(string $k): bool
{
    static $list = null;
    if ($list === null) $list = array_filter(array_map('trim', explode(',', (string) setting('soon_universes', 'cars,covoiturage,location_car,location_camion'))));
    return in_array($k, $list, true);
}

function universe_closed(string $k): bool
{
    return universe_soon($k) && !is_admin();
}

/**
 * Catalogue des véhicules de location : clé => [libellé prestataire, libellé client, modèles].
 * Sert à l'inscription des loueurs (véhicules proposés) et au formulaire client (type + modèle).
 */
function vehicle_catalog(): array
{
    return [
        'suv' => ['SUV / 4x4', 'SUV / 4x4', ['Toyota Land Cruiser', 'Toyota Prado', 'Range Rover', 'Mercedes-Benz GLE', 'BMW X5 / X6', 'Lexus RX / LX', 'Hyundai Santa Fe', 'Kia Sorento', 'Nissan Patrol', 'Jeep Grand Cherokee']],
        'berline' => ['Berlines / Limousines', 'Berline / Limousine', ['Toyota Camry', 'Toyota Corolla', 'Honda Accord', 'Hyundai Elantra', 'Kia K5 / Optima', 'Mercedes-Benz Classe C', 'BMW Série 3', 'Peugeot 508', 'Volkswagen Passat']],
        'citadine' => ['Citadines / Compactes', 'Citadine / Compact', ['Toyota Yaris', 'Toyota Vitz', 'Hyundai i10 / i20', 'Kia Picanto', 'Suzuki Swift', 'Renault Clio', 'Peugeot 208']],
        'monospace' => ['Monospaces / Familiales', 'Monospace / Familiale', ['Toyota Noah', 'Toyota Voxy', 'Toyota Alphard', 'Hyundai Staria', 'Kia Carnival', 'Honda Odyssey']],
        'pickup' => ['Pick-up', 'Pick-up', ['Toyota Hilux', 'Ford Ranger', 'Mitsubishi L200', 'Nissan Navara', 'Isuzu D-Max']],
        'minibus' => ['Minibus / Utilitaires', 'Minibus / Utilitaire', ['Toyota Hiace (15 places)', 'Hyundai H1', 'Citroën Jumper', 'Renault Master']],
    ];
}

/** Véhicules d'un prestataire (inscription loueur) avec photos et papiers. */
function provider_vehicles(int $providerId): array
{
    try { return all('SELECT * FROM provider_vehicles WHERE provider_id = ? ORDER BY id', [$providerId]); } catch (Throwable $e) { return []; }
}


/** Adresse d'une prestation + liens cliquables : GPS partagé par le client si présent, sinon recherche sur l'adresse. */
function place_links(array $d, string $fallback = ''): array
{
    $text = trim((string) ($d['address'] ?? '') ?: ((string) ($d['pickup'] ?? '') ?: ((string) ($d['zone'] ?? '') ?: $fallback)));
    $lat = $lng = null;
    if (preg_match('/^\s*(-?\d{1,2}\.\d+)\s*,\s*(-?\d{1,3}\.\d+)\s*$/', (string) ($d['gps'] ?? ''), $m)) { $lat = $m[1]; $lng = $m[2]; }
    if ($lat !== null) {
        return ['text' => $text !== '' ? $text : 'Position partagée par le client',
            'maps' => 'https://www.google.com/maps/dir/?api=1&destination=' . $lat . ',' . $lng,
            'yango' => 'yandextaxi://route?end-lat=' . $lat . '&end-lon=' . $lng];
    }
    return ['text' => $text, 'maps' => $text !== '' ? 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($text . ', Abidjan, Côte d\'Ivoire') : '', 'yango' => ''];
}


function booking_detail_labels(): array
{
    $labels = ['from' => 'Départ', 'to' => 'Arrivée', 'km' => 'Distance (km)', 'minutes' => 'Durée (min)', 'vehicle' => 'Véhicule', 'driver' => 'Chauffeur', 'offer' => 'Formule', 'formule' => 'Type de maquillage', 'prestation' => 'Prestation', 'personnes' => 'Nombre de personnes', 'qty' => 'Quantité', 'zone' => 'Quartier', 'time' => 'Heure', 'address' => 'Adresse', 'provider' => 'Prestataire', 'type' => 'Type', 'recipient' => 'Destinataire', 'recipient_phone' => 'Tél. destinataire', 'note' => 'Instructions', 'rider' => 'Coursier', 'company' => 'Compagnie', 'class' => 'Classe', 'station' => 'Gare', 'duration' => 'Durée', 'passengers' => 'Passagers', 'passenger_name' => 'Passager', 'seats' => 'Sièges', 'property' => 'Logement', 'checkin' => 'Arrivée', 'checkout' => 'Départ', 'nights' => 'Nuits', 'guests' => 'Voyageurs', 'commune' => 'Commune', 'movein' => 'Entrée dans les lieux', 'quartier' => 'Quartier'];
    $labels += ['passenger_names'=>'Noms des passagers','gearbox'=>'Boîte de vitesse','pickup'=>'Prise en charge','gps'=>'Position GPS','start'=>'Début','end'=>'Retour','days'=>'Jours facturés','vehicle_type'=>'Type de véhicule','driver_option'=>'Chauffeur','from_place'=>'Lieu de départ','destination'=>'Destination','seats'=>'Places','motif'=>'Motif','arrival'=>'Arrivée du chauffeur','duration'=>'Durée','load'=>'Adresse de chargement','deliver'=>'Adresse de livraison','when'=>'Date et heure','handling'=>'Manutention','truck_type'=>'Type de camion'];
    return $labels;
}
