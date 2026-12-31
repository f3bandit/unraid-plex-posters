<?php
/* Plex Poster Fixer: buttons on the settings page (run now, dry run, pick a match, keep a match, log).
 * Copyright (C) 2026 f3bandit. MIT License. */
header('Content-Type: application/json');
$php = 'php /usr/local/emhttp/plugins/plex.posters/scripts/plexposters.php';
$flash = '/boot/config/plugins/plex.posters';
$rk = preg_replace('/[^0-9]/', '', $_POST['rk'] ?? '');
$guid = $_POST['guid'] ?? '';
switch ($_POST['do'] ?? '') {
  case 'run': case 'dry': case 'full':
    $arg = ['run' => 'run', 'dry' => 'run --dry --full', 'full' => 'run --full'][$_POST['do']];
    exec("nohup $php $arg > /tmp/plex.posters.out 2>&1 &");
    echo json_encode(['ok' => true]); break;
  case 'match':
    if ($rk === '' || !preg_match('#^[a-z]+://[A-Za-z0-9._/-]+$#', $guid)) { echo json_encode(['ok' => false]); break; }
    $name = trim((string)($_POST['name'] ?? '')); $year = preg_replace('/[^0-9]/', '', $_POST['year'] ?? '');
    exec("$php match $rk " . escapeshellarg($guid) . ' ' . escapeshellarg($name) . ' ' . escapeshellarg($year) . ' 2>&1', $o, $rc);
    echo json_encode(['ok' => $rc === 0, 'out' => implode("\n", $o)]); break;
  case 'keep':
    if ($rk === '') { echo json_encode(['ok' => false]); break; }
    exec("$php keep $rk 2>&1", $o, $rc);
    echo json_encode(['ok' => $rc === 0]); break;
  case 'search':
    $title = trim((string)($_POST['title'] ?? '')); $year = preg_replace('/[^0-9]/', '', $_POST['year'] ?? '');
    if ($rk === '' || $title === '') { echo '[]'; break; }
    exec("$php search $rk " . escapeshellarg($title) . ($year !== '' ? " $year" : '') . ' 2>/dev/null', $o);
    echo implode('', $o) ?: '[]'; break;
  case 'status':
    exec('pgrep -f "[p]lexposters.php run"', $p);
    $state = json_decode((string)@file_get_contents("$flash/state.json"), true) ?: [];
    $dry = json_decode((string)@file_get_contents("$flash/report-dry.json"), true);
    echo json_encode(['running' => (bool)$p, 'out' => (string)@file_get_contents('/tmp/plex.posters.out'),
                      'review' => $state['review'] ?? [], 'last' => $state['last'] ?? null,
                      'report' => json_decode((string)@file_get_contents("$flash/report.json"), true), 'dry' => $dry]);
    break;
  default: echo json_encode(['ok' => false]);
}
