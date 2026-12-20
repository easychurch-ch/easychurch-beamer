<?php

/**
 * function.php
 *
 * Funktionen für Beamer
 *
 * @author     René Zimmerli
 * @copyright  2020 René Zimmerli
 * @license    http://www.php.net/license/3_0.txt  PHP License 3.0
 * @version    1.0
 */

require_once __DIR__ . '/platform.php';

/**
 * Pfad der Konfigurationsdatei.
 * Eigenstaendig: config.local.php (PHP-Datei mit dem XML-Text, damit sie nicht oeffentlich abrufbar ist;
 * der NAS-Webserver ignoriert .htaccess). Plugin: config.xml im Datenordner (ausserhalb des Web-Ordners, in der
 * App bearbeitbar). Vorlage: config.example.php.
 */
function functionConfigPath() {
    return functionIsPlugin() ? functionPluginDataDir() . '/config.xml' : dirname(__DIR__) . '/config.local.php';
}

/**
 * functionGetConfig
 * Liest die Config aus dem XML ein
 */
function functionGetConfig() {
    $configPath = functionConfigPath();
    $c = false;
    if (is_file($configPath)) {
        if (functionIsPlugin()) {
            $xml = file_get_contents($configPath);
        } else {
            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($configPath, true);
            }
            $xml = require $configPath;
        }
        if (is_string($xml)) {
            $c = @simplexml_load_string($xml);
        }
    }
    if ($c === false) {
        error_log('Beamer: ' . basename($configPath) . ' fehlt oder ist ungueltig (Vorlage: config.example.php)');
        if (PHP_SAPI !== 'cli') {
            http_response_code(503);
            header('Content-Type: text/plain; charset=utf-8');
        }
        exit('Die Seite ist noch nicht eingerichtet. Bitte beim Administrator melden.');
    }
    return $c;
}

/**
 * Ordner fuer Log-Dateien, ausserhalb des Web-Ordners (der Webserver auf dem NAS ignoriert .htaccess).
 * Standard: Temp-Ordner des Systems, ueberschreibbar mit <dataDir> in der Konfiguration.
 */
function functionDataDir($config = null) {
    if (functionIsPlugin()) {
        return functionPluginDataDir();
    }
    $dir = ($config !== null && isset($config->dataDir) && trim("".$config->dataDir) !== '')
        ? rtrim(trim("".$config->dataDir), '/\\')
        : rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'beamer-' . substr(hash('sha256', dirname(__DIR__)), 0, 10);
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    return $dir;
}

// Fehler nie im Browser zeigen, sondern ins Log
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', functionDataDir() . '/php-error.log');

/**
 * Gestaltung der eigenen Gemeinde, nicht im Repository: Logo als img/logo.png (weiss, ca. 3:1),
 * Fusszeile und Hinweis fuer Unberechtigte in der Konfiguration. Fehlt das Logo, steht der Seitentitel da.
 * Eigenstaendig laesst sich das Logo mit <showLogo>false</showLogo> ausblenden. Im Plugin zeigt das Portal
 * Logo und Hauptmenue, die App selbst zeigt dann kein Logo.
 */
function functionShowLogo($config) {
    if (functionIsPlugin()) {
        return false;
    }
    $value = ($config !== null && isset($config->showLogo)) ? strtolower(trim("".$config->showLogo)) : '';
    return !in_array($value, array('false', '0', 'nein', 'no', 'off'), true);
}

function functionBrandHtml($config, $width, $height) {
    $title = ($config !== null && isset($config->pageTitle) && trim("".$config->pageTitle) !== '') ? trim("".$config->pageTitle) : 'Projektor Manager';
    $file = dirname(__DIR__) . '/img/logo.png';
    if (is_file($file) && functionShowLogo($config)) {
        return '<img src="img/logo.png?v=' . filemtime($file) . '" alt="' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8')
            . '" width="' . (int)$width . '" height="' . (int)$height . '">';
    }
    return '<span class="brand-text">' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</span>';
}

/** Seiten der App fuer das Menue. Die Konfiguration sieht nur, wer das Recht admin hat. */
function functionNavPages() {
    $pages = array(
        'index.php' => 'Projektoren',
        'audio.php' => 'Audio-Steuerung',
        'index.php#doku' => 'Dokumentation',
    );
    if (functionCan('admin')) {
        $pages['settings.php'] = 'Konfiguration';
    }
    return $pages;
}

