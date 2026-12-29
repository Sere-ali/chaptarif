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
function saspay_call(string $method, string $path, ?array $payload = null, int $timeout = 20, array $extraHeaders = []): array
{
    $ch = curl_init(rtrim((string) env('SASPAY_API_BASE', 'https://api.saspay.me/api/v1'), '/') . '/' . ltrim($path, '/'));
    $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => array_merge(['Authorization: Bearer ' . env('SASPAY_API_KEY'), 'Content-Type: application/json', 'Accept: application/json'], $extraHeaders)];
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
 * Statuts d'un versement (transactions.status) :
 *   EN_COURS  : demandé à SasPay, en attente de la confirmation de SasPay
 *   EFFECTUE  : « Fonds versés », uniquement après confirmation SasPay (ou saisie manuelle par un administrateur)
 *   ECHEC     : refusé ou échoué, à retraiter (bouton « Relancer » dans Finances)
 *   A_VIRER   : à faire à la main (versement automatique désactivé, montant au-dessus du plafond, numéro manquant)
 * Retourne ['status', 'reference', 'note'].
 */
function payout_network(?array $provider): ?string
{
    return ['wave' => 'wave_ci', 'orange' => 'orange_ci', 'mtn' => 'mtn_ci', 'moov' => 'moov_ci'][strtolower((string) ($provider['payout_method'] ?? ''))] ?? null;
}

function payout_auto_enabled(): bool
{
    return payment_mode() === 'saspay' && setting('payout_auto', '0') === '1';
}

/** Statut d'un versement SasPay d'après sa réponse (verify ou initialize). */
function payout_status_from(array $res): array
{
    $d = is_array($res['data'] ?? null) ? $res['data'] : [];
    $st = strtoupper((string) ($d['status'] ?? ''));
    if (!empty($res['success']) && $st === 'SUCCESS') return ['EFFECTUE', ''];
    if (!empty($res['success']) && in_array($st, ['FAILED', 'CANCELLED', 'CANCELED', 'REJECTED', 'EXPIRED'], true)) return ['ECHEC', (string) ($d['failure_reason'] ?? $d['message'] ?? $st)];
    if (!empty($res['success'])) return ['EN_COURS', ''];
    return ['', ''];
}

function payout_send(?array $provider, int $amount, string $ref, int $attempt = 1): array
{
    if (payment_mode() === 'simulation') {
        return ['status' => 'EFFECTUE', 'reference' => 'SIM-PO-' . strtoupper(bin2hex(random_bytes(3))), 'note' => ''];
    }
    $manual = ['status' => 'A_VALIDER_GESTION', 'reference' => 'PO-' . $ref];
    if (!payout_auto_enabled()) return $manual + ['note' => 'Validation manuelle en 2 étapes (Gestion puis Finance), puis virement SasPay sous 24 h maximum.'];
    $max = (int) setting('payout_max', 30000);
    if ($max > 0 && $amount > $max) return $manual + ['note' => 'Au-dessus du plafond automatique de ' . $max . ' F : à valider à la main.'];
    $net = payout_network($provider);
    $msisdn = preg_replace('/\D+/', '', (string) ($provider['payout_number'] ?? ''));
    if ($msisdn !== '' && !str_starts_with($msisdn, '225')) $msisdn = '225' . ltrim($msisdn, '0');
    if (!$net || strlen($msisdn) < 11) return $manual + ['note' => 'Numéro ou moyen de versement du prestataire manquant : à compléter.'];
    if ($amount < 200) return $manual + ['note' => 'Montant inférieur au minimum SasPay (200 F) : à faire à la main.'];

    $key = 'ct-po-' . $ref . '-' . $attempt;
    $res = saspay_call('POST', 'payouts/initialize/', [
        'amount' => number_format($amount, 2, '.', ''), 'currency' => 'XOF', 'country' => 'CI',
        'method' => $net, 'recipient' => ['msisdn' => '+' . $msisdn],
        'customer' => ['email' => 'versements@chaptarif.com'], 'description' => 'ChapTarif ' . $ref,
    ], 25, ['Idempotency-Key: ' . $key]);
    $d = is_array($res['data'] ?? null) ? $res['data'] : [];
    if (!empty($res['success']) && !empty($d['id'])) {
        [$st, $why] = payout_status_from($res);
        return ['status' => $st ?: 'EN_COURS', 'reference' => (string) $d['id'], 'note' => $why];
    }
    if (!$res) { // pas de réponse (délai dépassé) : le versement a peut-être été pris en compte ; la même clé évite tout doublon au nouvel essai
        return ['status' => 'EN_COURS', 'reference' => '', 'note' => 'Pas de réponse de SasPay : nouvelle vérification automatique.'];
    }
    $msg = (string) ($res['error']['message'] ?? $res['error']['code'] ?? $res['message'] ?? '');
    if (!$msg && is_array($res['error'] ?? null)) $msg = json_encode($res['error'], JSON_UNESCAPED_UNICODE);
    error_log('SasPay payout error ' . $ref . ' : ' . json_encode($res, JSON_UNESCAPED_UNICODE));
    security_event('versement.echec', 'warn', $ref . ' : ' . mb_substr($msg ?: 'refusé', 0, 200));
    return ['status' => 'ECHEC', 'reference' => '', 'note' => 'SasPay : ' . mb_substr($msg ?: 'versement refusé', 0, 200)];
}

