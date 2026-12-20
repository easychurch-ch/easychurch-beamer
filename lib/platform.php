<?php
/**
 * platform.php
 *
 * Betriebsart, Einstellungen, Anmeldung und Rechte.
 *
 * Die App laeuft auf zwei Arten mit demselben Code:
 *   standalone  Eigenstaendig auf einem Webserver (Synology). Wer im erlaubten Netz (allowedIP) ist, darf bedienen.
 *   plugin      Als Plugin im Portal easychurch. Benutzer und Rechte kommen vom Portal (Start-Ticket), gespeichert
 *               in einer eigenen Sitzung. Rechte: view (ansehen), operate (bedienen), admin (Konfiguration).
 *
 * Diese Datei bleibt bewusst in einfachem, aelterem PHP (wie der Rest des eigenstaendigen Teils). Der Plugin-Teil
 * (lib/portal.php, hooks) braucht PHP 8.2 und wird nur im Plugin-Betrieb geladen.
 */

define('BEAMER_ROOT', dirname(__DIR__));
define('BEAMER_SESSION_SECONDS', 4 * 3600);

/** Datei mit den Zugangsdaten, die easychurch bei der Installation anlegt (array: api_key, secret, api_url, portal_url ...) */
function functionKeyFileValues() {
    static $values = null;
    if ($values !== null) {
        return $values;
    }
    $file = BEAMER_ROOT . '/easychurch.key.php';
    $values = array();
    if (is_file($file)) {
        // Der Server merkt sich PHP-Dateien (OPcache): Schluesseldatei immer frisch lesen
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($file, true);
        }
        $loaded = require $file;
        if (is_string($loaded)) {
            $values = array('api_key' => trim($loaded));
        } elseif (is_array($loaded)) {
            $values = $loaded;
        }
    }
    return $values;
}

/**
 * Betriebsart: 'standalone' oder 'plugin'.
 * Umgebungsvariable BEAMER_MODE gewinnt; sonst Plugin, sobald easychurch.key.php einen API-Schluessel enthaelt.
 */
function functionMode() {
    static $mode = null;
    if ($mode !== null) {
        return $mode;
    }
    $env = getenv('BEAMER_MODE');
    if ($env === 'standalone' || $env === 'plugin') {
        return $mode = $env;
    }
    $key = functionKeyFileValues();
    return $mode = (isset($key['api_key']) && $key['api_key'] !== '') ? 'plugin' : 'standalone';
}

function functionIsPlugin() {
    return functionMode() === 'plugin';
}

/**
 * Einstellung der Plattform. Rangfolge: Umgebungsvariable BEAMER_<NAME>, easychurch.key.php,
 * Konfigurationsmaske des Portals (nur Plugin), Vorgabe.
 */
function functionSetting($name, $default = null) {
    $env = getenv('BEAMER_' . strtoupper($name));
    if ($env !== false && $env !== '') {
        return $env;
    }
    $key = functionKeyFileValues();
    if (isset($key[$name]) && $key[$name] !== '') {
        return $key[$name];
    }
    if (functionIsPlugin()) {
        $portal = functionPortalConfig();
        if (isset($portal[$name]) && $portal[$name] !== '') {
            return $portal[$name];
        }
    }
    return $default;
}

/**
 * Felder aus der Konfigurationsmaske des Portals (GET <api_url>/config), 60 Sekunden zwischengespeichert.
 * Bei Fehlern gilt weiter, was schon da ist. Antwort entweder {"config": {...}} oder die Felder direkt.
 */
function functionPortalConfig() {
    static $config = null;
    if ($config !== null) {
        return $config;
    }
    $config = array();
    $key = functionKeyFileValues();
    $apiKey = isset($key['api_key']) ? (string)$key['api_key'] : '';
    $apiUrl = isset($key['api_url']) ? rtrim((string)$key['api_url'], '/') : '';
    if ($apiKey === '' || $apiUrl === '' || !function_exists('curl_init')) {
        return $config;
    }
    $cache = sys_get_temp_dir() . '/beamer-config-' . substr(hash('sha256', $apiKey), 0, 16) . '.json';
    $cached = (is_file($cache) && filemtime($cache) > time() - 60) ? json_decode((string)file_get_contents($cache), true) : null;
    if (is_array($cached)) {
        return $config = $cached;
    }
    $curl = curl_init($apiUrl . '/config');
    curl_setopt_array($curl, array(
        CURLOPT_HTTPHEADER => array('Authorization: Bearer ' . $apiKey, 'Accept: application/json'),
        CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 2, CURLOPT_TIMEOUT => 4, CURLOPT_FOLLOWLOCATION => false,
    ));
    $body = curl_exec($curl);
    $ok = $body !== false && curl_getinfo($curl, CURLINFO_RESPONSE_CODE) === 200;
    curl_close($curl);
    $decoded = $ok ? json_decode((string)$body, true) : null;
    if (is_array($decoded)) {
        $config = (isset($decoded['config']) && is_array($decoded['config'])) ? $decoded['config'] : $decoded;
        @file_put_contents($cache, json_encode($config), LOCK_EX);
    }
    return $config;
}

/** Datenordner im Plugin-Betrieb (Konfiguration, Sitzungen, Logs), ausserhalb der abrufbaren Dateien */
function functionPluginDataDir() {
    $dir = (string)functionSetting('data_dir', dirname(BEAMER_ROOT, 2) . '/plugin-data/beamer');
    $dir = rtrim($dir, '/\\');
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    if (is_dir($dir) && !is_file($dir . '/.htaccess')) {
        @file_put_contents($dir . '/.htaccess', "Require all denied\n");
    }
    return $dir;
}