function functionNavLinksHtml($current) {
    $html = '';
    foreach (functionNavPages() as $href => $label) {
        $html .= '<li><a href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '"' . ($href === $current ? ' aria-current="page"' : '') . '>'
            . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</a></li>';
    }
    return $html;
}

/** Attribut fuer <html>: im Plugin ohne Seitenleiste, mit Menue oben */
function functionModeAttr() {
    return ' data-mode="' . (functionIsPlugin() ? 'plugin' : 'standalone') . '"';
}

/**
 * Seitenleiste (nur eigenstaendig) und Kopfzeile. Im Plugin steht das Menue waagrecht in der Kopfzeile,
 * ohne Logo, weil das Portal schon Logo und Hauptmenue zeigt.
 */
function functionShellTopHtml($config, $current) {
    $plugin = functionIsPlugin();
    $html = '';
    if (!$plugin) {
        $html .= '<aside class="sidebar" aria-label="Seitenleiste">'
            . '<a class="brand" href="./" aria-label="Zur Startseite">' . functionBrandHtml($config, 170, 53) . '</a>'
            . '<nav aria-label="Navigation"><ul>' . functionNavLinksHtml($current) . '</ul></nav></aside>' . "\n";
    }
    $html .= '<div class="content">' . "\n" . '<header class="topbar">';
    if ($plugin) {
        $html .= '<nav class="topnav" aria-label="Navigation"><ul>' . functionNavLinksHtml($current) . '</ul></nav><div class="tools">';
    } else {
        $other = $current === 'audio.php' ? array('index.php', 'Projektoren') : array('audio.php', 'Audio');
        $html .= '<a class="brand-m" href="./" aria-label="Zur Startseite">' . functionBrandHtml($config, 109, 34) . '</a>'
            . '<div class="tools"><a class="page-link" href="' . $other[0] . '">' . $other[1] . '</a>';
    }
    $html .= '<button type="button" class="tool" id="toggle-layout" data-tip="Ansicht wechseln" aria-label="Ansicht wechseln">'
        . '<svg class="ic-to-desktop" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/></svg>'
        . '<svg class="ic-to-mobile" viewBox="0 0 24 24" aria-hidden="true"><rect x="7" y="2.5" width="10" height="19" rx="2"/><path d="M11 18.5h2"/></svg>'
        . '</button>'
        . '<button type="button" class="tool" id="toggle-theme" data-tip="Design wechseln" aria-label="Design wechseln">'
        . '<svg class="ic-to-dark" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 14.5A8 8 0 0 1 9.5 4 8 8 0 1 0 20 14.5z"/></svg>'
        . '<svg class="ic-to-light" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>'
        . '</button></div></header>' . "\n";
    return $html;
}

function functionFooterHtml($config) {
    $text = ($config !== null && isset($config->footer)) ? trim("".$config->footer) : '';
    return $text === '' ? '' : '<footer>' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</footer>' . "\n";
}

/** Hinweis im eigenstaendigen Betrieb, wenn jemand ausserhalb der erlaubten Adressen bedienen will */
function functionUnauthorizedHint($config) {
    $text = ($config !== null && isset($config->unauthorizedHint)) ? trim("".$config->unauthorizedHint) : '';
    return $text !== '' ? $text : 'Um die Projektoren zu bedienen, musst du im internen Netz der Gemeinde sein.';
}

/** Symbol im Browser-Tab: eigenes img/icon.png der Gemeinde, sonst das neutrale img/icon.svg */
function functionIconHtml() {
    return is_file(dirname(__DIR__) . '/img/icon.png')
        ? '<link rel="icon" type="image/png" href="img/icon.png">' . "\n"
        : '<link rel="icon" type="image/svg+xml" href="img/icon.svg">' . "\n";
}

/** Anleitung fuer Chromecast, nur wenn die Gemeinde eine eigene Datei hinterlegt hat (nicht im Repository) */
function functionHasChromecastGuide() {
    return is_file(dirname(__DIR__) . '/chromecast_anleitung.pdf');
}

