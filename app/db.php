<?php
/**
 * Accès base de données : PostgreSQL (Render, via DATABASE_URL) ou SQLite (local).
 */

const SCHEMA_VERSION = 53; // 41 déjà appliquée en production : ne pas réutiliser
const PROPERTY_TYPES = ['Studio', '1 chambre salon', '2 chambres salon', '3 chambres salon', '4 chambres salon', 'Villa', 'Duplex'];

function db(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;

    $url = env('DATABASE_URL');
    if ($url) {
        $p = parse_url($url);
        $dsn = sprintf(
            'pgsql:host=%s;port=%d;dbname=%s;sslmode=%s',
            $p['host'],
            $p['port'] ?? 5432,
            ltrim($p['path'], '/'),
            env('DB_SSLMODE', 'prefer')
        );
        // Connexion persistante : réutilisée d'une page à l'autre (évite ~20-50 ms de connexion à chaque page).
        $pdo = new PDO($dsn, urldecode($p['user'] ?? ''), urldecode($p['pass'] ?? ''), [PDO::ATTR_PERSISTENT => env('DB_PERSISTENT', '1') === '1']);
        register_shutdown_function(function () use ($pdo) { try { if ($pdo->inTransaction()) $pdo->rollBack(); } catch (Throwable $e) {} });
    } else {
        $file = env('SQLITE_PATH', ROOT . '/storage/chaptarif.sqlite');
        if (!is_dir(dirname($file))) mkdir(dirname($file), 0775, true);
        $pdo = new PDO('sqlite:' . $file);
        $pdo->exec('PRAGMA foreign_keys = ON; PRAGMA journal_mode = WAL;');
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    return $pdo;
}

function db_driver(): string
{
    return db()->getAttribute(PDO::ATTR_DRIVER_NAME);
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    if (preg_match('/^\s*(?:INSERT\s+INTO|UPDATE|DELETE\s+FROM)\s+(\w+)/i', $sql, $m)
        && !in_array(strtolower($m[1]), ['login_attempts', 'otp_codes', 'audit_logs', 'translations', 'team_reads'], true) && $st->rowCount() > 0) {
        data_changed();
    }
    return $st;
}

/**
 * Mise à jour en direct : note qu'une donnée a changé. Le jeton (storage/.datav) est écrit
 * en fin de requête (après validation des transactions) ; les pages ouvertes l'interrogent
 * chaque seconde via /pulse.php et se rafraîchissent d'elles-mêmes.
 */
function data_changed(): void
{
    static $armed = false;
    if ($armed) return;
    $armed = true;
    register_shutdown_function(function () {
        @file_put_contents(ROOT . '/storage/.datav', sprintf('%.4f', microtime(true)), LOCK_EX);
    });
}

function data_version(): string
{
    return (string) (@file_get_contents(ROOT . '/storage/.datav') ?: '0');
}

function one(string $sql, array $params = []): ?array
{
    $r = q($sql, $params)->fetch();
    return $r ?: null;
}

function all(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

function val(string $sql, array $params = [])
{
    $r = q($sql, $params)->fetchColumn();
    return $r === false ? null : $r;
}

function insert(string $table, array $data): int
{
    // Numérotation automatique : C-0001 pour les clients, P-0001 pour les prestataires.
    try {
        if ($table === 'users' && ($data['role'] ?? 'client') === 'client' && empty($data['client_no'])) $data['client_no'] = (int) val('SELECT COALESCE(MAX(client_no), 0) FROM users') + 1;
        if ($table === 'providers' && empty($data['provider_no'])) $data['provider_no'] = (int) val('SELECT COALESCE(MAX(provider_no), 0) FROM providers') + 1;
    } catch (Throwable $e) { unset($data['client_no'], $data['provider_no']); } // colonnes pas encore créées
    $cols = array_keys($data);
    $sql = sprintf(
        'INSERT INTO %s (%s) VALUES (%s)',
        $table,
        implode(',', $cols),
        implode(',', array_map(fn($c) => ':' . $c, $cols))
    );
    if (db_driver() === 'pgsql') {
        return (int) q($sql . ' RETURNING id', $data)->fetchColumn();
    }
    q($sql, $data);
    return (int) db()->lastInsertId();
}

function update(string $table, int $id, array $data): void
{
    $set = implode(',', array_map(fn($c) => "$c = :$c", array_keys($data)));
    $data['__id'] = $id;
    q("UPDATE $table SET $set WHERE id = :__id", $data);
}

function tx(callable $fn)
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $r = $fn();
        $pdo->commit();
        return $r;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

// -----------------------------------------------------------------------------
// Migrations
// -----------------------------------------------------------------------------
function db_migrate(): void
{
    $pg = db_driver() === 'pgsql';
    $PK = $pg ? 'SERIAL PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $F  = 'DOUBLE PRECISION';

    try {
        $v = (int) val("SELECT value FROM settings WHERE key = 'schema_version'");
    } catch (Throwable $e) {
        $v = 0;
    }
    if ($v >= SCHEMA_VERSION) return;

    $stmts = [
        "CREATE TABLE IF NOT EXISTS settings (key TEXT PRIMARY KEY, value TEXT)",
        "CREATE TABLE IF NOT EXISTS users (
            id $PK, role TEXT NOT NULL DEFAULT 'client', name TEXT, phone TEXT UNIQUE, email TEXT UNIQUE,
            password_hash TEXT, must_change_password INTEGER NOT NULL DEFAULT 0, active INTEGER NOT NULL DEFAULT 1,
            created_at TEXT, last_login_at TEXT)",
        "CREATE TABLE IF NOT EXISTS otp_codes (
            id $PK, phone TEXT NOT NULL, code_hash TEXT NOT NULL, expires_at TEXT NOT NULL,
            attempts INTEGER NOT NULL DEFAULT 0, used INTEGER NOT NULL DEFAULT 0, created_at TEXT)",
        "CREATE TABLE IF NOT EXISTS login_attempts (id $PK, identifier TEXT, ip TEXT, created_at TEXT)",
        "CREATE TABLE IF NOT EXISTS zones (
            id $PK, name TEXT NOT NULL, commune TEXT NOT NULL, lat $F NOT NULL, lng $F NOT NULL,
            active INTEGER NOT NULL DEFAULT 1)",
        "CREATE TABLE IF NOT EXISTS providers (
            id $PK, universe TEXT NOT NULL, name TEXT NOT NULL, phone TEXT, email TEXT, commune TEXT,
            bio TEXT, photo_url TEXT, rating $F DEFAULT 0, missions INTEGER DEFAULT 0,
            kyc_status TEXT NOT NULL DEFAULT 'pending', cni_public_id TEXT, sponsored_until TEXT,
            payout_method TEXT, payout_number TEXT, vehicle TEXT, source TEXT DEFAULT 'admin',
            active INTEGER NOT NULL DEFAULT 1, created_at TEXT)",
        "CREATE TABLE IF NOT EXISTS offers (
            id $PK, universe TEXT NOT NULL, title TEXT NOT NULL, subtitle TEXT, price INTEGER NOT NULL,
            unit TEXT, popular INTEGER NOT NULL DEFAULT 0, active INTEGER NOT NULL DEFAULT 1, sort INTEGER NOT NULL DEFAULT 0)",
        "CREATE TABLE IF NOT EXISTS trips (
            id $PK, universe TEXT NOT NULL DEFAULT 'cars', provider_id INTEGER, company TEXT NOT NULL, class TEXT,
            from_city TEXT NOT NULL, to_city TEXT NOT NULL, from_detail TEXT, to_detail TEXT,
            depart_time TEXT NOT NULL, station TEXT, duration TEXT, price INTEGER NOT NULL,
            seats_total INTEGER NOT NULL DEFAULT 70, active INTEGER NOT NULL DEFAULT 1)",
        "CREATE TABLE IF NOT EXISTS properties (
            id $PK, title TEXT NOT NULL, commune TEXT, quartier TEXT, type TEXT, description TEXT,
            price_night INTEGER NOT NULL, price_week INTEGER, capacity INTEGER DEFAULT 2, amenities TEXT,
            images TEXT, owner_name TEXT, owner_phone TEXT, certified INTEGER NOT NULL DEFAULT 0,
            active INTEGER NOT NULL DEFAULT 1, created_at TEXT)",
        "CREATE TABLE IF NOT EXISTS bookings (
            id $PK, ref TEXT UNIQUE NOT NULL, user_id INTEGER, universe TEXT NOT NULL, item_type TEXT, item_id INTEGER,
            provider_id INTEGER, title TEXT, details TEXT, service_date TEXT,
            amount INTEGER NOT NULL DEFAULT 0, service_fee INTEGER NOT NULL DEFAULT 0, total INTEGER NOT NULL DEFAULT 0,
            commission INTEGER NOT NULL DEFAULT 0, provider_amount INTEGER NOT NULL DEFAULT 0,
            payment_method TEXT, payment_ref TEXT, status TEXT NOT NULL DEFAULT 'EN_ATTENTE_PAIEMENT',
            release_code TEXT, seat_no INTEGER, dispute_reason TEXT, admin_note TEXT,
            created_at TEXT, paid_at TEXT, validated_at TEXT, updated_at TEXT)",
        "CREATE TABLE IF NOT EXISTS transactions (
            id $PK, booking_id INTEGER, provider_id INTEGER, type TEXT NOT NULL, amount INTEGER NOT NULL,
            method TEXT, status TEXT, reference TEXT, note TEXT, created_at TEXT)",
        "CREATE TABLE IF NOT EXISTS notifications (
            id $PK, user_id INTEGER NOT NULL, kind TEXT NOT NULL, title TEXT NOT NULL, body TEXT, url TEXT, booking_id INTEGER, read_at TEXT, created_at TEXT)",
        "CREATE INDEX IF NOT EXISTS idx_notif_user ON notifications(user_id, id)",
        "CREATE TABLE IF NOT EXISTS push_subscriptions (
            id $PK, user_id INTEGER NOT NULL, endpoint TEXT NOT NULL, ua TEXT, created_at TEXT)",
        "CREATE INDEX IF NOT EXISTS idx_push_user ON push_subscriptions(user_id)",
        "CREATE TABLE IF NOT EXISTS provider_unavail (
            id $PK, provider_id INTEGER NOT NULL, date_from TEXT NOT NULL, date_to TEXT NOT NULL, note TEXT, created_at TEXT)",
        "CREATE TABLE IF NOT EXISTS subscriptions (
            id $PK, provider_id INTEGER NOT NULL, amount INTEGER NOT NULL, starts_at TEXT, ends_at TEXT,
            method TEXT, created_by INTEGER, created_at TEXT)",
        "CREATE TABLE IF NOT EXISTS audit_logs (
            id $PK, user_id INTEGER, user_label TEXT, action TEXT, target TEXT, details TEXT, ip TEXT, created_at TEXT)",
        "CREATE TABLE IF NOT EXISTS contact_messages (
            id $PK, name TEXT, phone TEXT, email TEXT, message TEXT, handled INTEGER NOT NULL DEFAULT 0, created_at TEXT)",
        "CREATE TABLE IF NOT EXISTS provider_vehicles (
            id $PK, provider_id INTEGER NOT NULL, service_id INTEGER, cat TEXT NOT NULL, model TEXT NOT NULL, price INTEGER NOT NULL DEFAULT 0,
            unit TEXT NOT NULL DEFAULT 'jour', photos TEXT, docs TEXT, created_at TEXT)",
        "CREATE INDEX IF NOT EXISTS idx_pveh_provider ON provider_vehicles(provider_id)",
        "CREATE TABLE IF NOT EXISTS tasks (
            id $PK, title TEXT NOT NULL, description TEXT, category TEXT NOT NULL DEFAULT 'general',
            priority TEXT NOT NULL DEFAULT 'normale', status TEXT NOT NULL DEFAULT 'a_faire',
            assigned_to INTEGER, assigned_by INTEGER, booking_ref TEXT, due_date TEXT,
            created_at TEXT, updated_at TEXT, completed_at TEXT)",
        "CREATE TABLE IF NOT EXISTS provider_services (
            id $PK, provider_id INTEGER NOT NULL, title TEXT NOT NULL, description TEXT,
            active INTEGER NOT NULL DEFAULT 1, sort INTEGER NOT NULL DEFAULT 0, created_at TEXT)",
        "CREATE INDEX IF NOT EXISTS idx_pservices_provider ON provider_services(provider_id)",
        "CREATE TABLE IF NOT EXISTS chat_messages (
            id $PK, user_id INTEGER NOT NULL, sender TEXT NOT NULL, admin_id INTEGER, body TEXT NOT NULL,
            read_by_user INTEGER NOT NULL DEFAULT 0, read_by_admin INTEGER NOT NULL DEFAULT 0, created_at TEXT)",
        "CREATE INDEX IF NOT EXISTS idx_chat_user ON chat_messages(user_id, id)",
        "CREATE TABLE IF NOT EXISTS conversations (
            id $PK, user_id INTEGER NOT NULL, kind TEXT NOT NULL DEFAULT 'question', booking_id INTEGER, ref TEXT UNIQUE,
            status TEXT NOT NULL DEFAULT 'en_cours', subject TEXT, about TEXT, created_at TEXT, updated_at TEXT, last_msg_at TEXT)",
        "CREATE INDEX IF NOT EXISTS idx_conv_user ON conversations(user_id, last_msg_at)",
        "CREATE TABLE IF NOT EXISTS team_messages (
            id $PK, user_id INTEGER NOT NULL, parent_id INTEGER, body TEXT NOT NULL DEFAULT '', mentions TEXT,
            att_url TEXT, att_type TEXT, att_name TEXT, created_at TEXT, deleted INTEGER NOT NULL DEFAULT 0)",
        "CREATE INDEX IF NOT EXISTS idx_team_parent ON team_messages(parent_id, id)",
        "CREATE TABLE IF NOT EXISTS passkeys (
            id $PK, user_id INTEGER NOT NULL, cred_id TEXT NOT NULL UNIQUE, public_key TEXT NOT NULL, sign_count INTEGER NOT NULL DEFAULT 0,
            label TEXT, created_at TEXT, last_used_at TEXT)",
        "CREATE INDEX IF NOT EXISTS idx_passkeys_user ON passkeys(user_id)",
        "CREATE TABLE IF NOT EXISTS team_reads (user_id INTEGER PRIMARY KEY, last_id INTEGER NOT NULL DEFAULT 0)",
        "CREATE TABLE IF NOT EXISTS translations (id $PK, hash TEXT NOT NULL, src TEXT, dst TEXT, body TEXT, created_at TEXT)",
        "CREATE UNIQUE INDEX IF NOT EXISTS uq_translation_hash ON translations(hash)",
        "CREATE TABLE IF NOT EXISTS msg_reactions (
            id $PK, kind TEXT NOT NULL, message_id INTEGER NOT NULL, user_id INTEGER NOT NULL, side TEXT NOT NULL DEFAULT 'admin',
            emoji TEXT NOT NULL, created_at TEXT)",
        "CREATE UNIQUE INDEX IF NOT EXISTS uq_msg_reaction ON msg_reactions(kind, message_id, user_id, side, emoji)",
        "CREATE TABLE IF NOT EXISTS visit_requests (
            id $PK, service_id INTEGER NOT NULL, provider_id INTEGER NOT NULL, user_id INTEGER NOT NULL,
            visit_date TEXT NOT NULL, visit_time TEXT NOT NULL, message TEXT,
            status TEXT NOT NULL DEFAULT 'nouvelle', created_at TEXT)",
        "CREATE INDEX IF NOT EXISTS idx_visit_provider ON visit_requests(provider_id, id)",
        "CREATE INDEX IF NOT EXISTS idx_bookings_user ON bookings(user_id)",
        "CREATE INDEX IF NOT EXISTS idx_bookings_status ON bookings(status)",
        "CREATE INDEX IF NOT EXISTS idx_providers_univ ON providers(universe)",
        "CREATE INDEX IF NOT EXISTS idx_tx_booking ON transactions(booking_id)",
        "CREATE INDEX IF NOT EXISTS idx_tasks_assigned ON tasks(assigned_to)",
        "CREATE INDEX IF NOT EXISTS idx_tasks_status ON tasks(status)",
        "CREATE TABLE IF NOT EXISTS discount_codes (
            id $PK, code TEXT NOT NULL UNIQUE, kind TEXT NOT NULL DEFAULT 'percent', value INTEGER NOT NULL,
            active INTEGER NOT NULL DEFAULT 1, expires_at TEXT, max_uses INTEGER, uses INTEGER NOT NULL DEFAULT 0, created_at TEXT)",
        "CREATE TABLE IF NOT EXISTS security_events (
            id $PK, kind TEXT NOT NULL, level TEXT NOT NULL DEFAULT 'info', user_id INTEGER, ip TEXT, detail TEXT,
            seen INTEGER NOT NULL DEFAULT 0, created_at TEXT)",
        "CREATE INDEX IF NOT EXISTS idx_secev_created ON security_events(created_at)",
        "CREATE TABLE IF NOT EXISTS login_devices (
            id $PK, user_id INTEGER NOT NULL, fp TEXT NOT NULL, label TEXT, ip TEXT, created_at TEXT, last_seen TEXT)",
        "CREATE INDEX IF NOT EXISTS idx_devices_user ON login_devices(user_id, fp)",
        "CREATE TABLE IF NOT EXISTS reviews (
            id $PK, booking_id INTEGER NOT NULL, direction TEXT NOT NULL, author_id INTEGER, provider_id INTEGER, client_id INTEGER,
            rating INTEGER NOT NULL, comment TEXT, tags TEXT, status TEXT NOT NULL DEFAULT 'pending', created_at TEXT, moderated_at TEXT)",
        "CREATE UNIQUE INDEX IF NOT EXISTS idx_reviews_bk ON reviews(booking_id, direction)",
        "CREATE INDEX IF NOT EXISTS idx_reviews_prov ON reviews(provider_id, direction, status)",
    ];
    foreach ($stmts as $s) db()->exec($s);

    // Colonnes ajoutées après la mise en production (idempotent : ignore si déjà présentes).
    foreach ([
        "ALTER TABLE users ADD COLUMN birthdate TEXT",
        "ALTER TABLE transactions ADD COLUMN attempts INTEGER NOT NULL DEFAULT 0",
        "ALTER TABLE conversations ADD COLUMN welcome_due TEXT",
        "ALTER TABLE bookings ADD COLUMN discount INTEGER NOT NULL DEFAULT 0",
        "ALTER TABLE bookings ADD COLUMN discount_code TEXT",
        "ALTER TABLE trips ADD COLUMN universe TEXT NOT NULL DEFAULT 'cars'",
        "ALTER TABLE trips ADD COLUMN provider_id INTEGER",
        "ALTER TABLE trips ADD COLUMN from_detail TEXT",
        "ALTER TABLE trips ADD COLUMN to_detail TEXT",
        "ALTER TABLE providers ADD COLUMN casier_public_id TEXT",
        "ALTER TABLE providers ADD COLUMN permis_public_id TEXT",
        "ALTER TABLE providers ADD COLUMN vehicule_public_id TEXT",
        "ALTER TABLE providers ADD COLUMN docs TEXT",
        "ALTER TABLE provider_services ADD COLUMN price INTEGER",
        "ALTER TABLE provider_services ADD COLUMN unit TEXT",
        "ALTER TABLE provider_services ADD COLUMN photo_url TEXT",
        "ALTER TABLE provider_services ADD COLUMN attrs TEXT",
        "ALTER TABLE provider_services ADD COLUMN status TEXT NOT NULL DEFAULT 'pending'",
        "ALTER TABLE provider_services ADD COLUMN reject_reason TEXT",
        "ALTER TABLE provider_services ADD COLUMN updated_at TEXT",
        "ALTER TABLE chat_messages ADD COLUMN att_url TEXT",
        "ALTER TABLE chat_messages ADD COLUMN att_type TEXT",
        "ALTER TABLE chat_messages ADD COLUMN att_name TEXT",
        "ALTER TABLE chat_messages ADD COLUMN reply_to INTEGER",
        "ALTER TABLE users ADD COLUMN totp_secret TEXT",
        "ALTER TABLE chat_messages ADD COLUMN about TEXT",
        "ALTER TABLE users ADD COLUMN client_no INTEGER",
        "ALTER TABLE providers ADD COLUMN provider_no INTEGER",
        "ALTER TABLE users ADD COLUMN totp_enabled INTEGER NOT NULL DEFAULT 0",
        "ALTER TABLE users ADD COLUMN totp_last INTEGER NOT NULL DEFAULT 0",
        "ALTER TABLE users ADD COLUMN totp_recovery TEXT",
        "ALTER TABLE team_messages ADD COLUMN reply_to INTEGER",
        "ALTER TABLE users ADD COLUMN admin_scope TEXT",
        "ALTER TABLE users ADD COLUMN commune TEXT",
        "ALTER TABLE users ADD COLUMN address TEXT",
        "ALTER TABLE chat_messages ADD COLUMN conversation_id INTEGER",
        "ALTER TABLE chat_messages ADD COLUMN in_thread INTEGER NOT NULL DEFAULT 0",
        "ALTER TABLE contact_messages ADD COLUMN reply TEXT",
        "ALTER TABLE contact_messages ADD COLUMN replied_at TEXT",
        "ALTER TABLE contact_messages ADD COLUMN replied_by INTEGER",
        "ALTER TABLE contact_messages ADD COLUMN mailed_at TEXT",
        "ALTER TABLE providers ADD COLUMN via TEXT",
        "CREATE INDEX IF NOT EXISTS idx_chat_conv ON chat_messages(conversation_id, id)",
    ] as $alter) {
        try { db()->exec($alter); } catch (Throwable $e) { /* colonne déjà existante */ }
    }

    if ($v === 0) db_seed();

    // v9 : nouvelles catégories « Location de véhicule » et « Louer un chauffeur » (formules en brouillon, à tarifer par l'admin).
    if ($v > 0 && $v < 9) {
        foreach (['commission_location_vehicule' => '15', 'commission_chauffeur' => '15'] as $k => $val) {
            if (val('SELECT 1 FROM settings WHERE key = ?', [$k]) === null) q('INSERT INTO settings (key, value) VALUES (?, ?)', [$k, $val]);
        }
        foreach ([
            ['location_vehicule', 'Citadine / berline', 'Voiture compacte, journée de 24h', 25000, 'jour', 1],
            ['location_vehicule', '4x4 / SUV', 'Véhicule tout-terrain, journée de 24h', 45000, 'jour', 0],
            ['location_vehicule', 'Minibus', 'Minibus sans chauffeur, journée de 24h', 60000, 'jour', 0],
            ['chauffeur', 'Chauffeur — demi-journée', 'Jusqu\'à 5 heures, avec votre véhicule', 8000, 'séance', 1],
            ['chauffeur', 'Chauffeur — journée', 'Jusqu\'à 10 heures, avec votre véhicule', 15000, 'jour', 0],
        ] as $i => [$u, $t, $sub, $pr, $un, $pop]) {
            if (!val('SELECT 1 FROM offers WHERE universe = ? AND title = ?', [$u, $t])) {
                insert('offers', ['universe' => $u, 'title' => $t, 'subtitle' => $sub, 'price' => $pr, 'unit' => $un, 'popular' => $pop, 'active' => 0, 'sort' => $i]);
            }
        }
    }

    // v10 : nouveaux forfaits « service à la personne » (ménage, coiffure, maquillage, onglerie) + Garantie Dommage 6,72 %.
    if ($v > 0 && $v < 10) {
        q("DELETE FROM settings WHERE key = 'garantie_dommage_pct'");
        q("INSERT INTO settings (key, value) VALUES ('garantie_dommage_pct', '6.72')");
        $new = [
            ['menage', 'Forfait 1 — Ménage standard', 'Jusqu\'à 3 pièces : sols, poussière, cuisine et sanitaires.', 7000, 'forfait', 1],
            ['menage', 'Forfait 2 — Ménage grand logement', 'À partir de 4 pièces : nettoyage général du logement.', 13500, 'forfait', 0],
            ['coiffeuse', 'Forfait 1 — Tissage ou perruque', 'Tissage · Pose de perruque', 8000, 'séance', 1],
            ['coiffeuse', 'Forfait 2 — Nattes, tresses ou chignon', 'Knotless Braids, Boho/Goddess Braids, Fulani Braids, Cornrows artistiques, Wash and Go, Twists/Vanilles, Puff, Bantu Knots, autres coiffures', 3000, 'séance', 0],
            ['maquilleuse', 'Option 1 — Maquillage de jour', 'Maquillage naturel en journée', 5000, 'séance', 0],
            ['maquilleuse', 'Option 2 — Maquillage pour événement', 'Mariage, baptême, anniversaire, etc.', 15000, 'forfait', 1],
            ['maquilleuse', 'Option 3 — Maquillage artistique', 'Maquillage créatif, effets spéciaux ou looks artistiques.', 10000, 'séance', 0],
            ['onglerie', 'Option 1 — Beauté de l\'ongle naturel', 'Manucure et entretien de l\'ongle naturel · Vernis classique · Vernis semi-permanent', 3000, 'séance', 1],
            ['onglerie', 'Option 2 — Pose et stylisme ongulaire', 'Capsules, gel et acrygel, gainage, remplissage, extensions, nail art, dépose de faux ongles ou de gel', 6000, 'séance', 0],
        ];
        foreach (array_unique(array_column($new, 0)) as $u) q('UPDATE offers SET active = 0 WHERE universe = ?', [$u]);
        foreach ($new as $i => [$u, $t, $sub, $pr, $un, $pop]) {
            $ex = one('SELECT id FROM offers WHERE universe = ? AND title = ?', [$u, $t]);
            if ($ex) q('UPDATE offers SET active = 1, subtitle = ? WHERE id = ?', [$sub, $ex['id']]);
            else insert('offers', ['universe' => $u, 'title' => $t, 'subtitle' => $sub, 'price' => $pr, 'unit' => $un, 'popular' => $pop, 'active' => 1, 'sort' => $i]);
        }
    }

    // v14 : immobilier = location classique (plus de « meublé »).
    if ($v > 0 && $v < 14) {
        q("UPDATE properties SET description = REPLACE(description, 'Logement meublé', 'Logement') WHERE description LIKE '%Logement meublé%'");
    }

    // v15 : types de logements = Studio, N chambres salon, Villa.
    if ($v > 0 && $v < 15) {
        q("UPDATE properties SET type = '1 chambre salon' WHERE type = 'Chambre'");
        q("UPDATE properties SET type = '2 chambres salon' WHERE type = 'Appartement'");
        q("UPDATE properties SET type = 'Villa' WHERE type = 'Duplex'");
    }

    // v16 : abonnement « Recommandé » = 9 999 FCFA / mois.
    if ($v > 0 && $v < 16) {
        q("DELETE FROM settings WHERE key = 'sponsor_price'");
        q("INSERT INTO settings (key, value) VALUES ('sponsor_price', '9999')");
    }

    // v17 : garantie ménage 10 % ; frais de service ménage/pressing séparés (0 par défaut).
    foreach (['garantie_menage_pct' => '10', 'home_service_fee' => '0'] as $sk => $sv) {
        if (val('SELECT 1 FROM settings WHERE key = ?', [$sk]) === null) q('INSERT INTO settings (key, value) VALUES (?, ?)', [$sk, $sv]);
    }

    // v19 : garantie inchangée (6,72 %) ; frais de service ménage = 10 % de la prestation.
    q("DELETE FROM settings WHERE key IN ('garantie_menage_pct', 'home_service_fee')");
    if (val("SELECT 1 FROM settings WHERE key = 'service_fee_menage_pct'") === null) q("INSERT INTO settings (key, value) VALUES ('service_fee_menage_pct', '10')");

    // v21 : formules ménage par taille de logement (tarifs fixes).
    if (val("SELECT 1 FROM offers WHERE universe = 'menage' AND title = 'Studio'") === null) {
        q("UPDATE offers SET active = 0 WHERE universe = 'menage'");
        foreach ([['Studio', 5000, 1], ['2 pièces', 7500, 2], ['3 pièces', 10000, 3], ['4 pièces', 12500, 4], ['5 pièces', 15000, 5]] as [$t, $pr, $so]) {
            q("INSERT INTO offers (universe, title, subtitle, price, unit, popular, active, sort) VALUES ('menage', ?, 'Ménage complet', ?, 'forfait', ?, 1, ?)", [$t, $pr, $so === 1 ? 1 : 0, $so]);
        }
    }

    // v22 : forfaits pressing (lavés et repassés).
    if (val("SELECT 1 FROM offers WHERE universe = 'pressing' AND title = 'Essentiel'") === null) {
        q("UPDATE offers SET active = 0 WHERE universe = 'pressing'");
        foreach ([['Essentiel', 'Maximum 5 vêtements (lavés et repassés)', 4500, 1], ['Confort', 'Maximum 10 vêtements (lavés et repassés)', 8500, 2], ['Famille', 'Maximum 18 vêtements (lavés et repassés)', 16500, 3]] as [$t, $st, $pr, $so]) {
            q("INSERT INTO offers (universe, title, subtitle, price, unit, popular, active, sort) VALUES ('pressing', ?, ?, ?, 'forfait', ?, 1, ?)", [$t, $st, $pr, $so === 2 ? 1 : 0, $so]);
        }
    }

    // v23 : suppression des résidences meublées (logements à la nuitée).
    q('UPDATE properties SET active = 0');

    // v27 : purge des données de test (demande du propriétaire, une seule fois) :
    // réservations, paiements, litiges, comptes clients, candidatures, messages, prestataires de démo.
    // Les administrateurs, réglages, zones, formules et codes de réduction sont conservés.
    if ($v > 0 && $v < 27) {
        foreach ([
            'DELETE FROM transactions', 'DELETE FROM bookings', 'DELETE FROM subscriptions',
            'DELETE FROM visit_requests', 'DELETE FROM provider_services', 'DELETE FROM chat_messages',
            'DELETE FROM contact_messages', 'DELETE FROM otp_codes', 'DELETE FROM login_attempts',
            'DELETE FROM tasks', 'DELETE FROM trips WHERE provider_id IS NOT NULL', 'DELETE FROM providers',
            "DELETE FROM users WHERE role NOT IN ('admin', 'super_admin')",
            'UPDATE discount_codes SET uses = 0',
        ] as $sql) {
            try { db()->exec($sql); } catch (Throwable $e) { /* table absente */ }
        }
        try { audit('purge.donnees_test', 'back-office', ['schema' => 27]); } catch (Throwable $e) { }
    }

    // v29 : suppression des comptes clients de test (demande du propriétaire, une seule fois).
    // Les comptes des prestataires (même numéro qu'un prestataire) et les administrateurs sont conservés.
    if ($v > 0 && $v < 29) {
        $sub = "SELECT id FROM users WHERE role = 'client' AND phone NOT IN (SELECT phone FROM providers WHERE phone IS NOT NULL)";
        foreach ([
            "DELETE FROM transactions WHERE booking_id IN (SELECT id FROM bookings WHERE user_id IN ($sub))",
            "DELETE FROM tasks WHERE booking_ref IN (SELECT ref FROM bookings WHERE user_id IN ($sub))",
            "DELETE FROM bookings WHERE user_id IN ($sub)",
            "DELETE FROM chat_messages WHERE user_id IN ($sub)",
            "DELETE FROM visit_requests WHERE user_id IN ($sub)",
            "DELETE FROM login_devices WHERE user_id IN ($sub)",
            "DELETE FROM otp_codes WHERE phone IN (SELECT phone FROM users WHERE id IN ($sub))",
            "DELETE FROM users WHERE id IN ($sub)",
        ] as $sql) {
            try { db()->exec($sql); } catch (Throwable $e) { error_log('purge clients: ' . $e->getMessage()); }
        }
        try { audit('purge.clients_test', 'comptes clients', ['schema' => 29]); } catch (Throwable $e) { }
    }

    // v31 : numéros client (C-0001) et prestataire (P-0001) pour les comptes existants, par ordre d'inscription.
    if ($v < 31) {
        $n = (int) val("SELECT COALESCE(MAX(client_no), 0) FROM users");
        foreach (all("SELECT id FROM users WHERE role = 'client' AND client_no IS NULL ORDER BY id") as $r) q('UPDATE users SET client_no = ? WHERE id = ?', [++$n, $r['id']]);
        $n = (int) val("SELECT COALESCE(MAX(provider_no), 0) FROM providers");
        foreach (all("SELECT id FROM providers WHERE provider_no IS NULL ORDER BY id") as $r) q('UPDATE providers SET provider_no = ? WHERE id = ?', [++$n, $r['id']]);
    }

    // v36 : chat par conversations (dossiers). Les anciens échanges d'un client deviennent sa conversation « Assistance ChapTarif ».
    if ($v > 0 && $v < 36) {
        try {
            foreach (all("SELECT c.user_id, MIN(c.created_at) AS f, MAX(c.created_at) AS l FROM chat_messages c JOIN users u ON u.id = c.user_id
                WHERE c.conversation_id IS NULL AND NOT EXISTS (SELECT 1 FROM providers p WHERE p.phone = u.phone) GROUP BY c.user_id") as $r) {
                $cid = conv_create((int) $r['user_id'], 'assistance', null, 'Assistance ChapTarif', null, $r['f'] ?: now());
                q('UPDATE conversations SET last_msg_at = ?, status = ? WHERE id = ?', [$r['l'] ?: now(), 'resolu', $cid]);
                q('UPDATE chat_messages SET conversation_id = ? WHERE user_id = ? AND conversation_id IS NULL', [$cid, $r['user_id']]);
            }
        } catch (Throwable $e) { error_log('migration conversations: ' . $e->getMessage()); }
    }

    // v45 : frais de dossier supprimés (demande de la fondatrice) ; il ne reste que les frais de gestion.
    if ($v > 0 && $v < 45) {
        q("DELETE FROM settings WHERE key = 'dossier_fee'");
        q("INSERT INTO settings (key, value) VALUES ('dossier_fee', '0')");
    }

    // v50 : barème de lancement — commission 12 % (transport, beauté, services à la personne), 15 % (immobilier).
    if ($v > 0 && $v < 50) {
        foreach (array_keys(universes()) as $uk) {
            $val = $uk === 'immobilier' ? '15' : '12';
            if (val('SELECT COUNT(*) FROM settings WHERE key = ?', ['commission_' . $uk])) q('UPDATE settings SET value = ? WHERE key = ?', [$val, 'commission_' . $uk]);
            else q('INSERT INTO settings (key, value) VALUES (?, ?)', ['commission_' . $uk, $val]);
        }
    }

    // v46 : un seul frais client, « frais de gestion » : 500 F fixes sur chaque réservation (demande de la fondatrice).
    if ($v > 0 && $v < 46) {
        q("DELETE FROM settings WHERE key IN ('dossier_fee', 'gestion_fee', 'cars_service_fee', 'service_fee_menage_pct')");
        q("INSERT INTO settings (key, value) VALUES ('gestion_fee', '500')");
    }

    q("DELETE FROM settings WHERE key = 'schema_version'");
    q("INSERT INTO settings (key, value) VALUES ('schema_version', ?)", [(string) SCHEMA_VERSION]);
}

function db_seed(): void
{
    require APP . '/seed.php';
    seed_all();
}
