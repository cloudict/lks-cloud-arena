<?php
// /var/www/lks/admin_control.php
require_once __DIR__ . '/includes/db.php';
require_admin();

$pdo = get_db();
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create_event') {
        $stmt = $pdo->prepare("INSERT INTO events (title, tier, event_date, status, is_visible, duration_minutes, started_at) VALUES (?, ?, ?, 'ACTIVE', 1, ?, datetime('now'))");
        $stmt->execute([trim($_POST['title']), $_POST['tier'], $_POST['event_date'], (int)$_POST['duration_minutes']]);
        $msg = 'Event created successfully.';
    } elseif ($action === 'update_event_status') {
        $stmt = $pdo->prepare("UPDATE events SET status = ?, is_visible = ? WHERE id = ?");
        $stmt->execute([$_POST['status'], isset($_POST['is_visible']) ? 1 : 0, (int)$_POST['event_id']]);
        $msg = 'Event status updated.';
    } elseif ($action === 'add_participant') {
        $stmt = $pdo->prepare("INSERT OR REPLACE INTO participants (event_id, participant_code, full_name, school_org, access_key, secret_key, session_token, aws_region, aws_account_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            (int)$_POST['event_id'],
            trim($_POST['participant_code']),
            trim($_POST['full_name']),
            trim($_POST['school_org']),
            trim($_POST['access_key']),
            trim($_POST['secret_key']),
            trim($_POST['session_token']),
            trim($_POST['aws_region'] ?: 'us-east-1'),
            trim($_POST['aws_account_id'])
        ]);
        $msg = 'Participant saved.';
    } elseif ($action === 'upload_module' && !empty($_FILES['module_zip']['tmp_name'])) {
        $origName = basename($_FILES['module_zip']['name'], '.zip');
        if (!preg_match('/^(m\d{2})-([dt])-([a-zA-Z0-9_-]+)$/', $origName, $m)) {
            $msg = 'Error: Module zip must follow mxx-d-<slug>.zip or mxx-t-<slug>.zip';
        } else {
            $zip = new ZipArchive();
            if ($zip->open($_FILES['module_zip']['tmp_name']) === true) {
                $targetDir = MODULES_DIR . '/' . $origName;
                if (!is_dir($targetDir)) mkdir($targetDir, 0775, true);
                $zip->extractTo($targetDir);
                $zip->close();
                $modCode = $m[1];
                $modType = $m[2] === 'd' ? 'DEPLOYMENT' : 'TROUBLESHOOTING';
                $themeTitle = trim($_POST['theme_title'] ?: ucwords(str_replace(['_', '-'], ' ', $m[3])));
                $stmt = $pdo->prepare("INSERT OR REPLACE INTO modules (module_code, module_type, theme_title, folder_name) VALUES (?, ?, ?, ?)");
                $stmt->execute([$modCode, $modType, $themeTitle, $origName]);
                $modId = (int)$pdo->lastInsertId();
                $evMod = $pdo->prepare("INSERT OR REPLACE INTO event_modules (event_id, module_id, weight_percent, is_active) VALUES (?, ?, ?, 1)");
                $evMod->execute([(int)$_POST['event_id'], $modId, (int)$_POST['weight_percent']]);
                $msg = "Module $origName uploaded and assigned.";
            } else {
                $msg = 'Error: Failed to open zip archive.';
            }
        }
    } elseif ($action === 'force_crawl') {
        if (file_exists(PYTHON_BIN)) {
            @exec(escapeshellcmd(PYTHON_BIN) . ' ' . escapeshellarg(ENGINE_DIR . '/crawler.py') . ' > /dev/null 2>&1 &');
            $msg = 'Background AWS crawl triggered.';
        } else {
            $msg = 'Python venv not found at ' . PYTHON_BIN;
        }
    }
}

$events = $pdo->query("SELECT * FROM events ORDER BY id DESC")->fetchAll();
$activeEventId = isset($_GET['event_id']) ? (int)$_GET['event_id'] : ($events[0]['id'] ?? 0);

$participants = $pdo->prepare("SELECT * FROM participants WHERE event_id = ? ORDER BY id ASC");
$participants->execute([$activeEventId]);
$partRows = $participants->fetchAll();

