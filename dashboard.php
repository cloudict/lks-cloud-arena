<?php
// /var/www/lks/dashboard.php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/module_parser.php';
require_participant();

$pdo = get_db();
$eventId = (int)$_SESSION['event_id'];
$pid = (int)$_SESSION['participant_id'];

$evStmt = $pdo->prepare("SELECT * FROM events WHERE id = ?");
$evStmt->execute([$eventId]);
$ev = $evStmt->fetch();

$today = date('Y-m-d');
$isLocked = (!$ev || $ev['status'] === 'FINISHED' || $ev['event_date'] < $today);

if ($isLocked) {
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
      <meta charset="UTF-8">
      <title>Session Locked</title>
      <script src="https://cdn.tailwindcss.com"></script>
    </head>
    <body class="min-h-screen bg-[#0B0F19] text-[#F8FAFC] flex items-center justify-center p-6">
      <div class="max-w-lg w-full bg-[#161E2D] border border-[#F43F5E]/40 rounded-2xl p-8 text-center">
        <div class="w-14 h-14 mx-auto mb-4 rounded-full bg-[#F43F5E]/20 text-[#F43F5E] flex items-center justify-center text-2xl font-bold">!</div>
        <h1 class="text-xl font-bold mb-2">Competition Session Ended &amp; Locked by Committee</h1>
        <p class="text-sm text-[#94A3B8] mb-6">This competition session has concluded or expired. Problem statements, hints, and archived leaderboards are restricted to the Judging Committee.</p>
        <a href="index.php?logout=1" class="inline-block px-5 py-2.5 rounded-lg bg-[#FF9900] text-[#0B0F19] font-semibold text-sm">Return to Sign In</a>
      </div>
    </body>
    </html>
    <?php
    exit;
}

