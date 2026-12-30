<?php
declare(strict_types=1);

/**
 * Automatisation du circuit financier, sans intervention manuelle :
 *  1. vérification des paiements en attente auprès de SasPay (rapprochement) ;
 *  2. suivi des versements en cours jusqu'à la confirmation SasPay ;
 *  3. déblocage automatique des fonds quand le client n'a pas validé dans le délai (réglage auto_release_hours, 0 = désactivé) :
 *     jamais s'il y a un litige ou une réclamation ouverte ;
 *  4. nouvel essai automatique des versements échoués (une fois, après 30 minutes).
 * Lancée au plus toutes les 5 minutes, après la réponse au visiteur, ou par l'adresse /cron/run (jeton CRON_TOKEN).
 */
function auto_run(bool $force = false): array
{
    $out = ['liberes' => 0, 'versements' => 0, 'relances' => 0, 'rapprochement' => 0];
    $last = (int) setting('auto_last', '0');
    if (!$force && time() - $last < 300) return $out;
    setting_set('auto_last', (string) time());

    try { $r = reconcile_run(true); $out['rapprochement'] = (int) ($r['checked'] ?? 0); } catch (Throwable $e) { error_log('auto reconcile: ' . $e->getMessage()); }
    try { $out['versements'] = payout_sync_pending(50); } catch (Throwable $e) { error_log('auto payouts: ' . $e->getMessage()); }

    $hours = (int) setting('auto_release_hours', '0');
    if ($hours > 0) {
        $limit = date('Y-m-d H:i:s', time() - $hours * 3600);
        $rows = all("SELECT b.* FROM bookings b WHERE b.status = 'BLOQUE' AND b.paid_at IS NOT NULL
                     AND COALESCE(substr(b.service_date, 1, 10) || ' 23:59:59', b.paid_at) <= ? AND b.paid_at <= ?
                     AND NOT EXISTS (SELECT 1 FROM conversations c WHERE c.booking_id = b.id AND c.kind IN ('reclamation','pro_signalement') AND c.status <> 'resolu')
                     ORDER BY b.id LIMIT 30", [$limit, $limit]);
        foreach ($rows as $b) {
            if (booking_release($b, 'automatique', 'Déblocage automatique : pas de validation du client ni de litige dans les ' . $hours . ' h suivant la prestation.')) {
                $out['liberes']++;
                audit('auto.deblocage', 'booking#' . $b['id'], ['ref' => $b['ref']]);
            }
        }
    }
    if (payout_auto_enabled()) {
        foreach (all("SELECT * FROM transactions WHERE type = 'REVERSEMENT' AND status = 'ECHEC' AND attempts < 2 AND created_at <= ? ORDER BY id LIMIT 10", [date('Y-m-d H:i:s', time() - 1800)]) as $t) {
            payout_retry($t); $out['relances']++;
        }
    }
    return $out;
}

/** Lancement discret après la réponse, au plus toutes les 5 minutes. */
/** Prévient le prestataire de tout versement passé à « EFFECTUE » (par Finance, l'admin ou SasPay) qui n'a pas encore été notifié. */
function payout_notify_sweep(): int
{
    $n = 0;
    foreach (all("SELECT t.* FROM transactions t WHERE t.type = 'REVERSEMENT' AND t.status = 'EFFECTUE' AND t.provider_id IS NOT NULL AND t.created_at > ?
                  AND NOT EXISTS (SELECT 1 FROM notifications n WHERE n.kind = 'versement' AND n.booking_id = t.booking_id) ORDER BY t.id LIMIT 20", [date('Y-m-d H:i:s', time() - 7 * 86400)]) as $t) {
        payout_notify($t); $n++;
    }
    return $n;
}

function auto_maybe(): void
{
    if (time() - (int) setting('notif_sweep_last', '0') >= 10) {
        setting_set('notif_sweep_last', (string) time());
        register_shutdown_function(function () { ignore_user_abort(true); try { payout_notify_sweep(); conv_welcome_sweep(); } catch (Throwable $e) { error_log('sweep: ' . $e->getMessage()); } });
    }
    if (time() - (int) setting('auto_last', '0') < 300) return;
    register_shutdown_function(function () {
        ignore_user_abort(true); @set_time_limit(120);
        try { auto_run(); } catch (Throwable $e) { error_log('auto: ' . $e->getMessage()); }
    });
}