/** Sicherheits-Header fuer Seiten und JSON-Antworten */
function functionSendSecurityHeaders($isJson = false) {
    if (headers_sent()) {
        return;
    }
    // img-src offen: Cover-Bilder der Audio-Wiedergabe kommen von beliebigen Quellen
    // Im Portal wird die App im selben Ursprung eingebettet (Rahmen) und hat ein Formular (Konfiguration)
    $plugin = functionIsPlugin();
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: http: https:; style-src 'self'; "
        . "script-src 'self'; font-src 'self'; connect-src 'self'; base-uri 'none'; form-action " . ($plugin ? "'self'" : "'none'")
        . "; frame-ancestors " . ($plugin ? "'self'" : "'none'"));
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: ' . ($plugin ? 'SAMEORIGIN' : 'DENY'));
    header('Referrer-Policy: no-referrer');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: no-store');
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        header('Strict-Transport-Security: max-age=31536000');
    }
    if ($isJson) {
        header('Content-Type: application/json; charset=utf-8');
    }
}

/**
 * Schuetzt Aktions-Endpoints: nur POST, nur von der eigenen Seite (Pflicht-Header, den fremde
 * Webseiten ohne Vorabfrage nicht senden duerfen) und, falls vorhanden, mit passendem Origin.
 */
function functionRequireSameSitePost() {
    $ok = isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST'
        && isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest';
    if ($ok && !empty($_SERVER['HTTP_ORIGIN'])) {
        $originHost = parse_url($_SERVER['HTTP_ORIGIN'], PHP_URL_HOST);
        $hostHeader = isset($_SERVER['HTTP_HOST']) ? preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST']) : '';
        $ok = $originHost !== null && $originHost !== false && strcasecmp($originHost, $hostHeader) === 0;
    }
    if (!$ok) {
        http_response_code(403);
        echo json_encode(array('error' => 'Anfrage abgelehnt.'));
        exit;
    }
}

/** Prueft, ob ein Quellcode fuer diesen Beamer in der Konfiguration steht */
function functionIsConfiguredSource($beamer, $code) {
    foreach ($beamer->source as $quelle) {
        if ("".$quelle->code === $code && preg_match('/^[0-9A-Za-z]{2}$/', $code)) {
            return true;
        }
    }
    return false;
}

/** functionShowStatusAndAction
 *  Generiert die Anzeige für den Status eines Beamers
 */
function functionShowStatusAndAction($beamername,$beamer)
{
    $return = $beamer->getPowerState();
    switch($return){
        case '0':
            echo '<td>Aus</td><td><input type="submit" class="btn btn-success btn-sm" name="'.$beamername.'" value="Ein" /></td>';
            return false;
        case '1':
            echo '<td>Ein</td><td><input type="submit" class="btn btn-danger btn-sm" name="'.$beamername.'" value="Aus" /></td>';
            return true;
        case '2':
            echo '<td>Abkühlung</td><td>Kann bald wieder eingesschaltet werden.</td>';
            return false;
        case '3':
            echo '<td>Startphase</td><td>Der Beamer ist bald einsatzbereit.</td>';
            return false;
    }
    echo '</form>';
} 

/** functionFindBeamer
 * Sucht in der Config den Beamer mit dem uebergebenen Namen
 * @return SimpleXMLElement|null
 */
function functionFindBeamer($config, $beamername) {
    foreach ($config->devices->children() as $beamer) {
        if ("".$beamer->name === $beamername) {
            return $beamer;
        }
    }
    return null;
}

/** functionGetPjlinkClass
 * Liefert die konfigurierte PJLink-Klasse fuer einen Beamer.
 * Einzelne Beamer koennen die globale Einstellung ueberschreiben.
 */
function functionGetPjlinkClass($beamer, $config = null) {
    $classLevel = isset($beamer->pjlinkClass) && (string)$beamer->pjlinkClass !== ''
        ? intval($beamer->pjlinkClass)
        : ($config !== null && isset($config->pjlinkClass) ? intval($config->pjlinkClass) : 1);
    return ($classLevel === 2) ? 2 : 1;
}

/** functionIsAllowedToOperate
 * Prueft, ob die anfragende IP den Beamer bedienen darf.
 * Uebernimmt 1:1 die bisherige Logik aus index.php.
 */
function functionIsAllowedToOperate($ip, $allowedIP) {
    $ip = trim($ip);
    $allowedIP = trim($allowedIP);

    if ($ip === '' || $allowedIP === '') {
        return false;
    }

    foreach (explode(',', $allowedIP) as $allowedPrefix) {
        $allowedPrefix = trim($allowedPrefix);
        if ($allowedPrefix !== '' && stripos($ip, $allowedPrefix) === 0) {
            return true;
        }
    }
    return false;
}

