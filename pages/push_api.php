<?php
declare(strict_types=1);
// Petite API des notifications (connecté seulement) : abonnement push, dernière alerte, lecture.
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
$me = current_user();
if (!$me) { http_response_code(401); echo '{"ok":false}'; exit; }
$act = (string) ($_GET['a'] ?? '');
if ($act === 'latest') { // lu par le service worker quand un signal push arrive
    $n = one('SELECT id, kind, title, body, url FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 1', [$me['id']]);
    echo json_encode(['ok' => true, 'n' => $n ?: null], JSON_UNESCAPED_UNICODE); exit;
}
if (!is_post()) { http_response_code(405); echo '{"ok":false}'; exit; }
$in = json_decode((string) file_get_contents('php://input'), true) ?: [];
if ($act === 'subscribe') {
    $ep = (string) ($in['endpoint'] ?? '');
    if (!preg_match('#^https://#', $ep) || strlen($ep) > 600) { http_response_code(422); echo '{"ok":false}'; exit; }
    q('DELETE FROM push_subscriptions WHERE endpoint = ?', [$ep]);
    insert('push_subscriptions', ['user_id' => $me['id'], 'endpoint' => $ep, 'ua' => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 160), 'created_at' => now()]);
    audit('push.abonnement', 'user#' . $me['id']);
    echo '{"ok":true}'; exit;
}
if ($act === 'unsubscribe') {
    q('DELETE FROM push_subscriptions WHERE user_id = ? AND endpoint = ?', [$me['id'], (string) ($in['endpoint'] ?? '')]);
    echo '{"ok":true}'; exit;
}
if ($act === 'read') { q('UPDATE notifications SET read_at = ? WHERE user_id = ? AND read_at IS NULL', [now(), $me['id']]); echo '{"ok":true}'; exit; }
http_response_code(404); echo '{"ok":false}';
