<?php
// /var/www/lks/security_beacon.php
require_once __DIR__ . '/includes/db.php';

if (empty($_SESSION['participant_id'])) {
    json_response(['status' => 'ignored'], 200);
}

$pdo = get_db();
$pid = (int)$_SESSION['participant_id'];
$eventId = (int)$_SESSION['event_id'];

$input = json_decode(file_get_contents('php://input'), true) ?: [];
$clientEvent = trim($input['event_type'] ?? 'HEARTBEAT');
$clientDetails = trim($input['details'] ?? '');

$ip = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
$ip = trim(explode(',', $ip)[0]);
$ua = substr($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown', 0, 250);

$stmt = $pdo->prepare("SELECT last_ip, last_ua, last_seen_at FROM participants WHERE id = ?");
$stmt->execute([$pid]);
$p = $stmt->fetch();

$anomalyRecorded = false;

if ($p) {
    // Detect IP hopping or concurrent multi-IP activity
    if (!empty($p['last_ip']) && $p['last_ip'] !== $ip) {
        $ins = $pdo->prepare("INSERT INTO security_alerts (event_id, participant_id, category, severity, details, ip_address, user_agent) VALUES (?, ?, 'MULTI_IP_ACTIVITY', 'HIGH', ?, ?, ?)");
        $ins->execute([
            $eventId,
            $pid,
            "IP changed or concurrent session detected: previous={$p['last_ip']} -> current={$ip}",
            $ip,
            $ua
        ]);
        $anomalyRecorded = true;
    }

    // Detect distinct device signature (User-Agent) change
    if (!empty($p['last_ua']) && $p['last_ua'] !== $ua) {
        $ins = $pdo->prepare("INSERT INTO security_alerts (event_id, participant_id, category, severity, details, ip_address, user_agent) VALUES (?, ?, 'MULTI_DEVICE_SIGNATURE', 'HIGH', ?, ?, ?)");
        $ins->execute([
            $eventId,
            $pid,
            "Device/Browser signature changed during active session.",
            $ip,
            $ua
        ]);
        $anomalyRecorded = true;
    }

    $upd = $pdo->prepare("UPDATE participants SET last_ip = ?, last_ua = ?, last_seen_at = datetime('now') WHERE id = ?");
    $upd->execute([$ip, $ua, $pid]);
}

// Log client-side policy triggers (Print, Copy, DevTools, Idle)
$allowedEvents = ['PRINT_ATTEMPT', 'MASS_COPY', 'DEVTOOLS_OPEN', 'IDLE_GAP', 'SOURCE_INSPECT'];
if (in_array($clientEvent, $allowedEvents, true)) {
    $ins = $pdo->prepare("INSERT INTO security_alerts (event_id, participant_id, category, severity, details, ip_address, user_agent) VALUES (?, ?, ?, 'WARNING', ?, ?, ?)");
    $ins->execute([
        $eventId,
        $pid,
        $clientEvent,
        $clientDetails ?: "Client policy trigger: $clientEvent",
        $ip,
        $ua
    ]);
    $anomalyRecorded = true;
}

json_response([
    'status' => 'ok',
    'anomaly_recorded' => $anomalyRecorded
]);
