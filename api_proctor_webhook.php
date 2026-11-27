<?php
// /var/www/lks/api_proctor_webhook.php
require_once __DIR__ . '/includes/db.php';

$token = $_SERVER['HTTP_X_PROCTOR_TOKEN'] ?? $_GET['token'] ?? '';
if ($token !== PROCTOR_WEBHOOK_TOKEN) {
    json_response(['error' => 'Invalid proctor token'], 403);
}

$input = json_decode(file_get_contents('php://input'), true);
if (!$input || empty($input['participant_code']) || empty($input['domain'])) {
    json_response(['error' => 'participant_code and domain are required'], 400);
}

$pdo = get_db();
$pCode = trim($input['participant_code']);
$domain = trim($input['domain']);
$sourceIp = trim($input['ip_address'] ?? '');

$pStmt = $pdo->prepare("SELECT id, event_id FROM participants WHERE participant_code = ? ORDER BY id DESC LIMIT 1");
$pStmt->execute([$pCode]);
$p = $pStmt->fetch();

if (!$p) {
    json_response(['error' => 'Participant not found'], 404);
}

$ins = $pdo->prepare("
    INSERT INTO security_alerts (event_id, participant_id, category, severity, details, ip_address, user_agent)
    VALUES (?, ?, 'UNAUTHORIZED_DOMAIN', 'HIGH', ?, ?, 'Proctor-DNS-Webhook')
");
$ins->execute([
    (int)$p['event_id'],
    (int)$p['id'],
    "Unauthorized domain access reported: {$domain}",
    $sourceIp
]);

json_response(['success' => true, 'logged_domain' => $domain]);
