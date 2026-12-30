<?php
/**
 * Chat client par conversations (dossiers).
 * Chaque demande du client = une conversation avec un type, un numéro de dossier (REC-1234…),
 * un statut (En cours / En attente / Résolu) et, si besoin, la réservation concernée.
 * L'équipe ChapTarif répond depuis /admin/chat ; les anciennes conversations restent consultables.
 */

/** Types de demande : [libellé du choix, préfixe du dossier, icône, libellé court]. */
const CONV_KINDS = [
    'reservation'   => ['Une réservation', 'RES', '📅', 'Réservation'],
    'question'      => ['Une question générale', 'QST', '❓', 'Question'],
    'reclamation'   => ['Une réclamation', 'REC', '⚠️', 'Réclamation'],
    'modification'  => ['Modifier ma réservation', 'MOD', '✏️', 'Modification'],
    'remboursement' => ['Demander un remboursement', 'RMB', '💸', 'Remboursement'],
    'autre'         => ['Autre demande', 'DEM', '💬', 'Demande'],
    'assistance'    => ['Assistance ChapTarif', 'AST', '🛟', 'Assistance'],
    // Prestataires
    'pro_question'    => ['Une information', 'PQS', 'ℹ️', 'Information'],
    'pro_reservation' => ['Une prestation / réservation', 'PRS', '📅', 'Prestation'],
    'pro_signalement' => ['Un signalement / problème', 'PSG', '⚠️', 'Signalement'],
    'pro_paiement'    => ['Paiement / mes gains', 'PPA', '💰', 'Paiement'],
    'pro_dossier'     => ['Mon dossier et mes documents', 'PDO', '📄', 'Dossier'],
    'pro_annonce'     => ['Mes annonces et mon profil', 'PAN', '📢', 'Annonce'],
    'pro_autre'       => ['Autre demande', 'PDM', '💬', 'Demande'],
];

/** Types de demande proposés : ceux du client, ou ceux du prestataire. */
function conv_kinds_for(bool $pro): array
{
    // Les anciens types (modification, remboursement, paiement, dossier, annonce) restent lisibles mais ne sont plus proposés.
    $keys = $pro ? ['pro_reservation', 'pro_question', 'pro_signalement', 'pro_autre'] : ['reservation', 'question', 'reclamation', 'autre'];
    return array_intersect_key(CONV_KINDS, array_flip($keys)) ;
}

/** Types de demande qui portent sur une réservation / prestation précise. */
function conv_needs_booking(string $kind): bool { return in_array($kind, ['reservation', 'pro_reservation'], true); }

/** Réservations proposées pour une nouvelle demande, avec le nom du client (côté prestataire). */
function conv_pick_bookings(array $me, bool $pro): array
{
    return $pro
        ? all("SELECT b.id, b.ref, b.universe, b.title, b.details, b.service_date, b.status, b.provider_id, u.name AS cname FROM bookings b JOIN providers p ON p.id = b.provider_id LEFT JOIN users u ON u.id = b.user_id WHERE p.phone = ? AND b.paid_at IS NOT NULL AND b.status <> 'ANNULE' ORDER BY b.id DESC LIMIT 30", [$me['phone'] ?? ''])
        : all("SELECT b.id, b.ref, b.universe, b.title, b.details, b.service_date, b.status, b.provider_id, NULL AS cname FROM bookings b WHERE b.user_id = ? AND b.status <> 'ANNULE' ORDER BY b.id DESC LIMIT 30", [$me['id']]);
}

/**
 * Crée la demande complète depuis le formulaire (objet, réservation, message) : le client / le prestataire concerné est
 * retrouvé automatiquement à partir de la réservation. Retourne [id de conversation, erreur].
 */
