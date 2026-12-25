<?php
/**
 * Nachtlauf fuer sichere Standardwerte.
 *
 * Aufruf durch den Synology-Aufgabenplaner, taeglich um 03:00 Uhr:
 *   php /volume1/web/beamer/cronsetdefaults.php
 */

if (PHP_SAPI !== 'cli') {
    header('Content-Type: application/json; charset=utf-8');
    $remoteAddress = isset($_SERVER['REMOTE_ADDR']) ? "".$_SERVER['REMOTE_ADDR'] : '';
    $serverAddress = isset($_SERVER['SERVER_ADDR']) ? "".$_SERVER['SERVER_ADDR'] : '';
    $allowedAddresses = array('127.0.0.1', '::1');
    if ($serverAddress !== '') {
        $allowedAddresses[] = $serverAddress;
    }
    if (!in_array($remoteAddress, $allowedAddresses, true)) {
        http_response_code(403);
        echo json_encode(array('error' => 'HTTP-Aufruf ist nur direkt vom NAS erlaubt.'));
        exit;
    }
}

require_once(__DIR__ . '/lib/nightly.php');

list($result, $exitCode) = cronSetDefaultsRun(isset($argv) && in_array('--dry-run', $argv, true));
if (PHP_SAPI !== 'cli' && $exitCode !== 0) {
    if ($exitCode === 2) {
        http_response_code(403);
    } elseif ($exitCode === 3) {
        http_response_code(409);
    } else {
        http_response_code(500);
    }
}
echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit($exitCode);
