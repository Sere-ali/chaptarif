<?php
declare(strict_types=1);

/**
 * Notifications « push » (Web Push, norme VAPID) : alerte sur le téléphone du prestataire, même application fermée,
 * sans SMS. Chaque alerte est aussi gardée dans le centre de notifications (table notifications).
 * Clé privée : variable d'environnement VAPID_PRIVATE_KEY (PEM encodé en base64). La clé publique en est déduite.
 */

function push_b64u(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }

function vapid_key()
{
    static $k = null;
    if ($k !== null) return $k ?: null;
    $raw = (string) env('VAPID_PRIVATE_KEY', '');
    $pem = $raw !== '' ? (str_contains($raw, 'BEGIN') ? $raw : (string) base64_decode($raw, true)) : '';
    $k = $pem !== '' ? (openssl_pkey_get_private($pem) ?: false) : false;
    return $k ?: null;
}

function push_enabled(): bool { return vapid_key() !== null; }

/** Clé publique VAPID (point non compressé, base64url) à donner au navigateur. */
function vapid_public(): string
{
    $k = vapid_key(); if (!$k) return '';
    $d = openssl_pkey_get_details($k)['ec'] ?? null; if (!$d) return '';
    return push_b64u("\x04" . str_pad($d['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['y'], 32, "\0", STR_PAD_LEFT));
}

function vapid_jwt(string $audience): string
{
    $h = push_b64u(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
    $c = push_b64u(json_encode(['aud' => $audience, 'exp' => time() + 12 * 3600, 'sub' => 'mailto:' . (string) (setting('support_email') ?: 'contact@chaptarif.com')]));
    openssl_sign("$h.$c", $der, vapid_key(), OPENSSL_ALGO_SHA256);
    // DER → signature brute r||s (64 octets) attendue par JWT ES256
    $o = 3; $lr = ord($der[$o]); $r = substr($der, $o + 1, $lr); $o += 1 + $lr + 1; $ls = ord($der[$o]); $s = substr($der, $o + 1, $ls);
    $r = str_pad(ltrim($r, "\0"), 32, "\0", STR_PAD_LEFT); $s = str_pad(ltrim($s, "\0"), 32, "\0", STR_PAD_LEFT);
    return "$h.$c." . push_b64u($r . $s);
}

/** Envoie un signal push (sans contenu : le téléphone vient lire l'alerte dans ChapTarif). Retourne le code HTTP (0 si échec réseau). */
function push_ping(string $endpoint): int
{
    if (!push_enabled() || !preg_match('#^(https://[^/]+)#', $endpoint, $m)) return 0;
    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => '', CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8,
        CURLOPT_HTTPHEADER => ['Authorization: vapid t=' . vapid_jwt($m[1]) . ', k=' . vapid_public(), 'TTL: 86400', 'Urgency: high', 'Content-Length: 0']]);
    curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return $code;
}

/** Enregistre l'alerte pour l'utilisateur et la pousse sur tous ses appareils. */
function notify_user(int $userId, string $kind, string $title, string $body, string $url = '', ?int $bookingId = null): int
{
    if ($userId <= 0) return 0;
    $id = (int) insert('notifications', ['user_id' => $userId, 'kind' => $kind, 'title' => mb_substr($title, 0, 120), 'body' => mb_substr($body, 0, 240),
        'url' => $url, 'booking_id' => $bookingId, 'created_at' => now()]);
    foreach (all('SELECT * FROM push_subscriptions WHERE user_id = ?', [$userId]) as $s) {
        $code = push_ping($s['endpoint']);
        if (in_array($code, [404, 410], true)) q('DELETE FROM push_subscriptions WHERE id = ?', [$s['id']]);
    }
    return $id;
}

/** L'utilisateur prestataire correspondant à une fiche (même numéro de téléphone). */
function provider_user_id(int $providerId): int
{
    return (int) val('SELECT u.id FROM users u JOIN providers p ON p.phone = u.phone WHERE p.id = ? ORDER BY u.id LIMIT 1', [$providerId]);
}

function push_devices(int $userId): int { return (int) val('SELECT COUNT(*) FROM push_subscriptions WHERE user_id = ?', [$userId]); }

function time_ago(string $dt): string
{
    $s = max(0, time() - (int) strtotime($dt));
    if ($s < 60) return 'À l’instant';
    if ($s < 3600) return 'Il y a ' . intdiv($s, 60) . ' min';
    if ($s < 86400) return 'Il y a ' . intdiv($s, 3600) . ' h';
    $d = intdiv($s, 86400); return $d === 1 ? 'Il y a 1 jour' : 'Il y a ' . $d . ' jours';
}