/** functionProbePort
 * Prueft einen TCP-Port mit einem kurzen Verbindungsversuch.
 */
function functionProbePort($host, $port, $timeout = 0.35) {
    $errno = 0;
    $errstr = '';
    $socket = @fsockopen($host, $port, $errno, $errstr, $timeout);
    if ($socket) {
        fclose($socket);
        return true;
    }
    return false;
}

/** functionGetWebPowerState
 * Liest den Power-Zustand ueber den von NEC verwendeten HTTP-Request.
 * @return string|null '0' aus, '1' ein, null unbekannt
 */
function functionGetWebPowerState($host) {
    $url = 'http://' . $host . '/cgi-bin/pjctrl.cgi.elf?D=%06%00%BF%00%00%01%02';
    $context = stream_context_create(array(
        'http' => array(
            'method'        => 'POST',
            'content'       => '',
            'timeout'       => 0.7,
            'ignore_errors' => true,
            'header'        => "Cache-Control: no-cache\r\n",
        ),
    ));
    $response = @file_get_contents($url, false, $context);
    if ($response === false || $response === '') {
        return null;
    }

    $jsonResponse = preg_replace('/,\s*\]/', ']', trim($response));
    $values = json_decode($jsonResponse, true);
    if (!is_array($values)) {
        // Manche NEC-Firmware-Versionen liefern JSON als ASCII-Codes,
        // jeweils durch Leerzeichen getrennt, statt als normales JSON.
        $lines = preg_split('/\s+/', trim($response));
        $decoded = '';
        foreach ($lines as $line) {
            if ($line !== '' && ctype_digit($line)) {
                $decoded .= chr(intval($line));
            }
        }
        $values = json_decode(preg_replace('/,\s*\]/', ']', $decoded), true);
    }
    if (!is_array($values) || !isset($values[0]) || !isset($values[6])) {
        return null;
    }

    if (($values[0] & 0x80) !== 0) {
        return null;
    }

    return ((intval($values[6]) === 3) || (intval($values[6]) === 4)) ? '1' : '0';
}

/** functionGetWebErrorStatus
 * Liest den Fehlertext aus der NEC-Weboberflaeche.
 * @return string|null
 */
function functionGetWebErrorStatus($host) {
    $url = 'http://' . $host . '/cgi-bin/pjctrl.cgi.elf?D=%05%00%88%00%00%00';
    $context = stream_context_create(array(
        'http' => array(
            'method'        => 'POST',
            'content'       => '',
            'timeout'       => 0.7,
            'ignore_errors' => true,
        ),
    ));
    $response = @file_get_contents($url, false, $context);
    if ($response === false || $response === '') {
        return null;
    }

    $jsonResponse = preg_replace('/,\s*\]/', ']', trim($response));
    $values = json_decode($jsonResponse, true);
    if (!is_array($values)) {
        $lines = preg_split('/\s+/', trim($response));
        $decoded = '';
        foreach ($lines as $line) {
            if ($line !== '' && ctype_digit($line)) {
                $decoded .= chr(intval($line));
            }
        }
        $values = json_decode(preg_replace('/,\s*\]/', ']', $decoded), true);
    }
    if (!is_array($values) || !isset($values[0])) {
        return null;
    }

    if ((intval($values[0]) & 0x80) !== 0) {
        return null;
    }

    $errorBytes = array();
    for ($index = 5; $index <= 16; $index++) {
        $errorBytes[$index] = isset($values[$index]) ? intval($values[$index]) : 0;
    }
    $hasError = false;
    foreach ($errorBytes as $byte) {
        if ($byte !== 0) {
            $hasError = true;
            break;
        }
    }
    if (!$hasError) {
        return 'NORMAL OPERATION';
    }

    $messages = array();
    if (($errorBytes[5] & 0x01) !== 0) {
        $messages[] = 'LAMP COVER ERROR';
    }
    if (($errorBytes[5] & 0x02) !== 0 || ($errorBytes[7] & 0x04) !== 0) {
        $messages[] = 'TEMPERATURE ERROR';
    }
    if (($errorBytes[5] & 0x10) !== 0) {
        $messages[] = 'FAN ERROR';
    }
    if (($errorBytes[5] & 0x20) !== 0) {
        $messages[] = 'POWER ERROR';
    }
    if (($errorBytes[5] & 0x40) !== 0 || ($errorBytes[8] & 0x20) !== 0) {
        $messages[] = 'LAMP ERROR';
    }
    if (($errorBytes[5] & 0x80) !== 0) {
        $messages[] = 'LAMP END OF LIFE';
    }

    return count($messages) ? implode('; ', $messages) : 'NEC ERROR STATUS';
}

