<?php
// Teller hvor mange som har en side på RingQSO.no åpen: hver fane sier fra med en tilfeldig nøkkel med jevne mellomrom.
require __DIR__ . '/inc/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

const ACTIVE_TTL = 45;
$viewer = (string)($_GET['seer'] ?? '');
if (preg_match('/^[0-9a-f]{32}$/', $viewer)) {
    if (isset($_GET['forlat'])) {
        q('DELETE FROM site_viewers WHERE viewer = ?', [$viewer]);
        echo '{"ok":true}';
        exit;
    }
    q('INSERT INTO site_viewers (viewer, seen_at) VALUES (?, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE seen_at = VALUES(seen_at)', [$viewer]);
    if (random_int(1, 20) === 1) {
        q('DELETE FROM site_viewers WHERE seen_at < UTC_TIMESTAMP() - INTERVAL 10 MINUTE');
    }
}
$active = (int)q('SELECT COUNT(*) FROM site_viewers WHERE seen_at >= UTC_TIMESTAMP() - INTERVAL ' . ACTIVE_TTL . ' SECOND')->fetchColumn();
echo json_encode(['active' => $active]);
