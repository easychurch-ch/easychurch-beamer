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

require_once(__DIR__ . '/lib/pjlink.class.php');
require_once(__DIR__ . '/lib/functions.php');

/** Log ausserhalb des Web-Ordners (Temp-Ordner oder <dataDir> aus der Konfiguration) */
function cronSetDefaultsLogDir() {
    global $config;
    return functionDataDir(isset($config) ? $config : null);
}

function cronSetDefaultsWriteLog($payload) {
    $logDirectory = cronSetDefaultsLogDir();

    $startedAt = isset($payload['startedAt']) ? $payload['startedAt'] : date(DateTime::ATOM);
    $lines = array();
    $lines[] = str_repeat('=', 80);
    $lines[] = '[' . $startedAt . '] cronsetdefaults gestartet' .
        (!empty($payload['dryRun']) ? ' (DRY RUN)' : '');
    if (isset($payload['allowedWindow'])) {
        $lines[] = 'Zeitfenster: ' . $payload['allowedWindow'] .
            (isset($payload['timezone']) ? ' ' . $payload['timezone'] : '');
    }

    if (isset($payload['projectors'])) {
        $lines[] = 'Projektoren:';
        foreach ($payload['projectors'] as $device) {
            $lines[] = sprintf(
                '  [%s] %s (%s): %s',
                strtoupper($device['status']),
                $device['name'],
                $device['host'],
                $device['message']
            );
        }
    }
    if (isset($payload['audioAmplifiers'])) {
        $lines[] = 'Audio-Verstaerker:';
        foreach ($payload['audioAmplifiers'] as $device) {
            $lines[] = sprintf(
                '  [%s] %s (%s): %s',
                strtoupper($device['status']),
                $device['name'],
                $device['host'],
                $device['message']
            );
        }
    }

    if (isset($payload['message'])) {
        $lines[] = 'Hinweis: ' . $payload['message'];
    }
    if (isset($payload['error'])) {
        $lines[] = 'Fehler: ' . $payload['error'];
    }
    $lines[] = 'Ergebnis: ' . strtoupper(isset($payload['status']) ? $payload['status'] : 'ERROR') .
        (isset($payload['failureCount']) ? ' (Fehler: ' . $payload['failureCount'] . ')' : '');
    if (isset($payload['finishedAt'])) {
        $lines[] = 'Beendet: ' . $payload['finishedAt'];
    }

    return @file_put_contents(
        $logDirectory . '/cronsetdefaults.log',
        implode(PHP_EOL, $lines) . PHP_EOL,
        FILE_APPEND | LOCK_EX
    ) !== false;
}