function conv_create_from_form(array $me, bool $pro, array $in): array
{
    $uid = (int) $me['id'];
    $kind = (string) ($in['kind'] ?? '');
    if (!isset(conv_kinds_for($pro)[$kind])) return [0, 'Choisissez ce que concerne votre demande.'];
    $body = trim(mb_substr((string) ($in['body'] ?? ''), 0, 500));
    if ($body === '') return [0, 'Écrivez votre message.'];
    if ((int) val('SELECT COUNT(*) FROM conversations WHERE user_id = ? AND created_at > ?', [$uid, date('Y-m-d H:i:s', time() - 3600)]) >= 10) return [0, 'Trop de demandes en peu de temps : patientez un moment.'];
    $bid = (int) ($in['booking'] ?? 0); $b = null; $about = null;
    if ($bid) {
        $b = $pro
            ? one('SELECT b.id, b.ref, b.title, b.provider_id, u.name AS cname FROM bookings b JOIN providers p ON p.id = b.provider_id LEFT JOIN users u ON u.id = b.user_id WHERE b.id = ? AND p.phone = ?', [$bid, $me['phone'] ?? ''])
            : one('SELECT id, ref, title, provider_id FROM bookings WHERE id = ? AND user_id = ?', [$bid, $uid]);
        if (!$b) return [0, 'Réservation introuvable.'];
    } elseif (conv_needs_booking($kind) && conv_pick_bookings($me, $pro)) {
        return [0, $pro ? 'Choisissez la prestation concernée.' : 'Choisissez la réservation concernée.'];
    }
    if ($b) {
        if ($pro) $about = 'Pour le client ' . ($b['cname'] ?: 'client') . ' (réservation ' . $b['ref'] . ')';
        elseif ($b['provider_id'] && ($pn = val('SELECT name FROM providers WHERE id = ?', [$b['provider_id']]))) $about = 'Pour le prestataire ' . $pn . ' (réservation ' . $b['ref'] . ')';
    } elseif (!$pro && ($pv = (int) ($in['prestataire'] ?? 0)) && ($pn = val("SELECT name FROM providers WHERE id = ? AND active = 1 AND kyc_status = 'verified'", [$pv]))) {
        $about = 'Pour le prestataire ' . $pn;
    }
    $cid = conv_create($uid, $kind, $b ? (int) $b['id'] : null, $b ? null : conv_kind($kind)[3], $about);
    insert('chat_messages', ['user_id' => $uid, 'conversation_id' => $cid, 'sender' => 'user', 'body' => $body, 'about' => $about, 'read_by_user' => 1, 'read_by_admin' => 0, 'created_at' => now()]);
    $c = one('SELECT * FROM conversations WHERE id = ?', [$cid]);
    conv_schedule_welcome($cid); // le message automatique part 1 minute après celui du client
    conv_touch($cid, true);
    return [$cid, null];
}

/** Statuts : [libellé, couleur]. */
const CONV_STATUSES = [
    'en_cours'   => ['En cours', 'green'],
    'en_attente' => ['En attente', 'amber'],
    'resolu'     => ['Résolu', 'gray'],
];

function conv_kind(string $k): array { return CONV_KINDS[$k] ?? CONV_KINDS['autre']; }

function conv_badge(string $s): string
{
    [$l, $c] = CONV_STATUSES[$s] ?? CONV_STATUSES['en_cours'];
    return '<span class="cv-badge cv-' . $c . '">' . e($l) . '</span>';
}

/** Crée une conversation et lui attribue un numéro de dossier unique. */
function conv_create(int $userId, string $kind, ?int $bookingId, ?string $subject, ?string $about = null, ?string $at = null): int
{
    if (!isset(CONV_KINDS[$kind])) $kind = 'autre';
    $at = $at ?: now();
    $prefix = CONV_KINDS[$kind][1];
    $ref = null;
    for ($i = 0; $i < 20 && !$ref; $i++) {
        $try = $prefix . '-' . random_int($i < 10 ? 1000 : 10000, $i < 10 ? 9999 : 99999);
        if (!val('SELECT 1 FROM conversations WHERE ref = ?', [$try])) $ref = $try;
    }
    return (int) insert('conversations', ['user_id' => $userId, 'kind' => $kind, 'booking_id' => $bookingId, 'ref' => $ref ?: $prefix . '-' . time(),
        'status' => 'en_cours', 'subject' => $subject, 'about' => $about, 'created_at' => $at, 'updated_at' => $at, 'last_msg_at' => $at]);
}

