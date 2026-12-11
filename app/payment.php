<?php
/**
 * Passerelle de paiement Mobile Money.
 *
 * PAYMENT_MODE=manuel     → le client envoie lui-même l'argent sur votre numéro Mobile Money
 *   (Wave, Orange Money, MTN MoMo, Moov), puis un administrateur valide la réception
 *   dans le back-office (bouton « Marquer payé »). Aucune API externe requise.
 * PAYMENT_MODE=simulation → simulateur intégré (tests, démonstrations, aucun argent réel)
 * Aucune passerelle automatique n'est branchée pour le moment (PayDunya, CinetPay et SasPay ont été retirés ; SebPay
 * sera ajouté ici : payment_init / payment_verify / webhook / rapprochement).
 */

function payment_mode(): string
{
    $m = (string) env('PAYMENT_MODE', 'simulation');
    // Seuls modes connus : manuel et simulation. Toute autre valeur (ancienne passerelle retirée) = manuel.
    if (!in_array($m, ['manuel', 'simulation'], true)) return 'manuel';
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

/** Démarre un paiement et retourne l'URL vers laquelle rediriger le client. */
function payment_init(array $b, array $user): array
{
    if (payment_mode() === 'manuel') {
        return ['ok' => true, 'url' => '/paiement/manuel?ref=' . urlencode($b['ref'])];
    }
    return ['ok' => true, 'url' => '/paiement/simulateur?ref=' . urlencode($b['ref'])];
}

/** Vérifie auprès de la passerelle que la transaction est réellement payée. */
function payment_verify(array $b): bool
{
    // Aucune passerelle automatique pour le moment : un paiement n'est confirmé que par un administrateur (mode manuel).
    return false;
}

/**
 * Reversement au prestataire (Payout).
 * En simulation : marqué EFFECTUÉ. En production : marqué A_VIRER (traité depuis
 * Finances, ou branchez ici l'API de transfert de la future passerelle).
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
 * réellement reçues (à brancher avec la future passerelle). Retourne la liste des anomalies détectées.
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
    $checked = 0; // revérification auprès de la passerelle : à brancher avec SebPay
    $escrow = (int) val("SELECT COALESCE(SUM(total),0) FROM bookings WHERE status IN ('BLOQUE','EN_LITIGE')");
    setting_set('reconcile_last', now());
    setting_set('reconcile_result', json_encode(['anomalies' => $an, 'checked' => $checked, 'escrow' => $escrow], JSON_UNESCAPED_UNICODE));
    if ($an) security_event('rapprochement.anomalies', 'critical', count($an) . ' anomalie(s) : ' . $an[0]['ref'] . ' — ' . $an[0]['msg']);
    return ['anomalies' => $an, 'checked' => $checked, 'escrow' => $escrow];
}