function cronSetDefaultsOutput($payload, $exitCode) {
    $payload['logFile'] = cronSetDefaultsLogDir() . '/cronsetdefaults.log';
    if (!cronSetDefaultsWriteLog($payload)) {
        $payload['logError'] = 'Logdatei konnte nicht geschrieben werden.';
    }
    if (PHP_SAPI !== 'cli' && $exitCode !== 0) {
        if ($exitCode === 2) {
            http_response_code(403);
        } elseif ($exitCode === 3) {
            http_response_code(409);
        } else {
            http_response_code(500);
        }
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    exit($exitCode);
}

function cronSetDefaultsPowerOff($beamer, $config, $dryRun) {
    $name = trim("".$beamer->name);
    $host = trim("".$beamer->host);
    $status = functionGetBeamerStatusPayload($beamer, true, $config);
    $stateCode = isset($status['stateCode']) ? $status['stateCode'] : null;

    if ($stateCode === null) {
        return array('name' => $name, 'host' => $host, 'status' => 'error', 'message' => 'Power-Status konnte nicht gelesen werden.');
    }
    if ($stateCode !== '1' && $stateCode !== '3') {
        return array('name' => $name, 'host' => $host, 'status' => 'skipped', 'message' => 'Projektor ist bereits aus oder in der Abkuehlung.');
    }
    if ($dryRun) {
        return array('name' => $name, 'host' => $host, 'status' => 'would-change', 'message' => 'Projektor wuerde ausgeschaltet.');
    }

    $pjlink = new PJLink(functionGetPjlinkClass($beamer, $config));
    $pjlink->setDevice($host, trim("".$beamer->password));
    if ($pjlink->powerOff() !== false) {
        return array('name' => $name, 'host' => $host, 'status' => 'changed', 'message' => 'Projektor per PJLink ausgeschaltet.');
    }
    if (functionSetWebPowerState($host, false)) {
        return array('name' => $name, 'host' => $host, 'status' => 'changed', 'message' => 'Projektor per HTTP-Fallback ausgeschaltet.');
    }
    return array('name' => $name, 'host' => $host, 'status' => 'error', 'message' => 'Ausschalten per PJLink und HTTP fehlgeschlagen.');
}

function cronSetDefaultsAudio($beamer, $source, $volume, $dryRun) {
    $amplifier = $beamer->audioAmplifier;
    $name = trim("".$amplifier->name);
    $host = trim("".$amplifier->host);
    $status = functionGetAudioStatusPayload($beamer, true);
    if (!$status['online']) {
        return array('name' => $name, 'host' => $host, 'status' => 'error', 'message' => 'LinkPlay-Status konnte nicht gelesen werden.');
    }

    $sourceNeedsChange = $status['currentSource'] !== $source;
    // Ein Quellenwechsel kann die vorherige Lautstaerke asynchron
    // ueberschreiben. Danach muss die Ziellautstaerke immer erneut gesetzt werden.
    $volumeNeedsChange = $sourceNeedsChange || $status['volume'] === null || intval($status['volume']) !== $volume;
    if (!$sourceNeedsChange && !$volumeNeedsChange) {
        return array('name' => $name, 'host' => $host, 'status' => 'skipped', 'message' => 'Audioquelle und Lautstaerke entsprechen bereits den Standardwerten.');
    }
    if ($dryRun) {
        return array(
            'name' => $name,
            'host' => $host,
            'status' => 'would-change',
            'message' => 'Audioquelle und/oder Lautstaerke wuerden zurueckgesetzt.',
        );
    }

    $errors = array();
    $changes = array();
    if ($sourceNeedsChange) {
        if (functionSetLinkPlaySource($host, $source)) {
            $changes[] = 'Audioquelle auf Line In gesetzt';
            usleep(1500000);
        } else {
            $errors[] = 'Audioquelle konnte nicht gesetzt werden';
        }
    }
    if ($volumeNeedsChange) {
        if (functionSetLinkPlayVolume($host, $volume)) {
            $changes[] = 'Lautstaerke auf ' . $volume . ' Prozent gesetzt';
        } else {
            $errors[] = 'Lautstaerke konnte nicht gesetzt werden';
        }
    }

    if (count($errors) === 0) {
        usleep(500000);
        $verifiedStatus = functionGetAudioStatusPayload($beamer, true);
        $sourceIsCorrect = $verifiedStatus['online'] && $verifiedStatus['currentSource'] === $source;
        $volumeIsCorrect = $verifiedStatus['online'] && intval($verifiedStatus['volume']) === $volume;

        if (!$volumeIsCorrect) {
            usleep(1000000);
            if (functionSetLinkPlayVolume($host, $volume)) {
                usleep(500000);
                $verifiedStatus = functionGetAudioStatusPayload($beamer, true);
                $sourceIsCorrect = $verifiedStatus['online'] && $verifiedStatus['currentSource'] === $source;
                $volumeIsCorrect = $verifiedStatus['online'] && intval($verifiedStatus['volume']) === $volume;
                if ($volumeIsCorrect) {
                    $changes[] = 'Lautstaerke nach Verifikation erneut gesetzt';
                }
            }
        }

        if (!$sourceIsCorrect) {
            $errors[] = 'Audioquelle wurde nach dem Setzen nicht als Line In bestaetigt';
        }
        if (!$volumeIsCorrect) {
            $errors[] = 'Lautstaerke wurde nach dem Setzen nicht als ' . $volume . ' Prozent bestaetigt';
        }
    }

    if (count($errors) > 0) {
        return array(
            'name' => $name,
            'host' => $host,
            'status' => 'error',
            'message' => implode('; ', array_merge($changes, $errors)) . '.',
        );
    }
    return array('name' => $name, 'host' => $host, 'status' => 'changed', 'message' => implode('; ', $changes) . '.');
}

$config = functionGetConfig();
$defaults = $config->cronDefaults;
$timezoneName = trim("".$defaults->timezone);
try {
    $timezone = new DateTimeZone($timezoneName);
} catch (Exception $exception) {
    cronSetDefaultsOutput(array('error' => 'Ungueltige Zeitzone in cronDefaults: ' . $timezoneName), 4);
}

$now = new DateTime('now', $timezone);
$hour = intval($now->format('G'));
$startHour = intval($defaults->allowedStartHour);
$endHour = intval($defaults->allowedEndHour);
$dryRun = isset($argv) && in_array('--dry-run', $argv, true);

$result = array(
    'startedAt' => $now->format(DateTime::ATOM),
    'timezone' => $timezoneName,
    'dryRun' => $dryRun,
    'allowedWindow' => sprintf('%02d:00-%02d:00', $startHour, $endHour),
    'projectors' => array(),
    'audioAmplifiers' => array(),
);

$insideAllowedWindow = $startHour < $endHour
    ? ($hour >= $startHour && $hour < $endHour)
    : ($hour >= $startHour || $hour < $endHour);
if (!$insideAllowedWindow) {
    $result['status'] = 'blocked';
    $result['message'] = 'Ausserhalb des erlaubten Zeitfensters; keine Geraete wurden veraendert.';
    cronSetDefaultsOutput($result, 2);
}

$lockHandle = fopen(sys_get_temp_dir() . '/beamer-cronsetdefaults.lock', 'c');
if ($lockHandle === false || !flock($lockHandle, LOCK_EX | LOCK_NB)) {
    $result['status'] = 'blocked';
    $result['message'] = 'Ein weiterer Nachtlauf ist bereits aktiv.';
    cronSetDefaultsOutput($result, 3);
}

$audioSource = trim("".$defaults->audioSource);
$audioVolume = max(0, min(100, intval($defaults->audioVolume)));
$failureCount = 0;
foreach ($config->devices->children() as $beamer) {
    $projectorResult = cronSetDefaultsPowerOff($beamer, $config, $dryRun);
    $result['projectors'][] = $projectorResult;
    if ($projectorResult['status'] === 'error') {
        $failureCount++;
    }

    if (isset($beamer->audioAmplifier) && trim("".$beamer->audioAmplifier->host) !== '') {
        $audioResult = cronSetDefaultsAudio($beamer, $audioSource, $audioVolume, $dryRun);
        $result['audioAmplifiers'][] = $audioResult;
        if ($audioResult['status'] === 'error') {
            $failureCount++;
        }
    }
}

$result['status'] = $failureCount === 0 ? 'success' : 'partial-failure';
$result['failureCount'] = $failureCount;
$result['finishedAt'] = (new DateTime('now', $timezone))->format(DateTime::ATOM);
flock($lockHandle, LOCK_UN);
fclose($lockHandle);
cronSetDefaultsOutput($result, $failureCount === 0 ? 0 : 1);
