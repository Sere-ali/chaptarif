<?php
/**
 * Passerelle de paiement Mobile Money.
 *
 * PAYMENT_MODE=manuel     → le client envoie lui-même l'argent sur votre numéro Mobile Money
 *   (Wave, Orange Money, MTN MoMo, Moov), puis un administrateur valide la réception
 *   dans le back-office (bouton « Marquer payé »). Aucune API externe requise.
 * PAYMENT_MODE=simulation → simulateur intégré (tests, démonstrations, aucun argent réel)
 * PAYMENT_MODE=saspay     → SasPay (page de paiement hébergée : Wave, Orange Money, MTN MoMo, Moov, carte)
 *   Variables : SASPAY_API_KEY (sk_test_… = essais, sk_live_… = argent réel), SASPAY_WEBHOOK_SECRET, APP_URL
 */

function payment_mode(): string
{
    $m = (string) env('PAYMENT_MODE', 'simulation');
    // Modes connus : manuel, simulation et saspay. Toute autre valeur (anciennes passerelles retirées) = manuel.
    if (!in_array($m, ['manuel', 'simulation', 'saspay'], true)) return 'manuel';
    // SasPay sans clé API : retour au paiement manuel plutôt qu'un paiement impossible.
    if ($m === 'saspay' && !env('SASPAY_API_KEY')) return 'manuel';
    // Exigence absolue : en production, jamais de paiement « simulé » validé par le navigateur.
    if ($m === 'simulation' && env('APP_ENV') === 'production') return 'manuel';
    return $m;
}

function payment_methods(): array
{
    $m = [
        'wave'   => ['Wave', '#1DC4FF', 'Paiement instantané via l\'app Wave'],
        'orange' => ['Orange Money', '#FF7900', 'Validation par code secret #144#'],
        'mtn'    => ['MTN MoMo', '#FFCB05', 'Validation sur votre téléphone MTN'],
        'moov'   => ['Moov Money', '#0066B3', 'Validation sur votre téléphone Moov'],
        'djamo'  => ['Djamo', '#1C1C5E', 'Paiement avec votre carte Djamo'],
        'carte'  => ['Carte bancaire', '#334155', 'Visa ou Mastercard, paiement sécurisé'],
    ];
    // Carte bancaire et Djamo masqués en attendant une passerelle de paiement.
    // Pour les réactiver : réglage « pay_carte_djamo » = 1 (ou retirer ce bloc).
    if (setting('pay_carte_djamo', '0') !== '1') unset($m['carte'], $m['djamo']);
    if (payment_mode() === 'manuel') unset($m['carte']);
    return $m;
}

/** Logo d'un moyen de paiement : fichier public/assets/img/pay/<clé>.(svg|png|webp|jpg) s'il existe, sinon null. */
function pay_logo(string $k): ?string
{
    foreach (['svg', 'png', 'webp', 'jpg'] as $ext) {
        if (is_file(ROOT . '/public/assets/img/pay/' . $k . '.' . $ext)) return '/assets/img/pay/' . $k . '.' . $ext;
    }
    return null;
}

/** Numéros de réception (mode manuel), configurables dans Admin › Paramètres. */
function payment_numbers(): array
{
    return [
        'wave'   => (string) setting('pay_wave_number', '0100354093'),
        'orange' => (string) setting('pay_orange_number', ''),
        'mtn'    => (string) setting('pay_mtn_number', ''),
        'moov'   => (string) setting('pay_moov_number', ''),
        'djamo'  => (string) setting('pay_djamo_number', ''),
    ];
}

// ---- SasPay (https://docs.saspay.me) --------------------------------------------------------
function saspay_call(string $method, string $path, ?array $payload = null, int $timeout = 20): array
{
    $ch = curl_init('https://api.saspay.me/api/v1/' . ltrim($path, '/'));
    $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . env('SASPAY_API_KEY'), 'Content-Type: application/json', 'Accept: application/json']];
    if ($payload !== null) $o[CURLOPT_POSTFIELDS] = json_encode($payload);
    curl_setopt_array($ch, $o);
    $raw = curl_exec($ch); curl_close($ch);
    $j = is_string($raw) ? json_decode($raw, true) : null;
    return is_array($j) ? $j : [];
}

