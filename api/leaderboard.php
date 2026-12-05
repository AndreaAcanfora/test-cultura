<?php
/**
 * Restituisce la top 5 dei risultati salvati.
 * Restituisce due classifiche separate (adattiva e manuale).
 */

define('ENTRY_POINT', true);
require_once __DIR__ . '/../.config.php';
require_once __DIR__ . '/_leaderboard.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

$contents = is_file(LEADERBOARD_FILE) ? @file_get_contents(LEADERBOARD_FILE) : false;
$list = $contents ? json_decode($contents, true) : null;
if (!is_array($list)) $list = [];

echo json_encode(lb_summary($list), JSON_UNESCAPED_UNICODE);
