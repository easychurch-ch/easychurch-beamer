<?php
declare(strict_types=1);

// Hooks install / update / uninstall. easychurch ruft sie ueber das Web auf (POST mit JSON, Kopf X-Easychurch-Signature);
// von Hand gehen sie auf der Kommandozeile:  php hooks/install.php   |   php hooks/uninstall.php --purge

/**
 * Prueft die Signatur: 'sha256=' . hash_hmac('sha256', $ts . '.' . $body, $secret) mit dem rohen Inhalt und dem
 * Zeitstempel aus X-Easychurch-Timestamp, hoechstens 5 Minuten alt.
 */
function hookSignatureValid(string $body, string $header, string $secret, string $timestamp = '', ?int $now = null): bool
{
    if ($secret === '' || $header === '' || !ctype_digit($timestamp) || abs(($now ?? time()) - (int) $timestamp) > 300) {
        return false;
    }
    return hash_equals('sha256=' . hash_hmac('sha256', $timestamp . '.' . $body, $secret), trim($header));
}

/** Fuehrt einen Hook aus. $action: fn(array $payload): array{0:int,1:string[]} (Code, Meldungen) */
function runHook(callable $action): never
{
    if (PHP_SAPI === 'cli') {
        global $argv;
        [$code, $messages] = $action(['keep_data' => !in_array('--purge', $argv ?? [], true)]);
        echo implode("\n", $messages), "\n";
        exit($code);
    }
    header('Content-Type: application/json; charset=utf-8');
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(405);
        exit('{"ok":false,"error":"POST erwartet"}');
    }
    $secret = (string) functionSetting('secret', functionSetting('ticket_secret', ''));
    $body = (string) file_get_contents('php://input');
    $given = (string) ($_SERVER['HTTP_X_EASYCHURCH_SIGNATURE'] ?? '');
    $timestamp = (string) ($_SERVER['HTTP_X_EASYCHURCH_TIMESTAMP'] ?? '');
    if (!hookSignatureValid($body, $given, $secret, $timestamp)) {
        // Zum Suchen: nur Anfang der Werte, nie das Geheimnis
        $expected = $secret === '' ? '(kein Geheimnis)' : 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $body, $secret);
        error_log(sprintf('Beamer Hook: Signatur ungültig (erhalten %s…, erwartet %s…, Zeit %s, Abweichung %ds, %d Byte Inhalt)',
            substr($given, 0, 14), substr($expected, 0, 14), $timestamp, ctype_digit($timestamp) ? time() - (int) $timestamp : -1, strlen($body)));
        http_response_code(403);
        exit('{"ok":false,"error":"Signatur ungültig"}');
    }
    $payload = json_decode($body, true);
    try {
        [$code, $messages] = $action(is_array($payload) ? $payload : []);
    } catch (Throwable $e) {
        error_log('Beamer Hook: ' . $e->getMessage());
        http_response_code(500);
        exit(json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE));
    }
    http_response_code($code === 0 ? 200 : 500);
    echo json_encode(['ok' => $code === 0, 'messages' => $messages], JSON_UNESCAPED_UNICODE);
    exit;
}

/** install und update: Datenordner anlegen, Vorlage der Konfiguration bereitstellen (eine vorhandene bleibt unberuehrt) */
function hookInstall(array $payload): array
{
    $messages = [];
    $dir = functionPluginDataDir();
    if (!is_dir($dir)) {
        return [1, ["Datenordner kann nicht angelegt werden: $dir"]];
    }
    $messages[] = 'Datenordner: ' . $dir;
    $config = $dir . '/config.xml';
    if (!is_file($config)) {
        $template = require BEAMER_ROOT . '/config.example.php';
        file_put_contents($config, (string) $template, LOCK_EX);
        $messages[] = 'Konfiguration aus der Vorlage angelegt: Geräte und Passwörter in der App unter «Konfiguration» eintragen.';
    } else {
        $messages[] = 'Konfiguration vorhanden, bleibt unverändert.';
    }
    if (functionSetting('api_key', '') === '') {
        $messages[] = 'Warnung: easychurch.key.php enthält keinen API-Schlüssel.';
    }
    return [0, $messages];
}

/** uninstall: Daten bleiben, ausser keep_data ist false. Nur bekannte Dateien werden geloescht, nie der Ordner blind geleert. */
function hookUninstall(array $payload): array
{
    $dir = functionPluginDataDir();
    if (($payload['keep_data'] ?? true) !== false) {
        return [0, ["Daten behalten: $dir"]];
    }
    foreach (['config.xml', 'actions.log', 'actions.log.1', 'php-error.log', 'cronsetdefaults.log', '.htaccess'] as $file) {
        is_file("$dir/$file") && unlink("$dir/$file");
    }
    foreach (glob("$dir/config.xml.bak-*") ?: [] as $file) {
        is_file($file) && unlink($file);
    }
    foreach (['sessions', 'tickets'] as $sub) {
        foreach (glob("$dir/$sub/*") ?: [] as $file) {
            is_file($file) && unlink($file);
        }
        is_dir("$dir/$sub") && @rmdir("$dir/$sub");
    }
    @rmdir($dir);
    return [0, [is_dir($dir) ? "Daten gelöscht. Der Ordner $dir enthält noch andere Dateien und bleibt." : "Daten gelöscht: $dir"]];
}