/** Démarre un paiement et retourne l'URL vers laquelle rediriger le client. */
function payment_init(array $b, array $user): array
{
    if (payment_mode() === 'saspay') {
        // Le client doit revenir sur le domaine où il est connecté (chaptarif.com), pas sur l'adresse technique onrender.com.
        $base = (APP_URL && !str_contains((string) APP_URL, 'onrender.com')) ? APP_URL : ((IS_HTTPS ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost'));
        // SasPay exige un e-mail ; les clients ChapTarif s'inscrivent avec leur téléphone, d'où une adresse technique sans boîte de réception.
        $email = filter_var((string) ($user['email'] ?? ''), FILTER_VALIDATE_EMAIL) ?: 'client-' . (int) ($user['id'] ?? 0) . '@chaptarif.com';
        $res = saspay_call('POST', 'checkout-sessions/', [
            'amount' => number_format((int) $b['total'], 2, '.', ''), 'currency' => 'XOF',
            'description' => 'ChapTarif ' . $b['ref'],
            'customer_email' => $email, 'customer_name' => (string) (($user['name'] ?? '') ?: 'Client'),
            'return_url' => $base . '/paiement/retour?ref=' . urlencode($b['ref']),
        ]);
        $d = $res['data'] ?? [];
        if (!empty($res['success']) && !empty($d['id']) && !empty($d['checkout_url'])) {
            q('UPDATE bookings SET payment_ref = ? WHERE id = ?', [(string) $d['id'], $b['id']]);
            return ['ok' => true, 'url' => (string) $d['checkout_url']]; // le client choisit son moyen sur la page sécurisée SasPay
        }
        error_log('SasPay init error: ' . json_encode($res));
        return ['ok' => false, 'error' => 'La passerelle de paiement est indisponible. Réessayez dans un instant.'];
    }
    if (payment_mode() === 'manuel') {
        return ['ok' => true, 'url' => '/paiement/manuel?ref=' . urlencode($b['ref'])];
    }
    return ['ok' => true, 'url' => '/paiement/simulateur?ref=' . urlencode($b['ref'])];
}

/** Vérifie auprès de la passerelle que la transaction est réellement payée. */
function payment_verify(array $b): bool
{
    if (payment_mode() === 'saspay') {
        $id = (string) ($b['payment_ref'] ?? '');
        if ($id === '' || str_starts_with($id, 'EN_ATTENTE') || str_starts_with($id, 'SP-')) return false;
        $res = saspay_call('GET', 'checkout-sessions/' . rawurlencode($id) . '/status/');
        $d = $res['data'] ?? [];
        if (empty($res['success'])) { error_log('SasPay verify error: ' . json_encode($res)); return false; }
        // Résultat réel : session PAID (ancien libellé SUCCESS accepté) ou paiement SUCCESS.
        $st = strtoupper((string) ($d['status'] ?? ''));
        $tx = strtoupper((string) ($d['transaction_status'] ?? ''));
        $paid = in_array($st, ['PAID', 'SUCCESS', 'COMPLETED'], true) || $tx === 'SUCCESS';
        if (!$paid) { error_log('SasPay verify ' . $b['ref'] . ' : statut ' . ($st ?: '?') . '/' . ($tx ?: '?')); return false; }
        if (isset($d['currency']) && strtoupper((string) $d['currency']) !== 'XOF') {
            security_event('paiement.devise_incoherente', 'critical', $b['ref'] . ' : devise ' . $d['currency']);
            return false;
        }
        // Montant : on accepte si l'une des valeurs renvoyées couvre le total (le client peut payer des frais en plus ; seul le net doit couvrir le prix).
        $am = is_array($d['amounts'] ?? null) ? $d['amounts'] : [];
        $vals = [];
        foreach ([$am['requested'] ?? null, $am['net'] ?? null, $d['net_amount'] ?? null, $d['amount'] ?? null, $am['charged'] ?? null, $d['debited_amount'] ?? null] as $v) {
            if (is_numeric($v)) $vals[] = (float) $v;
        }
        if ($vals && max($vals) + 0.5 < (float) $b['total']) {
            security_event('paiement.montant_incoherent', 'critical', $b['ref'] . ' : payé ' . max($vals) . ' F au lieu de ' . (int) $b['total'] . ' F');
            return false;
        }
        return true;
    }
    // Mode manuel / simulation : un paiement n'est confirmé que par un administrateur.
    return false;
}

/**
 * Reversement au prestataire (Payout).
 * En simulation : marqué EFFECTUÉ. En production : marqué A_VIRER (traité depuis
 * Finances, ou branchez ici l'API de transfert SasPay).
 */
function payout_send(?array $provider, int $amount, string $ref): array
{
    if (payment_mode() === 'simulation') {
        return ['status' => 'EFFECTUE', 'reference' => 'SIM-PO-' . strtoupper(bin2hex(random_bytes(3)))];
    }
    return ['status' => 'A_VIRER', 'reference' => 'PO-' . $ref];
}

function payment_refund(array $b): array
{
    if (payment_mode() === 'simulation') {
        return ['status' => 'EFFECTUE', 'reference' => 'SIM-RF-' . strtoupper(bin2hex(random_bytes(3)))];
    }
    return ['status' => 'A_REMBOURSER', 'reference' => 'RF-' . $b['ref']];
}

function http_json(string $url, array $payload): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode($payload),
    ]);
    $r = curl_exec($ch);
    curl_close($ch);
    return json_decode((string) $r, true) ?: [];
}


