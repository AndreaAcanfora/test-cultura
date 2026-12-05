<?php
/**
 * Salva un risultato del quiz nello storico (data/leaderboard.json).
 *
 * Dal browser arriva solo il nome: punteggio, difficoltà e configurazione si
 * calcolano dal quiz in sessione, con i punteggi assegnati da grade-batch.
 */

define('ENTRY_POINT', true);
require_once __DIR__ . '/../.config.php';
require_once __DIR__ . '/_run.php';
require_once __DIR__ . '/_leaderboard.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$body = file_get_contents('php://input');
$data = json_decode($body, true);
if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid payload']);
    exit;
}

// Validazione e sanificazione
$nome = isset($data['nome']) ? trim((string)$data['nome']) : '';
$nome = preg_replace('/\s+/u', ' ', $nome);
$nome = mb_substr($nome, 0, 30, 'UTF-8');
if ($nome === '') {
    http_response_code(400);
    echo json_encode(['error' => 'Nome obbligatorio']);
    exit;
}

$run = run_get();
if ($run === null) json_error(409, 'Nessun quiz da salvare.');
if ($run['saved']) json_error(409, 'Risultato già salvato.');
$served = $run['served'];
if (count($served) === 0 || (count($served) < $run['cfg']['qcount'] && !$run['exhausted'])) {
    json_error(409, 'Quiz non completato.');
}
$weighted = 0;
$totalWeight = 0;
foreach ($served as $id => $diff) {
    if (!isset($run['graded'][$id])) json_error(409, 'Quiz non completato.');
    $weighted += $run['graded'][$id]['score'] * $diff;
    $totalWeight += $diff;
}
$score = $totalWeight > 0 ? (int)round($weighted / $totalWeight) : 0;
$avgDiff = (int)round($totalWeight / count($served));
$mode = $run['cfg']['mode'];
$qcount = count($served);
$spec = $run['cfg']['spec'];
$levelReached = $mode === 'adattiva' ? $run['maxLevel'] : '';
$answerType = $run['cfg']['answerType'];

$entry = [
    'nome'       => $nome,
    'score'      => $score,
    'mode'       => $mode,
    'qcount'     => $qcount,
    'spec'       => $spec,
    'avgDiff'    => $avgDiff,
    'level'      => $levelReached,
    'answerType' => $answerType,
    'timestamp'  => time(),
];

// Lettura/scrittura con lock
$file = LEADERBOARD_FILE;
$dir = dirname($file);
if (!is_dir($dir)) @mkdir($dir, 0755, true);

$fp = fopen($file, 'c+');
if (!$fp) {
    http_response_code(500);
    echo json_encode(['error' => 'Cannot open storage']);
    exit;
}

if (!flock($fp, LOCK_EX)) {
    fclose($fp);
    http_response_code(500);
    echo json_encode(['error' => 'Lock failed']);
    exit;
}

$contents = stream_get_contents($fp);
$list = json_decode($contents, true);
if (!is_array($list)) $list = [];

$list[] = $entry;

// Mantieni solo le ultime 500 voci per non far crescere il file all'infinito
if (count($list) > 500) {
    $list = array_slice($list, -500);
}

ftruncate($fp, 0);
rewind($fp);
fwrite($fp, json_encode($list, JSON_UNESCAPED_UNICODE));
fflush($fp);
flock($fp, LOCK_UN);
fclose($fp);

$run['saved'] = true;
run_put($run);

$sameMode = lb_ranked($list, $mode);
$position = null;
foreach ($sameMode as $i => $r) {
    if ($r['timestamp'] === $entry['timestamp'] && $r['nome'] === $entry['nome'] && $r['score'] === $entry['score']) {
        $position = $i + 1;
        break;
    }
}

// Restituisce entrambe le classifiche per refresh frontend
echo json_encode([
    'ok' => true,
    'mode' => $mode,
    'position' => $position,
    'totalSameMode' => count($sameMode),
    'leaderboard' => lb_summary($list),
], JSON_UNESCAPED_UNICODE);
