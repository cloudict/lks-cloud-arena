<?php
// /var/www/lks/api_unlock_hint.php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/module_parser.php';

if (empty($_SESSION['participant_id'])) {
    json_response(['error' => 'Unauthorized'], 401);
}

$input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
$moduleId = (int)($input['module_id'] ?? 0);
$challengeId = trim($input['challenge_id'] ?? '');
$hintId = trim($input['hint_id'] ?? '');

if ($moduleId <= 0 || $challengeId === '' || $hintId === '') {
    json_response(['error' => 'Missing required parameters'], 400);
}

$pdo = get_db();
$pid = (int)$_SESSION['participant_id'];
$eventId = (int)$_SESSION['event_id'];

$modStmt = $pdo->prepare("SELECT * FROM modules WHERE id = ?");
$modStmt->execute([$moduleId]);
$mod = $modStmt->fetch();
if (!$mod) {
    json_response(['error' => 'Module not found'], 404);
}

// Parse README to get authoritative penalty & hint body
$parsed = parse_module_readme($mod['folder_name'], [$challengeId . ':' . $hintId => true]);
$targetHint = null;
foreach ($parsed['challenges'] as $ch) {
    if ($ch['challenge_id'] === $challengeId) {
        foreach ($ch['hints'] as $h) {
            if ($h['hint_id'] === $hintId) {
                $targetHint = $h;
                break 2;
            }
        }
    }
}

if (!$targetHint) {
    json_response(['error' => 'Hint not found in module'], 404);
}

$stmt = $pdo->prepare("
    INSERT OR IGNORE INTO unlocked_hints (event_id, participant_id, module_id, challenge_id, hint_id, penalty_points)
    VALUES (?, ?, ?, ?, ?, ?)
");
$stmt->execute([$eventId, $pid, $moduleId, $challengeId, $hintId, (int)$targetHint['penalty']]);

json_response([
    'success' => true,
    'hint' => $targetHint
]);