/** Pfad der App auf dem Server, auch fuer Skripte in lib/ und hooks/, z. B. /easychurch/plugins/beamer/ */
function functionBasePath() {
    $dir = rtrim(str_replace('\\', '/', dirname(isset($_SERVER['SCRIPT_NAME']) ? (string)$_SERVER['SCRIPT_NAME'] : '/')), '/');
    if (in_array(basename($dir), array('lib', 'hooks'), true)) {
        $dir = dirname($dir);
    }
    return rtrim($dir, '/') . '/';
}

function functionSessionName() {
    return (string)functionSetting('session_name', 'beamer_session');
}

/**
 * Sitzung nur lesen (und sofort wieder freigeben, damit parallele Abrufe nicht aufeinander warten).
 * Geschrieben wird die Sitzung nur beim Start im Portal (start.php).
 */
function functionReadSession() {
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $sessions = functionPluginDataDir() . '/sessions';
    if (!is_dir($sessions)) {
        @mkdir($sessions, 0700, true);
    }
    session_save_path($sessions);
    ini_set('session.gc_maxlifetime', (string)BEAMER_SESSION_SECONDS);
    ini_set('session.gc_probability', '1');
    session_name(functionSessionName());
    session_start(array(
        'read_and_close' => true,
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'cookie_path' => functionBasePath(),
        'use_strict_mode' => true,
    ));
}

/** Angemeldeter Portal-Benutzer (id, name, rights, csrf ...) oder null. Nur im Plugin-Betrieb. */
function functionPortalLogin() {
    if (!functionIsPlugin() || !isset($_COOKIE[functionSessionName()])) {
        return null;
    }
    functionReadSession();
    $login = isset($_SESSION['portal']) ? $_SESSION['portal'] : null;
    if (!is_array($login) || !isset($login['until'], $login['rights']) || $login['until'] <= time() || !is_array($login['rights']) || count($login['rights']) === 0) {
        return null;
    }
    return $login;
}

/**
 * Darf der Benutzer das? $right: 'view', 'operate' oder 'admin'.
 * Plugin: Rechte aus dem Portal (admin schliesst alles ein, operate schliesst view ein).
 * Eigenstaendig: ansehen darf jeder, bedienen nur aus dem erlaubten Netz, Konfiguration nie.
 */
function functionCan($right, $config = null) {
    if (functionIsPlugin()) {
        $login = functionPortalLogin();
        if ($login === null) {
            return false;
        }
        $rights = $login['rights'];
        if (in_array('admin', $rights, true)) {
            return true;
        }
        if ($right === 'view') {
            return in_array('view', $rights, true) || in_array('operate', $rights, true);
        }
        return in_array($right, $rights, true);
    }
    if ($right === 'view') {
        return true;
    }
    if ($right === 'operate') {
        $config = $config !== null ? $config : functionGetConfig();
        return functionIsAllowedToOperate(isset($_SERVER['REMOTE_ADDR']) ? (string)$_SERVER['REMOTE_ADDR'] : '', "" . $config->allowedIP);
    }
    return false;
}

/** Darf der Besucher Geraete bedienen? (Gilt fuer alle Endpoints, die etwas schalten, und fuer die Anzeige.) */
function functionAllowedToOperate($config = null) {
    return functionCan('operate', $config);
}

/** Wer im Log steht */
function functionActor() {
    if (functionIsPlugin()) {
        $login = functionPortalLogin();
        if ($login === null) {
            return 'anonym';
        }
        $text = $login['name'] . ' (' . $login['id'] . ')';
        return (isset($login['impersonated_by']) && $login['impersonated_by'] !== null && $login['impersonated_by'] !== '')
            ? $text . ', angenommen von ' . $login['impersonated_by'] : $text;
    }
    return isset($_SERVER['REMOTE_ADDR']) ? (string)$_SERVER['REMOTE_ADDR'] : 'unbekannt';
}

/** Seite nur mit dem Recht. Ohne Recht im Plugin eine Hinweisseite, eigenstaendig gibt es das nur bei 'admin'. */
function functionRequirePage($right, $config = null) {
    if (functionCan($right, $config)) {
        return;
    }
    http_response_code(403);
    $text = functionIsPlugin()
        ? 'Die Sitzung ist abgelaufen oder dir fehlt das Recht dafür. Bitte die App im Portal neu öffnen.'
        : 'Diese Seite gibt es nur im Betrieb als Plugin im Portal.';
    echo '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>Kein Zugriff</title><link rel="stylesheet" href="css/bootstrap.min.css"></head><body><main class="container py-5">'
        . '<div class="alert alert-danger" role="alert"><strong>Kein Zugriff.</strong> ' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</div></main></body></html>';
    exit;
}

/**
 * Haelt fest, wer was geschaltet hat (actions.log im Datenordner, ausserhalb des Web-Ordners).
 * Ein Fehler beim Schreiben darf die Bedienung nie verhindern.
 */
function functionAudit($config, $text) {
    $file = functionDataDir($config) . '/actions.log';
    if (is_file($file) && filesize($file) > 1048576) {
        @rename($file, $file . '.1');
    }
    $now = new DateTime('now', new DateTimeZone('Europe/Zurich'));
    $line = $now->format('Y-m-d H:i:s') . "\t" . preg_replace('/[\x00-\x1F\x7F]+/', ' ', functionActor()) . "\t" . preg_replace('/[\x00-\x1F\x7F]+/', ' ', $text) . "\n";
    @file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
}
