<?php
// /var/www/lks/api_leaderboard.php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/module_parser.php';

$pdo = get_db();
$eventId = isset($_GET['event_id']) ? (int)$_GET['event_id'] : 0;

if ($eventId <= 0) {
    $ev = $pdo->query("SELECT * FROM events WHERE is_visible = 1 ORDER BY id DESC LIMIT 1")->fetch();
} else {
    $stmt = $pdo->prepare("SELECT * FROM events WHERE id = ?");
    $stmt->execute([$eventId]);
    $ev = $stmt->fetch();
}

if (!$ev) {
    json_response(['error' => 'No active event found'], 404);
}

$eventId = (int)$ev['id'];

// Trigger background Python crawler if event is ACTIVE and >10s since last trigger
if ($ev['status'] === 'ACTIVE' && file_exists(PYTHON_BIN)) {
    $lastCrawlFile = APP_ROOT . '/database/last_crawl.txt';
    $lastCrawl = file_exists($lastCrawlFile) ? (int)file_get_contents($lastCrawlFile) : 0;
    if ((time() - $lastCrawl) >= 10) {
        @file_put_contents($lastCrawlFile, (string)time());
        $cmd = escapeshellcmd(PYTHON_BIN) . ' ' . escapeshellarg(ENGINE_DIR . '/crawler.py') . ' > /dev/null 2>&1 &';
        @exec($cmd);
    }
}

// Compute remaining seconds
$remainingSeconds = 0;
if ($ev['status'] === 'ACTIVE' && !empty($ev['started_at'])) {
    $startTs = strtotime($ev['started_at'] . ' UTC');
    $endTs = $startTs + ((int)$ev['duration_minutes'] * 60);
    $remainingSeconds = max(0, $endTs - time());
}

// Fetch active modules for this event
$modStmt = $pdo->prepare("
    SELECT m.id, m.module_code, m.module_type, m.theme_title, m.folder_name, em.weight_percent
    FROM event_modules em
    JOIN modules m ON m.id = em.module_id
    WHERE em.event_id = ? AND em.is_active = 1
    ORDER BY m.module_code ASC
");
$modStmt->execute([$eventId]);
$modules = $modStmt->fetchAll();

// Fetch participants
$partStmt = $pdo->prepare("SELECT id, participant_code, full_name, school_org, aws_account_id FROM participants WHERE event_id = ? ORDER BY id ASC");
$partStmt->execute([$eventId]);
$participants = $partStmt->fetchAll();

// Fetch all challenge_scores for this event
$scoreStmt = $pdo->prepare("SELECT * FROM challenge_scores WHERE event_id = ?");
$scoreStmt->execute([$eventId]);
$allScores = $scoreStmt->fetchAll();

// Fetch all unlocked_hints for this event
$hintStmt = $pdo->prepare("SELECT * FROM unlocked_hints WHERE event_id = ?");
$hintStmt->execute([$eventId]);
$allHints = $hintStmt->fetchAll();

$scoresByPM = [];
foreach ($allScores as $s) {
    $scoresByPM[$s['participant_id']][$s['module_id']][] = $s;
}

$hintsByPM = [];
foreach ($allHints as $h) {
    $hintsByPM[$h['participant_id']][$h['module_id']][] = $h;
}

$leaderboard = [];
foreach ($participants as $p) {
    $pid = (int)$p['id'];
    $totalFinalScore = 0.0;
    $lastScoreAt = null;
    $moduleBreakdown = [];

    foreach ($modules as $m) {
        $mid = (int)$m['id'];
        $weight = (float)$m['weight_percent'];
        $chList = $scoresByPM[$pid][$mid] ?? [];
        $hList = $hintsByPM[$pid][$mid] ?? [];

        $rawEarned = 0;
        $maxPossible = 0;
        $solvedCount = 0;
        $totalChallenges = count($chList);

        foreach ($chList as $ch) {
            $rawEarned += (int)$ch['earned_points'];
            $maxPossible += (int)$ch['max_points'];
            if ($ch['status'] === 'SOLVED') {
                $solvedCount++;
            }
            if ((int)$ch['earned_points'] > 0 && !empty($ch['updated_at'])) {
                if ($lastScoreAt === null || $ch['updated_at'] > $lastScoreAt) {
                    $lastScoreAt = $ch['updated_at'];
                }
            }
        }

        $hintPenalty = 0;
        foreach ($hList as $h) {
            $hintPenalty += (int)$h['penalty_points'];
        }

        $netScore = $rawEarned - $hintPenalty; // Supports negative score
        $pct = $maxPossible > 0 ? round(($netScore / $maxPossible) * 100, 1) : ($netScore < 0 ? (float)$netScore : 0.0);
        $weightedScore = round(($pct * $weight) / 100, 2);
        $totalFinalScore += $weightedScore;

        $moduleBreakdown[] = [
            'module_id' => $mid,
            'module_code' => $m['module_code'],
            'theme_title' => $m['theme_title'],
            'weight_percent' => $weight,
            'raw_earned' => $rawEarned,
            'hint_penalty' => $hintPenalty,
            'net_score' => $netScore,
            'max_possible' => $maxPossible,
            'percentage' => $pct,
            'weighted_score' => $weightedScore,
            'solved_count' => $solvedCount,
            'total_challenges' => $totalChallenges,
            'challenges' => $chList,
            'hints_unlocked' => count($hList)
        ];
    }

    $leaderboard[] = [
        'participant_id' => $pid,
        'participant_code' => $p['participant_code'],
        'full_name' => $p['full_name'],
        'school_org' => $p['school_org'],
        'aws_account_id' => $p['aws_account_id'],
        'total_score' => round($totalFinalScore, 2),
        'last_score_at' => $lastScoreAt ?? '9999-12-31 23:59:59',
        'modules' => $moduleBreakdown
    ];
}

// Sort by total_score DESC, then last_score_at ASC (tie-breaker: earlier milestone wins)
usort($leaderboard, function ($a, $b) {
    if ($a['total_score'] !== $b['total_score']) {
        return $b['total_score'] <=> $a['total_score'];
    }
    return strcmp($a['last_score_at'], $b['last_score_at']);
});

foreach ($leaderboard as $idx => &$row) {
    $row['rank'] = $idx + 1;
    if ($row['last_score_at'] === '9999-12-31 23:59:59') {
        $row['last_score_at'] = null;
    }
}

json_response([
    'event' => [
        'id' => $eventId,
        'title' => $ev['title'],
        'tier' => $ev['tier'],
        'event_date' => $ev['event_date'],
        'status' => $ev['status'],
        'remaining_seconds' => $remainingSeconds
    ],
    'modules' => $modules,
    'leaderboard' => $leaderboard,
    'server_time' => gmdate('Y-m-d H:i:s')
]);