/** functionSetWebPowerState
 * Fallback fuer Power-Aktionen ueber die NEC-Websteuerung.
 * @return bool true bei bestaetigter HTTP-Antwort, sonst false
 */
function functionSetWebPowerState($host, $powerOn) {
    $requestData = $powerOn
        ? '%05%02%00%00%00%00'
        : '%05%02%01%00%00%00';
    $url = 'http://' . $host . '/cgi-bin/pjctrl.cgi.elf?D=' . $requestData;
    $context = stream_context_create(array(
        'http' => array(
            'method'        => 'POST',
            'content'       => '',
            'timeout'       => 2,
            'ignore_errors' => true,
            'header'        => "Cache-Control: no-cache\r\n",
        ),
    ));
    $response = @file_get_contents($url, false, $context);
    if ($response === false || $response === '') {
        return false;
    }

    $values = json_decode(trim($response), true);
    if (!is_array($values)) {
        $lines = preg_split('/\s+/', trim($response));
        $decoded = '';
        foreach ($lines as $line) {
            if ($line !== '' && ctype_digit($line)) {
                $decoded .= chr(intval($line));
            }
        }
        $values = json_decode($decoded, true);
    }

    return is_array($values) && isset($values[0]) && ((intval($values[0]) & 0x80) === 0);
}

/** functionGetBeamerStatusPayload
 * Fragt den Status (und bei eingeschaltetem Beamer die Quelle) per PJLink ab
 * und liefert ein Array, das direkt als JSON an das Frontend gesendet werden kann.
 */
function functionGetBeamerStatusPayload($beamer, $allowedToOperate, $config = null) {
    $beamername = "".($beamer->name);
    $host = "".($beamer->host);
    $pass = "".($beamer->password);

    $PJLinkBeamer = new PJLink(functionGetPjlinkClass($beamer, $config));
    $PJLinkBeamer->setDevice($host, $pass, 1);

    $payload = array(
        'beamer'           => $beamername,
        'host'             => $host,
        'allowedToOperate' => $allowedToOperate,
        'port80Open'       => false,
        'pjlinkPortOpen'   => false,
        'webUrl'           => 'http://' . $host,
        'online'           => false,
        'stateCode'        => null,
        'stateLabel'       => '',
        'action'           => null,
        'showSource'       => false,
        'currentInput'     => null,
        'sources'          => array(),
    );

    $payload['port80Open'] = functionProbePort($host, 80);
    $webStat = $payload['port80Open'] ? functionGetWebPowerState($host) : null;
    if ($webStat !== null) {
        $payload['online'] = true;
        $payload['stateCode'] = $webStat;
        $payload['statusSource'] = 'web';
        $payload['webErrorStatus'] = functionGetWebErrorStatus($host);
        $payload['stateLabel'] = $webStat === '1' ? 'Ein' : 'Aus';
        $payload['action'] = array(
            'operation' => $webStat === '1' ? 'Aus' : 'Ein',
            'label'     => $webStat === '1' ? 'Aus' : 'Ein',
            'style'     => $webStat === '1' ? 'danger' : 'success',
        );
        if ($webStat === '0') {
            return $payload;
        }

        $payload['showSource'] = true;
        $payload['pjlinkPortOpen'] = functionProbePort($host, 4352);
        if (!$payload['pjlinkPortOpen']) {
            return $payload;
        }

        $current_input = $PJLinkBeamer->getInput();
        $payload['currentInput'] = ($current_input !== false) ? $current_input : null;
        foreach ($beamer->source as $quelle) {
            if ("".$quelle->show === "true") {
                $payload['sources'][] = array(
                    'code'    => "".$quelle->code,
                    'name'    => "".$quelle->name,
                    'display' => "".$quelle->display,
                );
            }
        }
        return $payload;
    }

    $payload['pjlinkPortOpen'] = functionProbePort($host, 4352);
    if (!$payload['pjlinkPortOpen']) {
        $payload['stateLabel'] = 'Status unbekannt (PJLink nicht erreichbar)';
        return $payload;
    }

    $stat = $PJLinkBeamer->getPowerState();

    if ($stat === false) {
        $payload['online'] = false;
        $payload['stateLabel'] = 'Nicht erreichbar';
        return $payload;
    }

    $payload['online'] = true;
    $payload['stateCode'] = $stat;

    switch ($stat) {
        case '0':
            $payload['stateLabel'] = 'Aus';
            $payload['action'] = array(
                'operation' => 'Ein',
                'label'     => 'Ein',
                'style'     => $allowedToOperate ? 'success' : 'secondary',
            );
            break;
        case '1':
            $payload['stateLabel'] = 'Ein';
            $payload['action'] = array(
                'operation' => 'Aus',
                'label'     => 'Aus',
                'style'     => $allowedToOperate ? 'danger' : 'secondary',
            );
            $payload['showSource'] = true;
            break;
        case '2':
            $payload['stateLabel'] = 'Abkühlung';
            break;
        case '3':
            $payload['stateLabel'] = 'Startphase';
            break;
        default:
            $payload['stateLabel'] = 'Unbekannt';
    }

    if ($payload['showSource']) {
        $current_input = $PJLinkBeamer->getInput();
        $payload['currentInput'] = ($current_input !== false) ? $current_input : null;
        foreach ($beamer->source as $quelle) {
            if ("".$quelle->show === "true") {
                $payload['sources'][] = array(
                    'code'    => "".$quelle->code,
                    'name'    => "".$quelle->name,
                    'display' => "".$quelle->display,
                );
            }
        }
    }

    return $payload;
}

