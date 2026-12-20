<?php
/**
 * config-check.php
 *
 * Prueft den Konfigurationstext (XML), bevor er gespeichert wird: ein Tippfehler darf die ganze App nicht lahmlegen.
 */

/**
 * @return array array(Fehlerliste, Warnliste, Anzahl Projektoren)
 */
function functionCheckConfigXml($xml) {
    $errors = array();
    $warnings = array();
    $count = 0;
    $xml = (string)$xml;
    if (trim($xml) === '') {
        return array(array('Die Konfiguration ist leer.'), array(), 0);
    }
    if (strlen($xml) > 262144) {
        return array(array('Die Konfiguration ist zu gross (höchstens 256 KB).'), array(), 0);
    }
    $previous = libxml_use_internal_errors(true);
    libxml_clear_errors();
    $doc = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NONET);
    if ($doc === false) {
        foreach (libxml_get_errors() as $error) {
            $errors[] = 'XML-Fehler in Zeile ' . $error->line . ': ' . trim($error->message);
            if (count($errors) >= 5) {
                break;
            }
        }
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        return array($errors ? $errors : array('Das ist kein gültiges XML.'), array(), 0);
    }
    libxml_use_internal_errors($previous);
    if ($doc->getName() !== 'setting') {
        return array(array('Das Wurzelelement muss <setting> heissen.'), array(), 0);
    }
    if (!isset($doc->devices)) {
        return array(array('Es fehlt der Abschnitt <devices>.'), array(), 0);
    }
    $names = array();
    foreach ($doc->devices->children() as $beamer) {
        $count++;
        $name = trim('' . $beamer->name);
        $label = $name !== '' ? '«' . $name . '»' : 'Projektor ' . $count;
        if ($beamer->getName() !== 'beamer') {
            $errors[] = $label . ': Unter <devices> sind nur <beamer>-Einträge erlaubt.';
            continue;
        }
        if (!preg_match('/^[A-Za-z0-9ÄÖÜäöü][A-Za-z0-9ÄÖÜäöü _.\-]{0,39}$/u', $name)) {
            $errors[] = $label . ': Der Name fehlt oder enthält unerlaubte Zeichen (erlaubt: Buchstaben, Ziffern, Leerzeichen, - _ .; höchstens 40).';
        } elseif (isset($names[$name])) {
            $errors[] = $label . ': Der Name kommt mehrfach vor.';
        }
        $names[$name] = true;
        if (!functionIsValidHost('' . $beamer->host)) {
            $errors[] = $label . ': Die Adresse (host) fehlt oder ist ungültig.';
        }
        if (trim('' . $beamer->password) === 'CHANGE-ME') {
            $warnings[] = $label . ': Das Passwort steht noch auf CHANGE-ME.';
        }
        $codes = array();
        foreach ($beamer->source as $source) {
            $code = '' . $source->code;
            if (!preg_match('/^[0-9A-Za-z]{2}$/', $code)) {
                $errors[] = $label . ': Quellcode «' . $code . '» ist ungültig (zwei Zeichen, z. B. 31).';
            } elseif (isset($codes[$code])) {
                $warnings[] = $label . ': Quellcode ' . $code . ' kommt mehrfach vor.';
            }
            $codes[$code] = true;
        }
        if (isset($beamer->audioAmplifier)) {
            $amp = $beamer->audioAmplifier;
            if (trim('' . $amp->host) !== '' && !functionIsValidHost('' . $amp->host)) {
                $errors[] = $label . ': Die Adresse des Verstärkers ist ungültig.';
            }
            $min = isset($amp->minVolume) ? '' . $amp->minVolume : '0';
            $max = isset($amp->maxVolume) ? '' . $amp->maxVolume : '100';
            if (!ctype_digit($min) || !ctype_digit($max) || (int)$min > (int)$max || (int)$max > 100) {
                $errors[] = $label . ': Lautstärke min/max muss 0 bis 100 sein, min höchstens so gross wie max.';
            }
        }
    }
    if ($count === 0) {
        $errors[] = 'Es ist kein Projektor eingetragen.';
    }
    return array($errors, $warnings, $count);
}

/** Hostname oder IP-Adresse, keine URL und keine Sonderzeichen (geht in Verbindungsaufbau und Adresszeilen) */
function functionIsValidHost($host) {
    $host = trim($host);
    return $host !== '' && strlen($host) <= 253 && preg_match('/^[A-Za-z0-9]([A-Za-z0-9.\-]*[A-Za-z0-9])?$/', $host) === 1;
}

/**
 * Speichert die Konfiguration (Plugin: config.xml im Datenordner). Die bisherige Datei bleibt als config.xml.bak-<Zeit>
 * erhalten, die letzten fuenf werden behalten.
 */
function functionSaveConfigXml($xml) {
    $file = functionConfigPath();
    $dir = dirname($file);
    if (is_file($file)) {
        @copy($file, $file . '.bak-' . gmdate('Ymd-His'));
        $backups = glob($file . '.bak-*') ?: array();
        sort($backups);
        foreach (array_slice($backups, 0, max(0, count($backups) - 5)) as $old) {
            @unlink($old);
        }
    }
    $tmp = $dir . '/config.xml.tmp-' . bin2hex(random_bytes(4));
    if (file_put_contents($tmp, $xml, LOCK_EX) === false) {
        return false;
    }
    return rename($tmp, $file);
}