/** Programme le message automatique 1 minute après le message du client. */
function conv_schedule_welcome(int $cid): void
{
    q('UPDATE conversations SET welcome_due = ? WHERE id = ?', [date('Y-m-d H:i:s', time() + 60), $cid]);
}

/** Envoie les messages automatiques arrivés à échéance (sauf si l'équipe a déjà répondu). */
function conv_welcome_sweep(?int $onlyCid = null): int
{
    $n = 0;
    $sql = "SELECT * FROM conversations WHERE welcome_due IS NOT NULL AND welcome_due <= ?" . ($onlyCid ? ' AND id = ' . (int) $onlyCid : '') . ' ORDER BY id LIMIT 30';
    foreach (all($sql, [now()]) as $c) {
        if (q('UPDATE conversations SET welcome_due = NULL WHERE id = ? AND welcome_due IS NOT NULL', [$c['id']])->rowCount() !== 1) continue; // déjà pris en charge
        if ((int) val("SELECT COUNT(*) FROM chat_messages WHERE conversation_id = ? AND sender = 'admin'", [$c['id']])) continue;
        insert('chat_messages', ['user_id' => $c['user_id'], 'conversation_id' => $c['id'], 'sender' => 'admin', 'body' => conv_welcome($c), 'read_by_user' => 0, 'read_by_admin' => 1, 'created_at' => now()]);
        conv_touch((int) $c['id'], false);
        $n++;
    }
    return $n;
}

/** Premier message automatique de ChapTarif, selon le type de demande. */
function conv_welcome(array $c): string
{
    $ref = $c['ref'];
    return match ($c['kind']) {
        'reclamation'   => "Bonjour,\nNous prenons en charge votre réclamation (dossier $ref). Notre équipe étudie votre demande et vous revient au plus vite avec une solution.\nDécrivez-nous le problème ci-dessous ; vous pouvez joindre des photos.",
        'modification'  => "Bonjour,\nNous avons bien reçu votre demande de modification (dossier $ref). Indiquez-nous ce que vous souhaitez changer : notre équipe vous répond au plus vite.",
        'remboursement' => "Bonjour,\nNous avons bien reçu votre demande de remboursement (dossier $ref). Expliquez-nous la raison ci-dessous : notre équipe l'étudie et vous revient au plus vite.",
        'question'      => "Bonjour,\nMerci pour votre message (dossier $ref). Posez votre question ci-dessous : notre équipe vous répond au plus vite.",
        default         => "Bonjour,\nMerci pour votre message (dossier $ref). Dites-nous comment nous pouvons vous aider : notre équipe vous répond au plus vite.",
    };
}

/** Titre affiché d'une conversation. */
function conv_title(array $c, ?array $b = null): string
{
    if ($b && !empty($b['title'])) return (string) $b['title'];
    if (!empty($c['subject'])) return (string) $c['subject'];
    return conv_kind($c['kind'])[3];
}

/** Petite image d'une conversation : l'univers de la réservation, sinon le logo ChapTarif. */
function conv_thumb(?array $b): string
{
    if ($b && !empty(($x = universe((string) ($b['universe'] ?? '')))['img'])) return '<img src="' . e(img($x['img'], 'w_120,h_120,c_fill,q_auto,f_auto')) . '" alt="" width="52" height="52" loading="lazy">';
    return '<img src="/assets/img/logo.svg" alt="" width="52" height="52" class="cv-logo">';
}

/** Réservations des conversations (une seule requête). */
function conv_bookings(array $convs): array
{
    $ids = array_values(array_unique(array_filter(array_map(fn($c) => (int) ($c['booking_id'] ?? 0), $convs))));
    if (!$ids) return [];
    $o = [];
    foreach (all('SELECT id, ref, universe, title, details, service_date, status, provider_id, user_id FROM bookings WHERE id IN (' . implode(',', $ids) . ')') as $b) $o[(int) $b['id']] = $b;
    return $o;
}

