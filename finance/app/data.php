<?php
/** Lecture des données du site (base en lecture seule) et calculs financiers. */

const PAID = "('BLOQUE','VALIDE','EN_LITIGE')";
const GROUPS = [
    'Transport' => ['cars', 'location_car', 'location_vehicule', 'chauffeur', 'location_camion', 'covoiturage', 'transport'],
    'Service à la personne' => ['menage', 'pressing'],
    'Beauté' => ['coiffeuse', 'maquilleuse', 'onglerie', 'beaute'],
    'Immobilier' => ['immobilier'],
];
const STATUTS = [
    'EN_ATTENTE_PAIEMENT' => 'En attente de paiement', 'EN_ATTENTE_VALIDATION' => 'À valider', 'BLOQUE' => 'Payé (séquestre)', 'VALIDE' => 'Validé',
    'EN_LITIGE' => 'En litige', 'ANNULE' => 'Annulé', 'REMBOURSE' => 'Remboursé',
];
const TYPES = ['ENCAISSEMENT' => 'Encaissement', 'COMMISSION' => 'Commission', 'FRAIS_GESTION' => 'Frais de gestion', 'ABONNEMENT' => 'Abonnement', 'REVERSEMENT' => 'Reversement', 'REMBOURSEMENT' => 'Remboursement'];

function group_of(string $u): string
{
    foreach (GROUPS as $g => $l) if (in_array($u, $l, true)) return $g;
    return 'Autres services';
}

/** Période choisie : un mois (YYYY-MM). */
function period(): array
{
    $m = $_GET['m'] ?? '';
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m)) $m = date('Y-m');
    $from = $m . '-01 00:00:00';
    $to = date('Y-m-t', strtotime($m . '-01')) . ' 23:59:59';
    $mois = ['', 'janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
    return ['m' => $m, 'from' => $from, 'to' => $to, 'label' => ucfirst($mois[(int) substr($m, 5, 2)]) . ' ' . substr($m, 0, 4)];
}
function months_back(int $n, string $m): array
{
    $o = [];
    for ($i = $n - 1; $i >= 0; $i--) $o[] = date('Y-m', strtotime($m . '-01 -' . $i . ' month'));
    return $o;
}
function month_short(string $m): string { $t = ['', 'Janv.', 'Févr.', 'Mars', 'Avr.', 'Mai', 'Juin', 'Juil.', 'Août', 'Sept.', 'Oct.', 'Nov.', 'Déc.']; return $t[(int) substr($m, 5, 2)]; }

function garantie_of(?string $details): int
{
    $d = json_decode((string) $details, true);
    return is_array($d) ? (int) ($d['garantie_dommage_montant'] ?? 0) : 0;
}

/** Frais de gestion d'une réservation = frais de service payés par le client, hors Garantie Dommage. */
function frais_of(array $b): int
{
    return max(0, (int) ($b['service_fee'] ?? 0) - garantie_of($b['details'] ?? null));
}

function frais_month(string $m): int
{
    $rows = sall("SELECT service_fee, details FROM bookings WHERE status IN " . PAID . " AND paid_at LIKE ?", [$m . '%']);
    $t = 0; foreach ($rows as $r) $t += frais_of($r);
    return $t;
}

function kpis(array $per): array
{
    $r = [$per['from'], $per['to']];
    $paid = sall("SELECT universe, amount, total, commission, service_fee, details, provider_id, user_id FROM bookings WHERE status IN " . PAID . " AND paid_at BETWEEN ? AND ?", $r);
    $k = ['volume' => 0, 'commission' => 0, 'garantie' => 0, 'frais' => 0, 'clients' => [], 'prestataires' => [], 'groups' => [], 'n' => count($paid)];
    foreach (array_keys(GROUPS) as $g) $k['groups'][$g] = 0;
    $k['groups']['Autres services'] = 0;
    foreach ($paid as $b) {
        $k['volume'] += (int) $b['amount'];
        $k['commission'] += (int) $b['commission'];
        $k['garantie'] += garantie_of($b['details']);
        $k['frais'] += frais_of($b);
        $k['clients'][$b['user_id']] = 1;
        if ($b['provider_id']) $k['prestataires'][$b['provider_id']] = 1;
        $k['groups'][group_of((string) $b['universe'])] += (int) $b['amount'];
    }
    $k['clients'] = count($k['clients']); $k['prestataires'] = count($k['prestataires']);
    $k['refunds'] = (int) sval("SELECT COALESCE(SUM(amount),0) FROM transactions WHERE type = 'REMBOURSEMENT' AND created_at BETWEEN ? AND ?", $r);
    $k['realisees'] = (int) sval("SELECT COUNT(*) FROM bookings WHERE status = 'VALIDE' AND paid_at BETWEEN ? AND ?", $r);
    $den = (int) sval("SELECT COUNT(*) FROM bookings WHERE status IN ('BLOQUE','VALIDE','EN_LITIGE','ANNULE','REMBOURSE') AND created_at BETWEEN ? AND ?", $r);
    $num = (int) sval("SELECT COUNT(*) FROM bookings WHERE status = 'VALIDE' AND created_at BETWEEN ? AND ?", $r);
    $k['taux'] = $den > 0 ? round($num * 100 / $den) : null;
    return $k;
}

/** Volume (montant des prestations) par mois. */
function monthly_volume(array $months): array
{
    $out = [];
    foreach ($months as $m) $out[$m] = (int) sval("SELECT COALESCE(SUM(amount),0) FROM bookings WHERE status IN " . PAID . " AND paid_at LIKE ?", [$m . '%']);
    return $out;
}

function pager(int $total, int $per = 40): array
{
    $pages = max(1, (int) ceil($total / $per));
    $pg = max(1, min($pages, (int) ($_GET['p'] ?? 1)));
    return [$pg, $pages, ($pg - 1) * $per, $per];
}

function qs(array $over = []): string
{
    return '?' . http_build_query(array_filter(array_merge($_GET, $over), fn($v) => $v !== '' && $v !== null));
}
