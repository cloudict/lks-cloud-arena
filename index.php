<?php
// /var/www/lks/index.php
require_once __DIR__ . '/includes/db.php';

if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: index.php');
    exit;
}

$pdo = get_db();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $loginType = $_POST['login_type'] ?? 'participant';
    if ($loginType === 'admin') {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $stmt = $pdo->prepare("SELECT * FROM admins WHERE username = ?");
        $stmt->execute([$username]);
        $admin = $stmt->fetch();
        if ($admin && password_verify($password, $admin['password_hash'])) {
            $_SESSION['admin_id'] = (int)$admin['id'];
            $_SESSION['admin_name'] = $admin['display_name'];
            header('Location: admin_control.php');
            exit;
        }
        $error = 'Invalid judge/admin credentials.';
    } else {
        $code = trim($_POST['participant_code'] ?? '');
        $stmt = $pdo->prepare("
            SELECT p.*, e.title as event_title
            FROM participants p
            JOIN events e ON e.id = p.event_id
            WHERE p.participant_code = ? AND e.is_visible = 1
            ORDER BY e.id DESC LIMIT 1
        ");
        $stmt->execute([$code]);
        $p = $stmt->fetch();
        if ($p) {
            $_SESSION['participant_id'] = (int)$p['id'];
            $_SESSION['event_id'] = (int)$p['event_id'];
            $_SESSION['participant_code'] = $p['participant_code'];
            $_SESSION['participant_name'] = $p['full_name'];
            header('Location: dashboard.php');
            exit;
        }
        $error = 'Participant code not found or no visible active event.';
    }
}

$ev = $pdo->query("SELECT title, tier, status FROM events WHERE is_visible = 1 ORDER BY id DESC LIMIT 1")->fetch();
$eventTitle = $ev ? $ev['title'] : 'LKS Cloud Computing Arena';
?>
<!DOCTYPE html>
<html lang="en" class="dark">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Sign In — <?= htmlspecialchars($eventTitle) ?></title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500;700&display=swap" rel="stylesheet">
  <style>
    body { font-family: 'Inter', sans-serif; background: #0B0F19; color: #F8FAFC; }
    .mono { font-family: 'JetBrains Mono', monospace; }
  </style>
</head>
<body class="min-h-screen flex items-center justify-center p-4">
  <div class="w-full max-w-md bg-[#161E2D] border border-[#2A364F] rounded-2xl p-8 shadow-2xl">
    <div class="flex items-center gap-3 mb-6">
      <div class="w-10 h-10 rounded-xl bg-[#FF9900] flex items-center justify-center text-[#0B0F19] font-bold text-lg">
        AWS
      </div>
      <div>
        <h1 class="text-lg font-bold text-white leading-tight"><?= htmlspecialchars($eventTitle) ?></h1>
        <p class="text-xs text-[#94A3B8]">Cloud Quest &amp; Real-Time Grading Arena</p>
      </div>
    </div>

    <?php if ($error): ?>
      <div class="mb-4 p-3 rounded-lg bg-[#F43F5E]/15 border border-[#F43F5E]/40 text-[#F43F5E] text-sm">
        <?= htmlspecialchars($error) ?>
      </div>
    <?php endif; ?>

    <div class="flex gap-2 mb-6 bg-[#0B0F19] p-1 rounded-lg border border-[#2A364F]">
      <button type="button" onclick="switchTab('participant')" id="tab-participant" class="flex-1 py-2 text-sm font-semibold rounded-md bg-[#FF9900] text-[#0B0F19]">Participant</button>
      <button type="button" onclick="switchTab('admin')" id="tab-admin" class="flex-1 py-2 text-sm font-semibold rounded-md text-[#94A3B8]">Judge / Admin</button>
    </div>

    <form method="POST" id="form-participant" class="space-y-4">
      <input type="hidden" name="login_type" value="participant">
      <div>
        <label class="block text-xs font-semibold uppercase tracking-wider text-[#94A3B8] mb-2">Participant Code</label>
        <input type="text" name="participant_code" required placeholder="e.g. lks01" class="mono w-full px-4 py-3 rounded-lg bg-[#0B0F19] border border-[#2A364F] text-white focus:outline-none focus:border-[#FF9900]">
      </div>
      <button type="submit" class="w-full py-3 rounded-lg bg-[#FF9900] hover:bg-[#EC7211] text-[#0B0F19] font-bold transition">
        Enter Competition Arena
      </button>
    </form>

    <form method="POST" id="form-admin" class="space-y-4 hidden">
      <input type="hidden" name="login_type" value="admin">
      <div>
        <label class="block text-xs font-semibold uppercase tracking-wider text-[#94A3B8] mb-2">Judge Username</label>
        <input type="text" name="username" required placeholder="admin" class="w-full px-4 py-3 rounded-lg bg-[#0B0F19] border border-[#2A364F] text-white focus:outline-none focus:border-[#FF9900]">
      </div>
      <div>
        <label class="block text-xs font-semibold uppercase tracking-wider text-[#94A3B8] mb-2">Password</label>
        <input type="password" name="password" required placeholder="••••••••" class="w-full px-4 py-3 rounded-lg bg-[#0B0F19] border border-[#2A364F] text-white focus:outline-none focus:border-[#FF9900]">
      </div>
      <button type="submit" class="w-full py-3 rounded-lg bg-[#00E5FF] hover:opacity-90 text-[#0B0F19] font-bold transition">
        Open Judge Control Panel
      </button>
    </form>
  </div>

  <script>
    function switchTab(role) {
      const isP = role === 'participant';
      document.getElementById('form-participant').classList.toggle('hidden', !isP);
      document.getElementById('form-admin').classList.toggle('hidden', isP);
      document.getElementById('tab-participant').className = isP
        ? 'flex-1 py-2 text-sm font-semibold rounded-md bg-[#FF9900] text-[#0B0F19]'
        : 'flex-1 py-2 text-sm font-semibold rounded-md text-[#94A3B8]';
      document.getElementById('tab-admin').className = !isP
        ? 'flex-1 py-2 text-sm font-semibold rounded-md bg-[#00E5FF] text-[#0B0F19]'
        : 'flex-1 py-2 text-sm font-semibold rounded-md text-[#94A3B8]';
    }
    if (new URLSearchParams(location.search).get('role') === 'admin') switchTab('admin');
  </script>
</body>
</html>
