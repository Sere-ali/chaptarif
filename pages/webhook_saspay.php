<?php
/**
 * Notification serveur-à-serveur SasPay (webhook signé).
 * Signature : HMAC-SHA256 de « {timestamp}.{corps brut} » avec SASPAY_WEBHOOK_SECRET ; tolérance 5 minutes.
 * Le contenu de la notification n'est jamais cru sur parole : à chaque « transaction.success »,
 * on revérifie auprès de l'API SasPay chaque réservation en attente (session de paiement).
 */
if (!is_post()) { http_response_code(200); exit('OK'); }
$raw = (string) file_get_contents('php://input');
$ts = (string) ($_SERVER['HTTP_X_WEBHOOK_TIMESTAMP'] ?? '');
$sig = strtolower((string) ($_SERVER['HTTP_X_WEBHOOK_SIGNATURE'] ?? ''));
$secret = (string) env('SASPAY_WEBHOOK_SECRET', '');
$good = $secret !== '' && $sig !== '' && ctype_digit($ts) && abs(time() - (int) $ts) <= 300
    && hash_equals(hash_hmac('sha256', $ts . '.' . $raw, $secret), $sig);
if (!$good) {
    security_event('webhook.signature_invalide', 'warn', 'Notification SasPay rejetée (signature ou horodatage faux)');
    http_response_code(403);
    exit('Forbidden');
}
$ev = json_decode($raw, true);
if (is_array($ev) && ($ev['event'] ?? '') === 'transaction.success') {
    foreach (all("SELECT * FROM bookings WHERE status = 'EN_ATTENTE_PAIEMENT' AND payment_ref IS NOT NULL AND payment_ref <> '' AND created_at > ? ORDER BY id DESC LIMIT 50", [date('Y-m-d H:i:s', time() - 3 * 86400)]) as $b) {
        if (payment_verify($b)) {
            booking_mark_paid($b, 'SP-' . $b['payment_ref']);
            audit('paiement.webhook', $b['ref'], 'Paiement confirmé par SasPay');
        }
    }
}
// Toute notification valide (retrait réussi/échoué, règlement…) déclenche aussi la vérification des versements en cours.
payout_sync_pending(20);
http_response_code(200);
echo 'OK';
