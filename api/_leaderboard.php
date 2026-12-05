<?php
/**
 * Leaderboard ranking shared by leaderboard.php and save-result.php.
 */

if (!defined('ENTRY_POINT')) {
    http_response_code(403);
    exit;
}

if (!defined('LEADERBOARD_FILE')) define('LEADERBOARD_FILE', __DIR__ . '/../data/leaderboard.json');
const LEADERBOARD_MODES = ['adattiva', 'manuale'];
const LEADERBOARD_TOP = 5;
const LEADERBOARD_MAX_ENTRIES = 500;   // cap on the stored file
const LEADERBOARD_KEEP_BEST = 50;      // per mode, never dropped by the cap

/**
 * Composite leaderboard score (0-100).
 * Bonus: open = 1.0, multiple choice = 0.8 (also for old records without answerType).
 */
function lb_score(array $e): int {
    $score      = isset($e['score']) ? (int)$e['score'] : 0;
    $avgDiff    = isset($e['avgDiff']) ? (int)$e['avgDiff'] : 0;
    $spec       = isset($e['spec']) ? (int)$e['spec'] : 50;
    $bonus      = (($e['answerType'] ?? 'multiple') === 'open') ? 1.0 : 0.8;
    $multiplier = 0.5 + ($avgDiff / 200.0) + ($spec / 200.0);
    $lb = ($score * $multiplier * $bonus) / 1.5;
    return (int)round(max(0, min(100, $lb)));
}

/** Higher lbScore first; on ties the older entry wins. */
function lb_compare(array $a, array $b): int {
    $la = $a['lbScore'] ?? 0;
    $lb = $b['lbScore'] ?? 0;
    if ($la !== $lb) return $lb - $la;
    return ($a['timestamp'] ?? 0) - ($b['timestamp'] ?? 0);
}

/** Entries of one mode, with lbScore, best first. */
function lb_ranked(array $list, string $mode): array {
    $out = [];
    foreach ($list as $e) {
        if (!is_array($e) || ($e['mode'] ?? '') !== $mode) continue;
        $e['lbScore'] = lb_score($e);
        $out[] = $e;
    }
    usort($out, 'lb_compare');
    return $out;
}

/** {adattiva: {top5, total}, manuale: {top5, total}} */
function lb_summary(array $list): array {
    $out = [];
    foreach (LEADERBOARD_MODES as $mode) {
        $ranked = lb_ranked($list, $mode);
        $out[$mode] = ['top5' => array_slice($ranked, 0, LEADERBOARD_TOP), 'total' => count($ranked)];
    }
    return $out;
}

/**
 * Caps the stored list at LEADERBOARD_MAX_ENTRIES without losing the best
 * results: the top LEADERBOARD_KEEP_BEST of each mode always stay, the rest
 * of the room goes to the most recent entries. Original order is preserved.
 */
function lb_trim(array $list): array {
    $list = array_values($list);
    if (count($list) <= LEADERBOARD_MAX_ENTRIES) return $list;

    $keep = [];
    foreach (LEADERBOARD_MODES as $mode) {
        $ranked = [];
        foreach ($list as $i => $e) {
            if (is_array($e) && ($e['mode'] ?? '') === $mode) $ranked[$i] = $e + ['lbScore' => lb_score($e)];
        }
        uasort($ranked, 'lb_compare');
        foreach (array_slice(array_keys($ranked), 0, LEADERBOARD_KEEP_BEST) as $i) $keep[$i] = true;
    }
    for ($i = count($list) - 1; $i >= 0 && count($keep) < LEADERBOARD_MAX_ENTRIES; $i--) {
        $keep[$i] = true;
    }
    ksort($keep);
    return array_values(array_intersect_key($list, $keep));
}

/**
 * Reads the stored list under a shared lock: save-result.php truncates and
 * rewrites the file under an exclusive lock, so an unlocked read could see
 * it empty or half written.
 */
function lb_read(): array {
    $fp = is_file(LEADERBOARD_FILE) ? @fopen(LEADERBOARD_FILE, 'r') : false;
    if (!$fp) return [];
    flock($fp, LOCK_SH);
    $list = json_decode((string)stream_get_contents($fp), true);
    flock($fp, LOCK_UN);
    fclose($fp);
    return is_array($list) ? $list : [];
}