// Fetch active modules + unlocked hints for this participant
$modStmt = $pdo->prepare("
    SELECT m.*, em.weight_percent
    FROM event_modules em
    JOIN modules m ON m.id = em.module_id
    WHERE em.event_id = ? AND em.is_active = 1
    ORDER BY m.module_code ASC
");
$modStmt->execute([$eventId]);
$modules = $modStmt->fetchAll();

$uhStmt = $pdo->prepare("SELECT module_id, challenge_id, hint_id FROM unlocked_hints WHERE event_id = ? AND participant_id = ?");
$uhStmt->execute([$eventId, $pid]);
$unlockedMap = [];
foreach ($uhStmt->fetchAll() as $uh) {
    $unlockedMap[$uh['module_id']][$uh['challenge_id'] . ':' . $uh['hint_id']] = true;
}

$parsedModules = [];
foreach ($modules as $m) {
    $mid = (int)$m['id'];
    $parsed = parse_module_readme($m['folder_name'], $unlockedMap[$mid] ?? []);
    $parsedModules[] = [
        'id' => $mid,
        'module_code' => $m['module_code'],
        'module_type' => $m['module_type'],
        'theme_title' => $m['theme_title'],
        'weight_percent' => (int)$m['weight_percent'],
        'public_markdown' => $parsed['public_markdown'],
        'challenges' => $parsed['challenges']
    ];
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= htmlspecialchars($ev['title']) ?> — Live Arena</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <script src="https://cdn.jsdelivr.net/npm/marked/marked.min.js"></script>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500;700&display=swap" rel="stylesheet">
  <style>
    :root[data-theme="dark"] {
      --bg: #0B0F19;
      --surface: #161E2D;
      --surface-alt: #1E293B;
      --border: #2A364F;
      --text: #F8FAFC;
      --muted: #94A3B8;
      --cyan: #00E5FF;
    }
    :root[data-theme="light"] {
      --bg: #F1F5F9;
      --surface: #FFFFFF;
      --surface-alt: #F8FAFC;
      --border: #CBD5E1;
      --text: #0F172A;
      --muted: #475569;
      --cyan: #0284C7;
    }
    body {
      font-family: 'Inter', sans-serif;
      background-color: var(--bg);
      color: var(--text);
      transition: background-color 0.2s, color 0.2s;
    }
    .mono { font-family: 'JetBrains Mono', monospace; font-variant-numeric: tabular-nums; }
    .card { background-color: var(--surface); border: 1px solid var(--border); }
    .no-select { user-select: none; -webkit-user-select: none; }
    .watermark {
      position: fixed; inset: 0; pointer-events: none; z-index: 40;
      opacity: 0.045; overflow: hidden; display: flex; flex-wrap: wrap;
      align-content: space-around; justify-content: space-around;
      transform: rotate(-24deg) scale(1.3);
    }
    .markdown-body h1 { font-size: 1.25rem; font-weight: 700; margin-bottom: 0.75rem; color: #FF9900; }
    .markdown-body h2 { font-size: 1.05rem; font-weight: 700; margin-top: 1.25rem; margin-bottom: 0.5rem; color: var(--cyan); }
    .markdown-body p, .markdown-body li { font-size: 0.875rem; line-height: 1.6; color: var(--text); margin-bottom: 0.5rem; }
    .markdown-body ul { list-style: disc; padding-left: 1.25rem; margin-bottom: 0.75rem; }
    .markdown-body code { font-family: 'JetBrains Mono', monospace; font-size: 0.8rem; padding: 0.15rem 0.35rem; border-radius: 4px; background: var(--surface-alt); border: 1px solid var(--border); }
    @media print {
      body { display: none !important; }
    }
  </style>
</head>
<body class="min-h-screen">
  <!-- Dynamic Diagonal Watermark -->
  <div class="watermark" id="watermark-layer"></div>

  <!-- Non-blocking Proctor Notice Toast -->
  <div id="proctor-toast" class="hidden fixed bottom-4 right-4 z-50 max-w-sm px-4 py-3 rounded-xl bg-[#F59E0B]/20 border border-[#F59E0B] text-xs font-medium shadow-lg">
    Notice: Unusual session or network activity has been recorded for proctor review.
  </div>

  <!-- Sticky Top Command Header (~64px) -->
  <header class="sticky top-0 z-30 h-16 px-4 lg:px-6 card border-t-0 border-x-0 flex items-center justify-between gap-4">
    <div class="flex items-center gap-3 min-w-0">
      <div class="w-9 h-9 rounded-lg bg-[#FF9900] text-[#0B0F19] font-bold flex items-center justify-center shrink-0">LKS</div>
      <div class="truncate">
        <h1 class="text-sm lg:text-base font-bold truncate"><?= htmlspecialchars($ev['title']) ?></h1>
        <p class="text-xs text-[var(--muted)] truncate">Participant: <span class="mono font-semibold"><?= htmlspecialchars($_SESSION['participant_name']) ?> (<?= htmlspecialchars($_SESSION['participant_code']) ?>)</span></p>
      </div>
    </div>

    <div class="hidden md:flex items-center gap-2 px-3 py-1 rounded-full bg-[#10B981]/15 border border-[#10B981]/40 text-[#10B981] text-xs font-semibold">
      <span class="w-2 h-2 rounded-full bg-[#10B981] animate-pulse"></span>
      Live Sync (5s)
    </div>

    <div class="flex items-center gap-3 shrink-0">
      <div class="px-3 py-1.5 rounded-lg bg-[var(--surface-alt)] border border-[var(--border)] text-right">
        <div class="text-[10px] uppercase tracking-wider text-[var(--muted)]">Time Remaining</div>
        <div id="countdown-timer" class="mono text-sm font-bold text-[#FF9900]">--:--:--</div>
      </div>
      <button onclick="toggleTheme()" id="theme-btn" class="px-3 py-2 rounded-lg border border-[var(--border)] bg-[var(--surface-alt)] text-xs font-semibold hover:border-[#FF9900]">
        Light Mode
      </button>
      <a href="index.php?logout=1" class="px-3 py-2 rounded-lg border border-[var(--border)] text-xs font-semibold text-[#F43F5E] hover:bg-[#F43F5E]/10">Sign Out</a>
    </div>
  </header>

  <!-- Main 12-Column Grid (8:4 Split) -->
  <main class="max-w-[1600px] mx-auto p-4 lg:p-6 grid grid-cols-1 lg:grid-cols-12 gap-6">
    <!-- Left Zone (8 Columns): Live Gamified Leaderboard -->
    <section class="lg:col-span-8 space-y-6">
      <!-- Top 3 Podium -->
      <div id="podium-grid" class="grid grid-cols-1 md:grid-cols-3 gap-4"></div>

      <!-- Interactive Mission Board Table -->
      <div class="card rounded-2xl overflow-hidden">
        <div class="px-5 py-4 border-b border-[var(--border)] flex items-center justify-between">
          <div>
            <h2 class="text-base font-bold">Live Mission Board</h2>
            <p class="text-xs text-[var(--muted)]">Click any participant name to inspect per-challenge breakdown</p>
          </div>
          <span id="last-sync-text" class="mono text-xs text-[var(--muted)]">Syncing...</span>
        </div>
        <div class="overflow-x-auto">
          <table class="w-full text-left text-sm">
            <thead class="bg-[var(--surface-alt)] text-[var(--muted)] text-xs uppercase">
              <tr id="leaderboard-head">
                <th class="px-4 py-3">Rank</th>
                <th class="px-4 py-3">Participant</th>
                <th class="px-4 py-3 text-right">Total Score</th>
              </tr>
            </thead>
            <tbody id="leaderboard-body" class="divide-y divide-[var(--border)]"></tbody>
          </table>
        </div>
      </div>
    </section>

    <!-- Right Zone (4 Columns): Mission Briefing, Active Modules & Challenge Hints -->
    <aside class="lg:col-span-4 space-y-6">
      <!-- Module Weight Distribution Bar -->
      <div class="card rounded-2xl p-4">
        <div class="flex items-center justify-between mb-2">
          <span class="text-xs font-bold uppercase tracking-wider text-[var(--muted)]">Module Weight Distribution</span>
          <span class="mono text-xs text-[var(--muted)]">100% Total</span>
        </div>
        <div class="h-3 w-full rounded-full overflow-hidden flex bg-[var(--surface-alt)]">
          <?php
          $colors = ['#FF9900', '#00E5FF', '#10B981', '#F59E0B'];
          foreach ($parsedModules as $idx => $pm):
              $c = $colors[$idx % count($colors)];
          ?>
            <div style="width: <?= $pm['weight_percent'] ?>%; background: <?= $c ?>;" title="<?= htmlspecialchars($pm['theme_title']) ?> (<?= $pm['weight_percent'] ?>%)"></div>
          <?php endforeach; ?>
        </div>
        <div class="flex flex-wrap gap-3 mt-2">
          <?php foreach ($parsedModules as $idx => $pm): $c = $colors[$idx % count($colors)]; ?>
            <div class="flex items-center gap-1.5 text-xs">
              <span class="w-2.5 h-2.5 rounded-full" style="background: <?= $c ?>;"></span>
              <span><?= htmlspecialchars($pm['theme_title']) ?> (<span class="mono"><?= $pm['weight_percent'] ?>%</span>)</span>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- Module Tabs & Spec Sheet -->
      <div class="card rounded-2xl overflow-hidden no-select">
        <div class="flex overflow-x-auto border-b border-[var(--border)] bg-[var(--surface-alt)]" id="module-tabs">
          <?php foreach ($parsedModules as $idx => $pm): ?>
            <button onclick="selectModule(<?= $idx ?>)" id="mod-tab-<?= $idx ?>" class="px-4 py-3 text-xs font-bold whitespace-nowrap border-b-2 <?= $idx === 0 ? 'border-[#FF9900] text-[#FF9900]' : 'border-transparent text-[var(--muted)]' ?>">
              <?= htmlspecialchars($pm['theme_title']) ?>
            </button>
          <?php endforeach; ?>
        </div>
        <div id="module-readme" class="p-5 markdown-body max-h-[420px] overflow-y-auto"></div>
      </div>

      <!-- Per-Challenge Interactive Hint Cards -->
      <div class="card rounded-2xl p-5">
        <h3 class="text-sm font-bold mb-1">Per-Challenge Hints</h3>
        <p class="text-xs text-[var(--muted)] mb-4">Unlocking a hint deducts points immediately from your module score.</p>
        <div id="module-hints" class="space-y-4"></div>
      </div>
    </aside>
  </main>

  <!-- Participant Drill-Down Modal -->
  <div id="drilldown-modal" class="hidden fixed inset-0 z-50 bg-black/70 flex items-center justify-center p-4">
    <div class="card rounded-2xl max-w-3xl w-full max-h-[85vh] overflow-y-auto p-6">
      <div class="flex items-center justify-between mb-4">
        <div>
          <h3 id="modal-p-name" class="text-lg font-bold"></h3>
          <p id="modal-p-sub" class="text-xs text-[var(--muted)] mono"></p>
        </div>
        <button onclick="closeModal()" class="px-3 py-1.5 rounded-lg border border-[var(--border)] text-xs font-semibold">Close</button>
      </div>
      <div id="modal-p-body" class="space-y-4"></div>
    </div>
  </div>

  <script>
    const MODULES_DATA = <?= json_encode($parsedModules, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
    const PARTICIPANT_NAME = <?= json_encode($_SESSION['participant_name']) ?>;
    let currentModIdx = 0;
    let latestLeaderboard = [];

    // Theme Switcher
    function applyTheme(theme) {
      document.documentElement.setAttribute('data-theme', theme);
      localStorage.setItem('lks_theme', theme);
      document.getElementById('theme-btn').textContent = theme === 'dark' ? 'Light Mode' : 'Dark Mode';
    }
    function toggleTheme() {
      const cur = document.documentElement.getAttribute('data-theme') || 'dark';
      applyTheme(cur === 'dark' ? 'light' : 'dark');
    }
    applyTheme(localStorage.getItem('lks_theme') || 'dark');

    // Dynamic Watermark
    (function renderWatermark() {
      const layer = document.getElementById('watermark-layer');
      const stamp = `${PARTICIPANT_NAME} • ${new Date().toISOString().slice(0,10)}`;
      for (let i = 0; i < 18; i++) {
        const el = document.createElement('div');
        el.className = 'mono text-xs font-bold px-8 py-6';
        el.textContent = stamp;
        layer.appendChild(el);
      }
    })();

    // Module & Hints Renderer
    function selectModule(idx) {
      currentModIdx = idx;
      MODULES_DATA.forEach((_, i) => {
        const btn = document.getElementById(`mod-tab-${i}`);
        if (btn) {
          btn.className = i === idx
            ? 'px-4 py-3 text-xs font-bold whitespace-nowrap border-b-2 border-[#FF9900] text-[#FF9900]'
            : 'px-4 py-3 text-xs font-bold whitespace-nowrap border-b-2 border-transparent text-[var(--muted)]';
        }
      });
      const mod = MODULES_DATA[idx];
      if (!mod) {
        document.getElementById('module-readme').innerHTML = '<p class="text-xs text-[var(--muted)]">No active modules assigned.</p>';
        document.getElementById('module-hints').innerHTML = '';
        return;
      }
      document.getElementById('module-readme').innerHTML = marked.parse(mod.public_markdown || '');
      renderHints(mod);
    }

    function renderHints(mod) {
      const container = document.getElementById('module-hints');
      if (!mod.challenges || mod.challenges.length === 0) {
        container.innerHTML = '<p class="text-xs text-[var(--muted)]">No hints configured for this module.</p>';
        return;
      }
      container.innerHTML = mod.challenges.map(ch => `
        <div class="p-3 rounded-xl bg-[var(--surface-alt)] border border-[var(--border)]">
          <div class="text-xs font-bold text-[#00E5FF] mb-2">${escapeHtml(ch.challenge_name)}</div>
          <div class="space-y-2">
            ${ch.hints.map(h => h.unlocked ? `
              <div class="p-2.5 rounded-lg bg-[#10B981]/10 border border-[#10B981]/30 text-xs">
                <div class="font-semibold text-[#10B981] mb-1">${escapeHtml(h.title)} <span class="mono">(-${h.penalty} pts)</span></div>
                <div class="text-[var(--text)]">${marked.parseInline(h.content || '')}</div>
              </div>
            ` : `
              <button onclick="unlockHint(${mod.id}, '${ch.challenge_id}', '${h.hint_id}', ${h.penalty})"
                class="w-full flex items-center justify-between px-3 py-2 rounded-lg border border-[#F59E0B]/40 bg-[#F59E0B]/10 hover:bg-[#F59E0B]/20 text-xs font-semibold text-[#F59E0B] transition">
                <span>Unlock ${escapeHtml(h.title)}</span>
                <span class="mono">-${h.penalty} pts</span>
              </button>
            `).join('')}
          </div>
        </div>
      `).join('');
    }

    async function unlockHint(moduleId, challengeId, hintId, penalty) {
      if (!confirm(`Warning: Unlocking this hint will permanently deduct ${penalty} points from your module score. Continue?`)) return;
      const res = await fetch('api_unlock_hint.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ module_id: moduleId, challenge_id: challengeId, hint_id: hintId })
      });
      const data = await res.json();
      if (data.success) {
        const mod = MODULES_DATA.find(m => m.id === moduleId);
        const ch = mod.challenges.find(c => c.challenge_id === challengeId);
        const h = ch.hints.find(x => x.hint_id === hintId);
        h.unlocked = true;
        h.content = data.hint.content;
        renderHints(mod);
        fetchLeaderboard();
      }
    }

    // Leaderboard Polling (5s)
    async function fetchLeaderboard() {
      try {
        const res = await fetch('api_leaderboard.php');
        const data = await res.json();
        if (data.event && data.event.status === 'FINISHED') {
          location.reload();
          return;
        }
        updateTimer(data.event ? data.event.remaining_seconds : 0);
        latestLeaderboard = data.leaderboard || [];
        renderPodium(latestLeaderboard.slice(0, 3));
        renderTable(data.modules || [], latestLeaderboard);
        document.getElementById('last-sync-text').textContent = `Updated ${new Date().toLocaleTimeString()}`;
      } catch (e) {}
    }

    function updateTimer(sec) {
      const el = document.getElementById('countdown-timer');
      const h = String(Math.floor(sec / 3600)).padStart(2, '0');
      const m = String(Math.floor((sec % 3600) / 60)).padStart(2, '0');
      const s = String(sec % 60).padStart(2, '0');
      el.textContent = `${h}:${m}:${s}`;
      el.classList.toggle('text-[#F43F5E]', sec > 0 && sec <= 600);
    }

    function renderPodium(top3) {
      const colors = ['border-[#FF9900]', 'border-[#94A3B8]', 'border-[#B45309]'];
      document.getElementById('podium-grid').innerHTML = top3.map((p, i) => `
        <div class="card rounded-2xl p-4 border-t-4 ${colors[i]}">
          <div class="flex items-center justify-between mb-1">
            <span class="mono text-xs font-bold text-[#FF9900]">RANK #${p.rank}</span>
            <span class="mono text-lg font-bold ${p.total_score < 0 ? 'text-[#F43F5E]' : 'text-[#10B981]'}">${p.total_score}%</span>
          </div>
          <div class="font-bold text-sm truncate">${escapeHtml(p.full_name)}</div>
          <div class="text-xs text-[var(--muted)] truncate">${escapeHtml(p.school_org || p.participant_code)}</div>
        </div>
      `).join('');
    }

    function renderTable(modules, rows) {
      const head = document.getElementById('leaderboard-head');
      head.innerHTML = `
        <th class="px-4 py-3">Rank</th>
        <th class="px-4 py-3">Participant</th>
        ${modules.map(m => `<th class="px-4 py-3 text-right">${escapeHtml(m.theme_title)}</th>`).join('')}
        <th class="px-4 py-3 text-right">Last Milestone</th>
        <th class="px-4 py-3 text-right">Total Score</th>
      `;
      const body = document.getElementById('leaderboard-body');
      body.innerHTML = rows.map(p => `
        <tr class="hover:bg-[var(--surface-alt)]/60 transition">
          <td class="px-4 py-3 mono font-bold">#${p.rank}</td>
          <td class="px-4 py-3">
            <button onclick="openModal(${p.participant_id})" class="text-left font-semibold hover:text-[#FF9900] underline-offset-2 hover:underline">
              ${escapeHtml(p.full_name)}
            </button>
            <div class="mono text-[11px] text-[var(--muted)]">${escapeHtml(p.participant_code)}</div>
          </td>
          ${p.modules.map(m => `
            <td class="px-4 py-3 text-right mono">
              <div class="font-bold ${m.net_score < 0 ? 'text-[#F43F5E]' : ''}">${m.percentage}%</div>
              <div class="text-[11px] text-[var(--muted)]">${m.net_score} pts</div>
            </td>
          `).join('')}
          <td class="px-4 py-3 text-right mono text-xs text-[var(--muted)]">${p.last_score_at || '—'}</td>
          <td class="px-4 py-3 text-right mono font-bold ${p.total_score < 0 ? 'text-[#F43F5E]' : 'text-[#10B981]'}">${p.total_score}%</td>
        </tr>
      `).join('');
    }

    function openModal(pid) {
      const p = latestLeaderboard.find(x => x.participant_id === pid);
      if (!p) return;
      document.getElementById('modal-p-name').textContent = p.full_name;
      document.getElementById('modal-p-sub').textContent = `${p.participant_code} • Total: ${p.total_score}%`;
      document.getElementById('modal-p-body').innerHTML = p.modules.map(m => `
        <div class="p-4 rounded-xl bg-[var(--surface-alt)] border border-[var(--border)]">
          <div class="flex items-center justify-between mb-3">
            <div class="font-bold text-sm">${escapeHtml(m.theme_title)}</div>
            <span class="px-2.5 py-1 rounded-full text-xs mono font-bold bg-[#10B981]/15 text-[#10B981]">
              ${m.solved_count} / ${m.total_challenges} Challenges Solved
            </span>
          </div>
          <table class="w-full text-xs">
            <thead class="text-[var(--muted)] border-b border-[var(--border)]">
              <tr><th class="py-1.5 text-left">Challenge</th><th class="py-1.5 text-right">Points</th><th class="py-1.5 text-right">Status</th></tr>
            </thead>
            <tbody class="divide-y divide-[var(--border)]">
              ${(m.challenges || []).map(c => `
                <tr>
                  <td class="py-2">${escapeHtml(c.challenge_name)}</td>
                  <td class="py-2 text-right mono">${c.earned_points} / ${c.max_points}</td>
                  <td class="py-2 text-right mono font-bold ${c.status === 'SOLVED' ? 'text-[#10B981]' : 'text-[#F59E0B]'}">${c.status}</td>
                </tr>
              `).join('') || '<tr><td colspan="3" class="py-2 text-[var(--muted)]">Awaiting first crawl...</td></tr>'}
            </tbody>
          </table>
          <div class="mt-2 text-xs text-[var(--muted)] mono">Hints Unlocked: ${m.hints_unlocked} • Penalty Applied: -${m.hint_penalty} pts</div>
        </div>
      `).join('');
      document.getElementById('drilldown-modal').classList.remove('hidden');
    }
    function closeModal() { document.getElementById('drilldown-modal').classList.add('hidden'); }

    function escapeHtml(str) {
      return String(str || '').replace(/[&<>"']/g, s => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[s]));
    }

    // Passive Non-Blocking Proctor Beacon & Anti-Print/Copy Guards
    async function sendBeacon(eventType, details = '') {
      try {
        const res = await fetch('security_beacon.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ event_type: eventType, details })
        });
        const data = await res.json();
        if (data.anomaly_recorded) {
          const toast = document.getElementById('proctor-toast');
          toast.classList.remove('hidden');
          setTimeout(() => toast.classList.add('hidden'), 6000);
        }
      } catch (e) {}
    }

    document.addEventListener('keydown', e => {
      if ((e.ctrlKey || e.metaKey) && ['p', 's', 'u'].includes(e.key.toLowerCase())) {
        e.preventDefault();
        sendBeacon('PRINT_ATTEMPT', `Blocked shortcut Ctrl+${e.key.toUpperCase()}`);
      }
      if (e.key === 'PrintScreen') {
        sendBeacon('PRINT_ATTEMPT', 'PrintScreen key pressed');
      }
    });

    selectModule(0);
    fetchLeaderboard();
    setInterval(fetchLeaderboard, 5000);
    sendBeacon('HEARTBEAT');
    setInterval(() => sendBeacon('HEARTBEAT'), 30000);
  </script>
</body>
</html>