/** functionLinkPlayRequest
 * Fuehrt einen HTTP-API-Aufruf gegen einen LinkPlay-Verstaerker aus.
 */
function functionLinkPlayRequest($host, $command, $timeout = 1.5) {
    $url = 'http://' . $host . '/httpapi.asp?command=' . rawurlencode($command);
    $context = stream_context_create(array(
        'http' => array(
            'method'        => 'GET',
            'timeout'       => $timeout,
            'ignore_errors' => true,
            'header'        => "Cache-Control: no-cache\r\n",
        ),
    ));
    $response = @file_get_contents($url, false, $context);
    return $response === false ? null : trim($response);
}

/** functionDecodeLinkPlayText
 * Dekodiert die von LinkPlay hexadezimal gelieferten Metadaten.
 */
function functionDecodeLinkPlayText($value) {
    $value = trim("".$value);
    if ($value === '' || strlen($value) % 2 !== 0 || !ctype_xdigit($value)) {
        return $value;
    }
    $decoded = @hex2bin($value);
    return $decoded === false ? $value : $decoded;
}

/** functionGetLinkPlaySource
 * Ordnet den numerischen Player-Modus einer bedienbaren Quelle zu.
 */
function functionGetLinkPlaySource($mode) {
    switch (intval($mode)) {
        case 40:
            return 'line-in';
        case 41:
            return 'bluetooth';
        case 43:
            return 'optical';
        case 51:
            return 'PCUSB';
        default:
            return 'wifi';
    }
}

/** functionGetLinkPlaySources
 * Liefert die Standardquellen; Optical und USBDAC nur, wenn aktuell aktiv.
 */
function functionGetLinkPlaySources($currentSource) {
    $sources = array(
        array('code' => 'line-in', 'label' => 'Projektor (Line In)'),
        array('code' => 'bluetooth', 'label' => 'Bluetooth'),
        array('code' => 'wifi', 'label' => 'AirPlay/DLNA (NET)'),
    );
    if ($currentSource === 'PCUSB') {
        $sources[] = array('code' => 'PCUSB', 'label' => 'USBDAC');
    } elseif ($currentSource === 'optical') {
        $sources[] = array('code' => 'optical', 'label' => 'OPT 1');
    }
    return $sources;
}

/** functionGetLinkPlayVolumeLimits
 * Liest sichere Lautstaerkegrenzen aus der Verstaerker-Konfiguration.
 */
function functionGetLinkPlayVolumeLimits($amplifier) {
    $minimum = isset($amplifier->minVolume) ? intval($amplifier->minVolume) : 0;
    $maximum = isset($amplifier->maxVolume) ? intval($amplifier->maxVolume) : 100;
    $minimum = max(0, min(100, $minimum));
    $maximum = max($minimum, min(100, $maximum));
    return array('min' => $minimum, 'max' => $maximum);
}

