<?php
/**
 * Nachtlauf: Projektoren ausschalten, Audio-Verstaerker auf die Standardwerte setzen.
 * Aufruf ueber cronsetdefaults.php (Aufgabenplaner) oder hooks/task.php (easychurch, plugin.json «tasks»).
 */

require_once(__DIR__ . '/pjlink.class.php');
require_once(__DIR__ . '/functions.php');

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

/** Protokolliert den Lauf. @return array [Ergebnis, Exit-Code] */
function cronSetDefaultsFinish($payload, $exitCode) {
    $payload['logFile'] = cronSetDefaultsLogDir() . '/cronsetdefaults.log';
    if (!cronSetDefaultsWriteLog($payload)) {
        $payload['logError'] = 'Logdatei konnte nicht geschrieben werden.';
    }
    return array($payload, $exitCode);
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

/**
 * Exit-Code: 0 = in Ordnung, 1 = einzelne Geraete mit Fehler, 2 = ausserhalb des Zeitfensters, 3 = laeuft schon, 4 = Konfiguration.
 * @return array [Ergebnis, Exit-Code]
 */
function cronSetDefaultsRun($dryRun = false) {
    global $config;
    $config = functionGetConfig();
    $defaults = $config->cronDefaults;
    $timezoneName = trim("".$defaults->timezone);
    try {
        $timezone = new DateTimeZone($timezoneName);
    } catch (Exception $exception) {
        return cronSetDefaultsFinish(array('error' => 'Ungueltige Zeitzone in cronDefaults: ' . $timezoneName), 4);
    }

    $now = new DateTime('now', $timezone);
    $hour = intval($now->format('G'));
    $startHour = intval($defaults->allowedStartHour);
    $endHour = intval($defaults->allowedEndHour);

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
        return cronSetDefaultsFinish($result, 2);
    }

    $lockHandle = fopen(sys_get_temp_dir() . '/beamer-cronsetdefaults.lock', 'c');
    if ($lockHandle === false || !flock($lockHandle, LOCK_EX | LOCK_NB)) {
        $result['status'] = 'blocked';
        $result['message'] = 'Ein weiterer Nachtlauf ist bereits aktiv.';
        return cronSetDefaultsFinish($result, 3);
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
    return cronSetDefaultsFinish($result, $failureCount === 0 ? 0 : 1);
}

/** Kurze Meldung fuer easychurch. @return array [Code, Meldungen] */
function cronSetDefaultsSummary($result, $exitCode) {
    if ($exitCode === 3) {
        return array(0, array('Der Nachtlauf war schon aktiv.'));
    }
    if ($exitCode > 1) {
        return array(1, array(isset($result['error']) ? $result['error'] : $result['message']));
    }
    $count = array('changed' => 0, 'skipped' => 0);
    $failed = array();
    foreach (array_merge($result['projectors'], $result['audioAmplifiers']) as $device) {
        if ($device['status'] === 'error') {
            $failed[] = $device['name'];
        } elseif (isset($count[$device['status']])) {
            $count[$device['status']]++;
        }
    }
    $messages = array('Geräte umgestellt: ' . $count['changed'] . ', schon richtig: ' . $count['skipped'] . '.');
    if ($failed) {
        array_unshift($messages, 'Fehler bei: ' . implode(', ', $failed) . '.');
    }
    return array($exitCode, $messages);
}
