<?php
// /var/www/lks/includes/module_parser.php
require_once __DIR__ . '/config.php';

function parse_module_readme(string $folderName, array $unlockedHintMap = []): array {
    $readmePath = MODULES_DIR . '/' . basename($folderName) . '/README.md';
    if (!file_exists($readmePath)) {
        return [
            'public_markdown' => "# Module Documentation Not Found\n\n`README.md` is missing for `$folderName`.",
            'challenges' => []
        ];
    }

    $raw = file_get_contents($readmePath);
    $challenges = [];

    // Extract <!-- CHALLENGE: ch1 | NAME: VPC & Subnets | HINTS_START --> ... <!-- HINTS_END -->
    $pattern = '/<!--\s*CHALLENGE:\s*([a-zA-Z0-9_-]+)(?:\s*\|\s*NAME:\s*([^|>]+?))?\s*\|\s*HINTS_START\s*-->(.*?)<!--\s*HINTS_END\s*-->/s';

    $publicMarkdown = preg_replace_callback($pattern, function ($matches) use (&$challenges, $unlockedHintMap) {
        $chId = trim($matches[1]);
        $chName = !empty($matches[2]) ? trim($matches[2]) : strtoupper($chId);
        $block = $matches[3];

        $hints = [];
        $hintPattern = '/<!--\s*HINT:\s*([a-zA-Z0-9_-]+)\s*\|\s*PENALTY:\s*(\d+)\s*\|\s*TITLE:\s*([^>]+?)\s*-->(.*?)<!--\s*HINT_END\s*-->/s';
        if (preg_match_all($hintPattern, $block, $hMatches, PREG_SET_ORDER)) {
            foreach ($hMatches as $hm) {
                $hintId = trim($hm[1]);
                $penalty = (int)$hm[2];
                $title = trim($hm[3]);
                $body = trim($hm[4]);
                $key = $chId . ':' . $hintId;
                $isUnlocked = !empty($unlockedHintMap[$key]);

                $hints[] = [
                    'hint_id' => $hintId,
                    'title' => $title,
                    'penalty' => $penalty,
                    'unlocked' => $isUnlocked,
                    'content' => $isUnlocked ? $body : null
                ];
            }
        }

        $challenges[] = [
            'challenge_id' => $chId,
            'challenge_name' => $chName,
            'hints' => $hints
        ];

        return ''; // Strip hint block from public markdown
    }, $raw);

    return [
        'public_markdown' => trim($publicMarkdown),
        'challenges' => $challenges
    ];
}