/** functionGetAudioStatusPayload
 * Liest Health, Quelle, Lautstaerke und Wiedergabedaten eines Verstaerkers.
 */
function functionGetAudioStatusPayload($beamer, $allowedToOperate) {
    $amplifier = $beamer->audioAmplifier;
    $host = trim("".$amplifier->host);
    $volumeLimits = functionGetLinkPlayVolumeLimits($amplifier);
    $payload = array(
        'name'             => trim("".$amplifier->name),
        'host'             => $host,
        'webUrl'           => 'http://' . $host,
        'allowedToOperate' => $allowedToOperate,
        'port80Open'       => functionProbePort($host, 80),
        'online'           => false,
        'currentSource'    => null,
        'sources'          => array(),
        'volume'           => null,
        'minVolume'        => $volumeLimits['min'],
        'maxVolume'        => $volumeLimits['max'],
        'muted'            => false,
        'playbackStatus'   => null,
        'grouped'          => false,
        'groupRole'        => null,
        'groupMemberCount' => 0,
        'title'            => '',
        'artist'           => '',
        'album'            => '',
        'coverUrl'         => null,
    );

    if (!$payload['port80Open']) {
        return $payload;
    }

    $response = functionLinkPlayRequest($host, 'getPlayerStatus');
    $status = $response !== null ? json_decode($response, true) : null;
    if (!is_array($status)) {
        return $payload;
    }

    $payload['online'] = true;
    $payload['currentSource'] = functionGetLinkPlaySource(isset($status['mode']) ? $status['mode'] : 0);
    $payload['sources'] = functionGetLinkPlaySources($payload['currentSource']);
    $payload['volume'] = isset($status['vol']) ? max(0, min(100, intval($status['vol']))) : null;
    $payload['muted'] = isset($status['mute']) && "".$status['mute'] === '1';
    $payload['playbackStatus'] = isset($status['status']) ? "".$status['status'] : null;
    $isGuest = (isset($status['type']) && "".$status['type'] === '1') ||
        (isset($status['mode']) && intval($status['mode']) === 99);
    $groupResponse = functionLinkPlayRequest($host, 'multiroom:getSlaveList');
    $groupStatus = $groupResponse !== null ? json_decode($groupResponse, true) : null;
    $slaveCount = is_array($groupStatus) && isset($groupStatus['slaves'])
        ? max(0, intval($groupStatus['slaves']))
        : 0;
    $payload['grouped'] = $isGuest || $slaveCount > 0;
    $payload['groupRole'] = $isGuest ? 'guest' : ($slaveCount > 0 ? 'host' : null);
    $payload['groupMemberCount'] = $slaveCount;
    foreach (array('Title' => 'title', 'Artist' => 'artist', 'Album' => 'album') as $sourceKey => $targetKey) {
        if (isset($status[$sourceKey])) {
            $text = functionDecodeLinkPlayText($status[$sourceKey]);
            $payload[$targetKey] = strcasecmp($text, 'unknown') === 0 ? '' : $text;
        }
    }
    return $payload;
}

/** functionSetLinkPlaySource */
function functionSetLinkPlaySource($host, $source) {
    $allowedSources = array('wifi', 'bluetooth', 'line-in', 'optical', 'PCUSB');
    if (!in_array($source, $allowedSources, true)) {
        return false;
    }
    return functionLinkPlayRequest($host, 'setPlayerCmd:switchmode:' . $source, 3) === 'OK';
}

/** functionSetLinkPlayVolume */
function functionSetLinkPlayVolume($host, $volume, $minimum = 0, $maximum = 100) {
    $volume = intval($volume);
    $minimum = max(0, min(100, intval($minimum)));
    $maximum = max($minimum, min(100, intval($maximum)));
    if ($volume < $minimum || $volume > $maximum) {
        return false;
    }
    return functionLinkPlayRequest($host, 'setPlayerCmd:vol:' . $volume, 3) === 'OK';
}

/** functionSetLinkPlayMute */
function functionSetLinkPlayMute($host, $muted) {
    if ($muted !== '0' && $muted !== '1') {
        return false;
    }
    return functionLinkPlayRequest($host, 'setPlayerCmd:mute:' . $muted, 3) === 'OK';
}

/** functionUngroupLinkPlay */
function functionUngroupLinkPlay($host) {
    return functionLinkPlayRequest($host, 'multiroom:Ungroup', 3) === 'OK';
}

?>