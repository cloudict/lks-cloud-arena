<?php
// /var/www/lks/api_export_report.php
require_once __DIR__ . '/includes/db.php';
require_admin();

$pdo = get_db();
$eventId = isset($_GET['event_id']) ? (int)$_GET['event_id'] : 0;

$evStmt = $eventId > 0
    ? $pdo->prepare("SELECT * FROM events WHERE id = ?")
    : $pdo->query("SELECT * FROM events ORDER BY id DESC LIMIT 1");
if ($eventId > 0) {
    $evStmt->execute([$eventId]);
}
$ev = $evStmt->fetch();
if (!$ev) {
    die("Event not found.");
}
$eventId = (int)$ev['id'];

$filename = 'LKS_Report_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $ev['title']) . '_' . date('Ymd_His') . '.md';
header('Content-Type: text/markdown; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');

echo "# Official Competition Report: {$ev['title']}\n\n";
echo "- **Tier:** {$ev['tier']}\n";
echo "- **Event Date:** {$ev['event_date']}\n";
echo "- **Status:** {$ev['status']}\n";
echo "- **Generated At:** " . gmdate('Y-m-d H:i:s') . " UTC\n\n";

echo "## 1. Final Leaderboard\n\n";
echo "| Rank | Code | Participant | School / Org | Total Score |\n";
echo "|---:|---|---|---|---:|\n";

$parts = $pdo->prepare("SELECT * FROM participants WHERE event_id = ? ORDER BY id ASC");
$parts->execute([$eventId]);
$participants = $parts->fetchAll();

$mods = $pdo->prepare("SELECT m.*, em.weight_percent FROM event_modules em JOIN modules m ON m.id = em.module_id WHERE em.event_id = ? AND em.is_active = 1");
$mods->execute([$eventId]);
$modules = $mods->fetchAll();

$rows = [];
foreach ($participants as $p) {
    $total = 0.0;
    foreach ($modules as $m) {
        $s = $pdo->prepare("SELECT COALESCE(SUM(earned_points),0) as raw, COALESCE(SUM(max_points),0) as mx FROM challenge_scores WHERE event_id=? AND participant_id=? AND module_id=?");
        $s->execute([$eventId, $p['id'], $m['id']]);
        $sr = $s->fetch();

        $h = $pdo->prepare("SELECT COALESCE(SUM(penalty_points),0) as pen FROM unlocked_hints WHERE event_id=? AND participant_id=? AND module_id=?");
        $h->execute([$eventId, $p['id'], $m['id']]);
        $pen = (int)$h->fetchColumn();

        $net = (int)$sr['raw'] - $pen;
        $pct = (int)$sr['mx'] > 0 ? ($net / (int)$sr['mx']) * 100 : ($net < 0 ? $net : 0);
        $total += ($pct * (float)$m['weight_percent']) / 100;
    }
    $rows[] = [
        'code' => $p['participant_code'],
        'name' => $p['full_name'],
        'org' => $p['school_org'],
        'score' => round($total, 2)
    ];
}
usort($rows, fn($a, $b) => $b['score'] <=> $a['score']);
foreach ($rows as $i => $r) {
    $rank = $i + 1;
    echo "| {$rank} | `{$r['code']}` | {$r['name']} | {$r['org']} | **{$r['score']}%** |\n";
}

echo "\n## 2. Proctor Security & Anomaly Log\n\n";
$alerts = $pdo->prepare("SELECT sa.*, p.participant_code, p.full_name FROM security_alerts sa JOIN participants p ON p.id = sa.participant_id WHERE sa.event_id = ? ORDER BY sa.created_at DESC");
$alerts->execute([$eventId]);
$alertRows = $alerts->fetchAll();

if (empty($alertRows)) {
    echo "_No security anomalies recorded._\n";
} else {
    echo "| Timestamp (UTC) | Participant | Category | Severity | IP | Details |\n";
    echo "|---|---|---|---|---|---|\n";
    foreach ($alertRows as $a) {
        echo "| {$a['created_at']} | {$a['full_name']} (`{$a['participant_code']}`) | `{$a['category']}` | {$a['severity']} | `{$a['ip_address']}` | {$a['details']} |\n";
    }
}