/**
 * Met à jour un versement « EN_COURS » d'après SasPay. Seul un statut SUCCESS confirmé par SasPay donne « Fonds versés ».
 * Retourne le statut après vérification.
 */
function payout_sync(array $t): string
{
    if ($t['type'] !== 'REVERSEMENT' || $t['status'] !== 'EN_COURS' || payment_mode() !== 'saspay') return (string) $t['status'];
    $id = (string) ($t['reference'] ?? '');
    if ($id === '' || str_starts_with($id, 'PO-')) { // jamais reçu de numéro : on rejoue avec la même clé (sans doublon possible)
        $b = one('SELECT * FROM bookings WHERE id = ?', [$t['booking_id']]);
        $prov = $b && $b['provider_id'] ? one('SELECT * FROM providers WHERE id = ?', [$b['provider_id']]) : null;
        if (!$b) return 'EN_COURS';
        $r = payout_send($prov, (int) $t['amount'], $b['ref'], max(1, (int) ($t['attempts'] ?? 0) + 1));
        $new = $r['status'];
    } else {
        $res = saspay_call('GET', 'payouts/' . rawurlencode($id) . '/verify/');
        [$new, $why] = payout_status_from($res);
        $r = ['status' => $new, 'reference' => $id, 'note' => $why];
        if ($new === '') return 'EN_COURS';
    }
    if ($new !== 'EN_COURS' || ($r['reference'] ?? '') !== (string) ($t['reference'] ?? '')) {
        q('UPDATE transactions SET status = ?, reference = ?, note = COALESCE(note,\'\') || ? WHERE id = ? AND status = \'EN_COURS\'',
            [$new, $r['reference'] ?: $t['reference'], ' · ' . now() . ' ' . ['EFFECTUE' => 'Fonds versés (confirmé par SasPay)', 'ECHEC' => 'Échec ' . ($r['note'] ?? ''), 'EN_COURS' => 'Versement en cours', 'A_VIRER' => 'À faire à la main ' . ($r['note'] ?? '')][$new] ?? $new, $t['id']]);
        if ($new === 'EFFECTUE') { audit('versement.confirme', 'REVERSEMENT #' . $t['id'], ['montant' => $t['amount']]); payout_notify($t); }
        if ($new === 'ECHEC') security_event('versement.echec', 'warn', 'Versement #' . $t['id'] . ' échoué chez SasPay');
    }
    return $new;
}

