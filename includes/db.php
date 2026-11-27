<?php
// /var/www/lks/includes/db.php
require_once __DIR__ . '/config.php';

function get_db(): PDO {
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $dbDir = dirname(DB_PATH);
    if (!is_dir($dbDir)) {
        mkdir($dbDir, 0775, true);
    }

    $pdo = new PDO('sqlite:' . DB_PATH);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA journal_mode = WAL;');
    $pdo->exec('PRAGMA foreign_keys = ON;');
    $pdo->exec('PRAGMA busy_timeout = 5000;');

    init_schema($pdo);
    return $pdo;
}

function init_schema(PDO $pdo): void {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS admins (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT UNIQUE NOT NULL,
            password_hash TEXT NOT NULL,
            display_name TEXT NOT NULL,
            created_at TEXT DEFAULT (datetime('now'))
        );

        CREATE TABLE IF NOT EXISTS events (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            title TEXT NOT NULL,
            tier TEXT NOT NULL DEFAULT 'Regency',
            event_date TEXT NOT NULL,
            status TEXT NOT NULL DEFAULT 'UPCOMING',
            is_visible INTEGER NOT NULL DEFAULT 1,
            duration_minutes INTEGER NOT NULL DEFAULT 180,
            started_at TEXT DEFAULT NULL,
            created_at TEXT DEFAULT (datetime('now'))
        );

        CREATE TABLE IF NOT EXISTS participants (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            event_id INTEGER NOT NULL,
            participant_code TEXT NOT NULL,
            full_name TEXT NOT NULL,
            school_org TEXT DEFAULT '',
            access_key TEXT NOT NULL DEFAULT '',
            secret_key TEXT NOT NULL DEFAULT '',
            session_token TEXT NOT NULL DEFAULT '',
            aws_region TEXT NOT NULL DEFAULT 'us-east-1',
            aws_account_id TEXT DEFAULT '',
            last_ip TEXT DEFAULT '',
            last_ua TEXT DEFAULT '',
            last_seen_at TEXT DEFAULT NULL,
            created_at TEXT DEFAULT (datetime('now')),
            UNIQUE(event_id, participant_code),
            FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS modules (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            module_code TEXT UNIQUE NOT NULL,
            module_type TEXT NOT NULL,
            theme_title TEXT NOT NULL,
            folder_name TEXT NOT NULL,
            created_at TEXT DEFAULT (datetime('now'))
        );

        CREATE TABLE IF NOT EXISTS event_modules (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            event_id INTEGER NOT NULL,
            module_id INTEGER NOT NULL,
            weight_percent INTEGER NOT NULL DEFAULT 50,
            is_active INTEGER NOT NULL DEFAULT 1,
            UNIQUE(event_id, module_id),
            FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
            FOREIGN KEY (module_id) REFERENCES modules(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS challenge_scores (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            event_id INTEGER NOT NULL,
            participant_id INTEGER NOT NULL,
            module_id INTEGER NOT NULL,
            challenge_id TEXT NOT NULL,
            challenge_name TEXT NOT NULL,
            max_points INTEGER NOT NULL DEFAULT 0,
            earned_points INTEGER NOT NULL DEFAULT 0,
            status TEXT NOT NULL DEFAULT 'PENDING',
            details TEXT DEFAULT '',
            updated_at TEXT DEFAULT (datetime('now')),
            UNIQUE(event_id, participant_id, module_id, challenge_id),
            FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
            FOREIGN KEY (participant_id) REFERENCES participants(id) ON DELETE CASCADE,
            FOREIGN KEY (module_id) REFERENCES modules(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS unlocked_hints (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            event_id INTEGER NOT NULL,
            participant_id INTEGER NOT NULL,
            module_id INTEGER NOT NULL,
            challenge_id TEXT NOT NULL,
            hint_id TEXT NOT NULL,
            penalty_points INTEGER NOT NULL DEFAULT 0,
            unlocked_at TEXT DEFAULT (datetime('now')),
            UNIQUE(event_id, participant_id, module_id, challenge_id, hint_id),
            FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
            FOREIGN KEY (participant_id) REFERENCES participants(id) ON DELETE CASCADE,
            FOREIGN KEY (module_id) REFERENCES modules(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS security_alerts (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            event_id INTEGER NOT NULL,
            participant_id INTEGER NOT NULL,
            category TEXT NOT NULL,
            severity TEXT NOT NULL DEFAULT 'WARNING',
            details TEXT NOT NULL,
            ip_address TEXT DEFAULT '',
            user_agent TEXT DEFAULT '',
            created_at TEXT DEFAULT (datetime('now')),
            FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
            FOREIGN KEY (participant_id) REFERENCES participants(id) ON DELETE CASCADE
        );
    ");

    // Seed default admin if none exists
    $adminCount = (int)$pdo->query("SELECT COUNT(*) FROM admins")->fetchColumn();
    if ($adminCount === 0) {
        $stmt = $pdo->prepare("INSERT INTO admins (username, password_hash, display_name) VALUES (?, ?, ?)");
        $stmt->execute(['admin', password_hash('lks2027admin', PASSWORD_DEFAULT), 'Chief Judge']);
    }

    // Seed default event if none exists
    $eventCount = (int)$pdo->query("SELECT COUNT(*) FROM events")->fetchColumn();
    if ($eventCount === 0) {
        $today = date('Y-m-d');
        $stmt = $pdo->prepare("INSERT INTO events (title, tier, event_date, status, is_visible, duration_minutes, started_at) VALUES (?, ?, ?, 'ACTIVE', 1, 180, datetime('now'))");
        $stmt->execute(['LKS Cloud Computing Kab. Purbalingga Tahun 2027', 'Regency', $today]);
    }
}