/** Statut de réservation tel que le client le comprend. */
function conv_booking_badge(string $s): string
{
    $m = ['EN_ATTENTE_PAIEMENT' => ['En attente de paiement', 'amber'], 'BLOQUE' => ['Confirmée', 'green'], 'VALIDE' => ['Terminée', 'gray'],
        'EN_LITIGE' => ['En litige', 'red'], 'REMBOURSE' => ['Remboursée', 'gray'], 'ANNULE' => ['Annulée', 'gray']];
    [$l, $c] = $m[$s] ?? [$s, 'gray'];
    return '<span class="cv-badge cv-' . $c . '">' . e($l) . '</span>';
}

/** Date + heure lisibles d'une réservation. */
function conv_booking_when(array $b): array
{
    $d = json_decode((string) ($b['details'] ?? ''), true) ?: [];
    $time = (string) ($d['time'] ?? $d['depart_time'] ?? '');
    if ($time === '' && preg_match('/\d{2}:\d{2}/', (string) $b['service_date'], $m) && $m[0] !== '00:00') $time = $m[0];
    $route = '';
    if (!empty($d['from']) && !empty($d['to'])) $route = $d['from'] . ' → ' . $d['to'];
    elseif (!empty($d['from_city']) && !empty($d['to_city'])) $route = $d['from_city'] . ' → ' . $d['to_city'];
    elseif (!empty($d['address'])) $route = (string) $d['address'];
    $isTrip = in_array($b['universe'] ?? '', ['cars', 'covoiturage'], true);
    return ['date' => $b['service_date'] ? fmt_date($b['service_date']) : '', 'time' => $time !== '' ? str_replace(':', 'h', $time) : '', 'time_label' => $isTrip ? 'Départ' : 'Heure', 'route' => $route];
}

/** Après un message : date du dernier message, et réouverture si le client écrit dans un dossier résolu. */
function conv_touch(int $cid, bool $fromClient): void
{
    if ($fromClient && ($cv = one('SELECT ref, status, user_id FROM conversations WHERE id = ?', [$cid])) && $cv['status'] === 'resolu') {
        insert('chat_messages', ['user_id' => (int) $cv['user_id'], 'conversation_id' => $cid, 'sender' => 'admin', 'body' => '↻ Demande rouverte · Dossier ' . $cv['ref'], 'read_by_user' => 1, 'read_by_admin' => 1, 'created_at' => now()]);
    }
    if ($fromClient) q("UPDATE conversations SET last_msg_at = ?, updated_at = ?, status = CASE WHEN status = 'resolu' THEN 'en_cours' ELSE status END WHERE id = ?", [now(), now(), $cid]);
    else q('UPDATE conversations SET last_msg_at = ?, updated_at = ? WHERE id = ?', [now(), now(), $cid]);
}

/** Message automatique dans le chat du prestataire quand son inscription est validée (une seule fois). */
function provider_validated_chat(array $p): void
{
    try {
        $uid = (int) val('SELECT id FROM users WHERE phone = ?', [(string) ($p['phone'] ?? '')]);
        if (!$uid) return;
        $subject = 'Inscription validée';
        if (val("SELECT 1 FROM conversations c WHERE c.user_id = ? AND c.kind = 'pro_dossier' AND c.subject = ?", [$uid, $subject])) return;
        $cid = conv_create($uid, 'pro_dossier', null, $subject);
        $body = "🎉 Bonne nouvelle !\n\nVotre demande d’inscription sur ChapTarif a été validée.\n\nVotre espace prestataire est désormais actif !\n\nVous pouvez maintenant recevoir des demandes de clients et commencer à développer votre activité sur la plateforme.\n\nMerci pour votre confiance et plein succès dans votre activité !\n\nL’équipe ChapTarif";
        insert('chat_messages', ['user_id' => $uid, 'conversation_id' => $cid, 'sender' => 'admin', 'body' => $body, 'read_by_user' => 0, 'read_by_admin' => 1, 'created_at' => now()]);
        conv_touch($cid, false);
    } catch (Throwable $e) { error_log('provider_validated_chat: ' . $e->getMessage()); }
}