/** Prévient le prestataire qu'un versement est arrivé. */
function payout_notify(array $t): void
{
    try {
        $b = one('SELECT id, ref, title FROM bookings WHERE id = ?', [$t['booking_id']]);
        notify_user(provider_user_id((int) $t['provider_id']), 'versement', 'Versement effectué 💰', 'Montant : ' . number_format((int) $t['amount'], 0, ',', ' ') . ' F' . ($b ? "\n" . mb_substr((string) $b['title'], 0, 60) : ''), '/espace-prestataire?vue=revenus', $b ? (int) $b['id'] : null);
    } catch (Throwable $e) { error_log('push: ' . $e->getMessage()); }
}

/** Vérifie tous les versements en cours (appelé par les notifications SasPay, le rapprochement et la page Finances). */
function payout_sync_pending(int $limit = 20): int
{
    $n = 0;
    foreach (all("SELECT * FROM transactions WHERE type = 'REVERSEMENT' AND status = 'EN_COURS' ORDER BY id LIMIT " . (int) $limit) as $t) {
        if (payout_sync($t) !== 'EN_COURS') $n++;
    }
    return $n;
}

/** Relance un versement échoué ou à faire (jamais un versement déjà confirmé ni en cours). */
function payout_retry(array $t): string
{
    if ($t['type'] !== 'REVERSEMENT' || !in_array($t['status'], ['ECHEC', 'A_VIRER'], true)) return (string) $t['status'];
    $b = one('SELECT * FROM bookings WHERE id = ?', [$t['booking_id']]);
    if (!$b || $b['status'] !== 'VALIDE') return (string) $t['status'];
    $prov = $b['provider_id'] ? one('SELECT * FROM providers WHERE id = ?', [$b['provider_id']]) : null;
    $att = (int) ($t['attempts'] ?? 0) + 2; // l'essai initial utilise la clé n°1 : une relance prend toujours une nouvelle clé
    $r = payout_send($prov, (int) $t['amount'], $b['ref'], $att);
    q('UPDATE transactions SET status = ?, reference = ?, attempts = ?, note = COALESCE(note,\'\') || ? WHERE id = ? AND status IN (\'ECHEC\',\'A_VIRER\')',
        [$r['status'], $r['reference'] ?: $t['reference'], $att, ' · ' . now() . ' relance #' . $att . ($r['note'] ? ' : ' . $r['note'] : ''), $t['id']]);
    return $r['status'];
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
    if ($checkGateway) payout_sync_pending(50);
    if ($checkGateway && payment_mode() === 'saspay') {
        foreach (all("SELECT * FROM bookings WHERE status IN $paidSt AND payment_ref LIKE 'SP-%' AND paid_at > ? ORDER BY id DESC LIMIT 100", [date('Y-m-d H:i:s', time() - 14 * 86400)]) as $b) {
            $id = substr((string) $b['payment_ref'], 3);
            if ($id === '') continue;
            $res = saspay_call('GET', 'checkout-sessions/' . rawurlencode($id) . '/status/');
            $checked++;
            $st = strtoupper((string) ($res['data']['status'] ?? ''));
            if (!in_array($st, ['PAID', 'SUCCESS', 'COMPLETED'], true) && strtoupper((string) ($res['data']['transaction']['status'] ?? '')) !== 'SUCCESS') $add($b['ref'], 'SasPay ne confirme pas ce paiement (statut : ' . ($st ?: 'inconnu') . ').');
        }
    }
    $escrow = (int) val("SELECT COALESCE(SUM(total),0) FROM bookings WHERE status IN ('BLOQUE','EN_LITIGE')");
    setting_set('reconcile_last', now());
    setting_set('reconcile_result', json_encode(['anomalies' => $an, 'checked' => $checked, 'escrow' => $escrow], JSON_UNESCAPED_UNICODE));
    if ($an) security_event('rapprochement.anomalies', 'critical', count($an) . ' anomalie(s) : ' . $an[0]['ref'] . ' — ' . $an[0]['msg']);
    return ['anomalies' => $an, 'checked' => $checked, 'escrow' => $escrow];
}