/**
 * Rapprochement : compare les réservations, le grand livre et les sommes
 * réellement reçues (revérification auprès de SasPay). Retourne la liste des anomalies détectées.
 */
function reconcile_run(bool $checkGateway = true): array
{
    $an = [];
    $add = function (string $ref, string $msg) use (&$an) { $an[] = ['ref' => $ref, 'msg' => $msg]; };
    $paidSt = "('BLOQUE','VALIDE','EN_LITIGE','REMBOURSE')";
    // 1. Chaque réservation payée a exactement un encaissement du bon montant.
    foreach (all("SELECT b.id, b.ref, b.total, COUNT(t.id) AS n, COALESCE(SUM(t.amount),0) AS s FROM bookings b
                  LEFT JOIN transactions t ON t.booking_id = b.id AND t.type = 'ENCAISSEMENT'
                  WHERE b.status IN $paidSt GROUP BY b.id, b.ref, b.total") as $r) {
        if ((int) $r['n'] === 0) $add($r['ref'], 'Réservation payée sans encaissement au grand livre.');
        elseif ((int) $r['n'] > 1) $add($r['ref'], 'Encaissement enregistré ' . $r['n'] . ' fois (double paiement ?).');
        elseif ((int) $r['s'] !== (int) $r['total']) $add($r['ref'], 'Montant encaissé ' . $r['s'] . ' F ≠ montant de la réservation ' . $r['total'] . ' F.');
    }
    // 2. Aucun encaissement sur une réservation non payée.
    foreach (all("SELECT b.ref, b.status FROM transactions t JOIN bookings b ON b.id = t.booking_id
                  WHERE t.type = 'ENCAISSEMENT' AND b.status NOT IN $paidSt") as $r) {
        $add($r['ref'], 'Encaissement présent alors que la réservation est « ' . $r['status'] . ' ».');
    }
    // 3. Réservations validées : un seul reversement ; remboursées : un seul remboursement.
    foreach (all("SELECT b.ref, b.status, SUM(CASE WHEN t.type = 'REVERSEMENT' THEN 1 ELSE 0 END) AS rv, SUM(CASE WHEN t.type = 'REMBOURSEMENT' THEN 1 ELSE 0 END) AS rb
                  FROM bookings b LEFT JOIN transactions t ON t.booking_id = b.id WHERE b.status IN ('VALIDE','REMBOURSE') GROUP BY b.id, b.ref, b.status") as $r) {
        if ($r['status'] === 'VALIDE' && (int) $r['rv'] !== 1) $add($r['ref'], (int) $r['rv'] . ' reversement(s) au prestataire au lieu de 1.');
        if ($r['status'] === 'REMBOURSE' && (int) $r['rb'] !== 1) $add($r['ref'], (int) $r['rb'] . ' remboursement(s) au client au lieu de 1.');
        if ($r['status'] === 'REMBOURSE' && (int) $r['rv'] > 0) $add($r['ref'], 'Remboursé ET reversé au prestataire.');
    }
    $checked = 0;
    if ($checkGateway && payment_mode() === 'saspay') {
        foreach (all("SELECT * FROM bookings WHERE status IN $paidSt AND payment_ref LIKE 'SP-%' AND paid_at > ? ORDER BY id DESC LIMIT 100", [date('Y-m-d H:i:s', time() - 14 * 86400)]) as $b) {
            $id = substr((string) $b['payment_ref'], 3);
            if ($id === '') continue;
            $res = saspay_call('GET', 'checkout-sessions/' . rawurlencode($id) . '/status/');
            $checked++;
            $st = strtoupper((string) ($res['data']['status'] ?? ''));
            if ($st !== 'SUCCESS') $add($b['ref'], 'SasPay ne confirme pas ce paiement (statut : ' . ($st ?: 'inconnu') . ').');
        }
    }
    $escrow = (int) val("SELECT COALESCE(SUM(total),0) FROM bookings WHERE status IN ('BLOQUE','EN_LITIGE')");
    setting_set('reconcile_last', now());
    setting_set('reconcile_result', json_encode(['anomalies' => $an, 'checked' => $checked, 'escrow' => $escrow], JSON_UNESCAPED_UNICODE));
    if ($an) security_event('rapprochement.anomalies', 'critical', count($an) . ' anomalie(s) : ' . $an[0]['ref'] . ' — ' . $an[0]['msg']);
    return ['anomalies' => $an, 'checked' => $checked, 'escrow' => $escrow];
}