$alerts = $pdo->prepare("
    SELECT sa.*, p.participant_code, p.full_name,
           (SELECT COUNT(*) FROM security_alerts sa2 WHERE sa2.participant_id = sa.participant_id AND sa2.event_id = sa.event_id) as flag_count
    FROM security_alerts sa
    JOIN participants p ON p.id = sa.participant_id
    WHERE sa.event_id = ?
    ORDER BY sa.created_at DESC LIMIT 50
");
$alerts->execute([$activeEventId]);
$alertRows = $alerts->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Judge Control Panel — LKS Cloud Computing</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&family=JetBrains+Mono:wght@500;700&display=swap" rel="stylesheet">
  <style>
    body { font-family: 'Inter', sans-serif; background: #0B0F19; color: #F8FAFC; }
    .mono { font-family: 'JetBrains Mono', monospace; }
  </style>
</head>
<body class="min-h-screen p-6">
  <div class="max-w-7xl mx-auto space-y-6">
    <header class="flex flex-wrap items-center justify-between gap-4 bg-[#161E2D] border border-[#2A364F] rounded-2xl p-5">
      <div>
        <h1 class="text-xl font-bold text-[#FF9900]">Judge &amp; Proctor Control Panel</h1>
        <p class="text-xs text-[#94A3B8]">Signed in as <?= htmlspecialchars($_SESSION['admin_name']) ?></p>
      </div>
      <div class="flex items-center gap-3">
        <form method="POST" class="inline">
          <input type="hidden" name="action" value="force_crawl">
          <button class="px-4 py-2 rounded-lg bg-[#00E5FF] text-[#0B0F19] text-xs font-bold">Force AWS Crawl</button>
        </form>
        <a href="api_export_report.php?event_id=<?= $activeEventId ?>" class="px-4 py-2 rounded-lg bg-[#10B981] text-[#0B0F19] text-xs font-bold">Download .MD Report</a>
        <a href="index.php?logout=1" class="px-4 py-2 rounded-lg border border-[#2A364F] text-xs font-semibold text-[#F43F5E]">Sign Out</a>
      </div>
    </header>

    <?php if ($msg): ?>
      <div class="p-3 rounded-xl bg-[#10B981]/15 border border-[#10B981]/40 text-[#10B981] text-sm"><?= htmlspecialchars($msg) ?></div>
    <?php endif; ?>

    <!-- Multi-Event Governance -->
    <section class="grid grid-cols-1 lg:grid-cols-2 gap-6">
      <div class="bg-[#161E2D] border border-[#2A364F] rounded-2xl p-5">
        <h2 class="text-base font-bold mb-4">Events Governance</h2>
        <div class="space-y-3 mb-5">
          <?php foreach ($events as $ev): ?>
            <form method="POST" class="p-3 rounded-xl bg-[#0B0F19] border border-[#2A364F] flex flex-wrap items-center justify-between gap-2">
              <input type="hidden" name="action" value="update_event_status">
              <input type="hidden" name="event_id" value="<?= $ev['id'] ?>">
              <div>
                <div class="font-bold text-sm"><?= htmlspecialchars($ev['title']) ?></div>
                <div class="mono text-xs text-[#94A3B8]"><?= $ev['tier'] ?> • <?= $ev['event_date'] ?></div>
              </div>
              <div class="flex items-center gap-2">
                <select name="status" class="bg-[#161E2D] border border-[#2A364F] rounded px-2 py-1 text-xs">
                  <?php foreach (['UPCOMING','ACTIVE','FINISHED'] as $st): ?>
                    <option value="<?= $st ?>" <?= $ev['status']===$st?'selected':'' ?>><?= $st ?></option>
                  <?php endforeach; ?>
                </select>
                <label class="text-xs flex items-center gap-1"><input type="checkbox" name="is_visible" <?= $ev['is_visible']?'checked':'' ?>> Visible</label>
                <button class="px-3 py-1 rounded bg-[#FF9900] text-[#0B0F19] text-xs font-bold">Save</button>
              </div>
            </form>
          <?php endforeach; ?>
        </div>

        <form method="POST" class="space-y-3 border-t border-[#2A364F] pt-4">
          <input type="hidden" name="action" value="create_event">
          <div class="text-xs font-bold uppercase text-[#94A3B8]">Create New Event</div>
          <input type="text" name="title" required placeholder="e.g. LKS Cloud Computing Provinsi 2027" class="w-full px-3 py-2 rounded-lg bg-[#0B0F19] border border-[#2A364F] text-sm">
          <div class="grid grid-cols-3 gap-2">
            <select name="tier" class="px-3 py-2 rounded-lg bg-[#0B0F19] border border-[#2A364F] text-xs">
              <option>Regency</option><option>Province</option><option>National</option>
            </select>
            <input type="date" name="event_date" value="<?= date('Y-m-d') ?>" class="px-3 py-2 rounded-lg bg-[#0B0F19] border border-[#2A364F] text-xs">
            <input type="number" name="duration_minutes" value="180" class="px-3 py-2 rounded-lg bg-[#0B0F19] border border-[#2A364F] text-xs" placeholder="Mins">
          </div>
          <button class="w-full py-2 rounded-lg bg-[#FF9900] text-[#0B0F19] text-xs font-bold">Create Event</button>
        </form>
      </div>

      <!-- Module Upload -->
      <div class="bg-[#161E2D] border border-[#2A364F] rounded-2xl p-5">
        <h2 class="text-base font-bold mb-4">Upload Module Package (.zip)</h2>
        <form method="POST" enctype="multipart/form-data" class="space-y-3">
          <input type="hidden" name="action" value="upload_module">
          <input type="hidden" name="event_id" value="<?= $activeEventId ?>">
          <input type="text" name="theme_title" placeholder="Custom Theme Title (e.g. Infra Module)" class="w-full px-3 py-2 rounded-lg bg-[#0B0F19] border border-[#2A364F] text-sm">
          <input type="number" name="weight_percent" value="50" min="1" max="100" placeholder="Weight %" class="w-full px-3 py-2 rounded-lg bg-[#0B0F19] border border-[#2A364F] text-sm">
          <input type="file" name="module_zip" accept=".zip" required class="w-full text-xs text-[#94A3B8]">
          <button class="w-full py-2 rounded-lg bg-[#00E5FF] text-[#0B0F19] text-xs font-bold">Upload &amp; Assign Module</button>
        </form>
      </div>
    </section>

    <!-- Participants -->
    <section class="bg-[#161E2D] border border-[#2A364F] rounded-2xl p-5">
      <h2 class="text-base font-bold mb-4">Participants &amp; AWS Learner Lab Credentials</h2>
      <form method="POST" class="grid grid-cols-1 md:grid-cols-4 gap-3 mb-5">
        <input type="hidden" name="action" value="add_participant">
        <input type="hidden" name="event_id" value="<?= $activeEventId ?>">
        <input type="text" name="participant_code" required placeholder="Code (e.g. lks01)" class="mono px-3 py-2 rounded-lg bg-[#0B0F19] border border-[#2A364F] text-xs">
        <input type="text" name="full_name" required placeholder="Full Name" class="px-3 py-2 rounded-lg bg-[#0B0F19] border border-[#2A364F] text-xs">
        <input type="text" name="school_org" placeholder="School / Org" class="px-3 py-2 rounded-lg bg-[#0B0F19] border border-[#2A364F] text-xs">
        <input type="text" name="aws_account_id" placeholder="AWS Account ID" class="mono px-3 py-2 rounded-lg bg-[#0B0F19] border border-[#2A364F] text-xs">
        <input type="text" name="access_key" placeholder="AWS Access Key" class="mono px-3 py-2 rounded-lg bg-[#0B0F19] border border-[#2A364F] text-xs">
        <input type="text" name="secret_key" placeholder="AWS Secret Key" class="mono px-3 py-2 rounded-lg bg-[#0B0F19] border border-[#2A364F] text-xs">
        <input type="text" name="session_token" placeholder="AWS Session Token" class="mono px-3 py-2 rounded-lg bg-[#0B0F19] border border-[#2A364F] text-xs">
        <button class="py-2 rounded-lg bg-[#FF9900] text-[#0B0F19] text-xs font-bold">Save Participant</button>
      </form>
      <div class="overflow-x-auto">
        <table class="w-full text-xs text-left">
          <thead class="text-[#94A3B8] border-b border-[#2A364F]">
            <tr><th class="py-2">Code</th><th class="py-2">Name</th><th class="py-2">School</th><th class="py-2">AWS Account</th><th class="py-2">Last IP</th></tr>
          </thead>
          <tbody class="divide-y divide-[#2A364F]">
            <?php foreach ($partRows as $pr): ?>
              <tr>
                <td class="py-2 mono font-bold"><?= htmlspecialchars($pr['participant_code']) ?></td>
                <td class="py-2"><?= htmlspecialchars($pr['full_name']) ?></td>
                <td class="py-2"><?= htmlspecialchars($pr['school_org']) ?></td>
                <td class="py-2 mono"><?= htmlspecialchars($pr['aws_account_id']) ?></td>
                <td class="py-2 mono"><?= htmlspecialchars($pr['last_ip'] ?: '—') ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>

    <!-- Proctor Security & Anomaly Log -->
    <section class="bg-[#161E2D] border border-[#F43F5E]/40 rounded-2xl p-5">
      <h2 class="text-base font-bold text-[#F43F5E] mb-4">Proctor Security &amp; Anomaly Log</h2>
      <div class="overflow-x-auto">
        <table class="w-full text-xs text-left">
          <thead class="text-[#94A3B8] border-b border-[#2A364F]">
            <tr><th class="py-2">Timestamp</th><th class="py-2">Participant</th><th class="py-2">Category</th><th class="py-2">Details</th><th class="py-2">IP</th><th class="py-2 text-right">Flags</th></tr>
          </thead>
          <tbody class="divide-y divide-[#2A364F]">
            <?php foreach ($alertRows as $al): ?>
              <tr>
                <td class="py-2 mono"><?= htmlspecialchars($al['created_at']) ?></td>
                <td class="py-2 font-semibold"><?= htmlspecialchars($al['full_name']) ?> (<?= htmlspecialchars($al['participant_code']) ?>)</td>
                <td class="py-2 mono text-[#F59E0B]"><?= htmlspecialchars($al['category']) ?></td>
                <td class="py-2"><?= htmlspecialchars($al['details']) ?></td>
                <td class="py-2 mono"><?= htmlspecialchars($al['ip_address']) ?></td>
                <td class="py-2 text-right mono font-bold text-[#F43F5E]"><?= (int)$al['flag_count'] ?></td>
              </tr>
            <?php endforeach; ?>
            <?php if (empty($alertRows)): ?>
              <tr><td colspan="6" class="py-4 text-center text-[#94A3B8]">No anomalies recorded.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</body>
</html>
