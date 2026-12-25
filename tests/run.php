<?php
// Einfache Tests ohne Framework:  php tests/run.php
declare(strict_types=1);

$root = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/beamer-test-' . bin2hex(random_bytes(4));
mkdir($tmp, 0777, true);
putenv('BEAMER_MODE=standalone');
putenv("BEAMER_DATA_DIR=$tmp/data");
putenv('BEAMER_SECRET=geheim');
require $root . '/lib/functions.php';
require $root . '/lib/portal.php';
require $root . '/lib/hooks.php';
require $root . '/lib/config-check.php';

$failed = 0;
function check(string $name, bool $ok): void
{
    global $failed;
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . "\n";
    $failed += $ok ? 0 : 1;
}
function throwsOf(callable $f): ?string
{
    try {
        $f();
    } catch (Throwable $e) {
        return $e::class;
    }
    return null;
}
/** Fuehrt Code in einem eigenen PHP-Prozess im Plugin-Betrieb aus (die Betriebsart gilt je Prozess). Gibt die Ausgabe zurueck. */
function inPlugin(string $code, array $env = [], array $cookies = []): string
{
    global $root, $tmp;
    $script = $tmp . '/probe-' . bin2hex(random_bytes(3)) . '.php';
    $prefix = '<?php $_COOKIE = ' . var_export($cookies, true) . "; \$_SERVER['SCRIPT_NAME'] = '/easychurch/plugins/beamer/index.php'; require " . var_export($root . '/lib/functions.php', true) . '; ';
    file_put_contents($script, $prefix . $code);
    $environment = array_merge(getenv(), ['BEAMER_MODE' => 'plugin', 'BEAMER_DATA_DIR' => "$tmp/plugin", 'BEAMER_SECRET' => 'geheim'], $env);
    $process = proc_open([PHP_BINARY, $script], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root, $environment);
    $out = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);
    unlink($script);
    return trim($out);
}
function jwt(array $claims, string $secret = 'geheim', string $alg = 'HS256'): string
{
    $head = Ticket::encode(json_encode(['alg' => $alg, 'typ' => 'JWT']));
    $body = Ticket::encode(json_encode($claims));
    return "$head.$body." . Ticket::encode(hash_hmac('sha256', "$head.$body", $secret, true));
}
$now = time();
$good = ['iss' => 'easychurch', 'aud' => 'beamer', 'sub' => '7', 'exp' => $now + 60, 'jti' => 'abc',
    'user' => ['id' => '7', 'name' => 'Anna Muster', 'email' => 'a@example.ch', 'active' => true, 'permissions' => ['view']]];

echo "Syntax\n";
$bad = [];
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
foreach ($iterator as $file) {
    $path = str_replace('\\', '/', (string) $file);
    if (!str_ends_with($path, '.php') || preg_match('#/(\.git|dist|tests)/#', $path) || str_ends_with($path, 'config.local.php')) {
        continue;
    }
    $result = shell_exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($path) . ' 2>&1');
    if (!str_contains((string) $result, 'No syntax errors')) {
        $bad[] = basename($path);
    }
}
check('alle PHP-Dateien ohne Syntaxfehler', $bad === []);

echo "Ticket\n";
check('gültiges Ticket wird geprüft', Ticket::decode(jwt($good), 'geheim', 'beamer', 'easychurch')['verified'] === true);
check('ohne Secret: nicht geprüft', Ticket::decode(jwt($good), null, 'beamer')['verified'] === false);
check('falsches Secret', throwsOf(fn () => Ticket::decode(jwt($good, 'anders'), 'geheim', 'beamer')) === TicketError::class);
check('alg none wird abgelehnt', throwsOf(fn () => Ticket::decode(jwt($good, '', 'none'), 'geheim', 'beamer')) === TicketError::class);
check('abgelaufen', throwsOf(fn () => Ticket::decode(jwt(['exp' => $now - 60] + $good), 'geheim', 'beamer')) === TicketError::class);
check('andere App (aud)', throwsOf(fn () => Ticket::decode(jwt(['aud' => 'andere'] + $good), 'geheim', 'beamer')) === TicketError::class);
check('veränderte Nutzdaten', throwsOf(function () use ($good) {
    [$h, , $s] = explode('.', jwt($good));
    Ticket::decode("$h." . Ticket::encode(json_encode(['user' => ['permissions' => ['admin']]] + $good)) . ".$s", 'geheim', 'beamer');
}) === TicketError::class);
check('Ticket gilt nur einmal', functionUseTicket('t-1', $now + 60) === true && functionUseTicket('t-1', $now + 60) === false && functionUseTicket('t-2', $now + 60) === true);

echo "Rechte\n";
$user = $good['user'];
check('view', functionLoginFromTicketUser($user, null, 100)['rights'] === ['view']);
check('Zuordnung statt Liste', functionLoginFromTicketUser(['permissions' => ['operate' => true, 'admin' => false]] + $user, null, 100)['rights'] === ['operate']);
check('ohne Recht der App', functionLoginFromTicketUser(['permissions' => ['plugin.beamer.view']] + $user, null, 100) === null);
check('inaktiver Benutzer', functionLoginFromTicketUser(['active' => false] + $user, null, 100) === null);
check('Name wird bereinigt', functionLoginFromTicketUser(['name' => "A\nB"] + $user, null, 100)['name'] === 'A B');
check('Weiterleitung nur auf Seiten der App', functionLandingPath('audio.php') === 'audio.php' && functionLandingPath('//evil.example') === 'index.php'
    && functionLandingPath('https://evil.example/x.php') === 'index.php' && functionLandingPath('settings.php?x=1') === 'settings.php?x=1');
check('eigenständig: Ansehen offen, Konfiguration nie', functionCan('view') && !functionCan('admin'));
check('eigenständig: Menü ohne Konfiguration', !isset(functionNavPages()['settings.php']) && isset(functionNavPages()['audio.php']));
check('eigenständig: Logo ausser bei showLogo=false', functionShowLogo(null) && functionShowLogo(simplexml_load_string('<setting><showLogo>true</showLogo></setting>')) && !functionShowLogo(simplexml_load_string('<setting><showLogo>false</showLogo></setting>')));
check('eigenständig: Seitenleiste mit Logo-Bereich', strpos(functionShellTopHtml(null, 'index.php'), 'class="sidebar"') !== false);
check('Netz-Prüfung: erlaubte Adresse', functionIsAllowedToOperate('172.16.5.9', '172.16.,127.0.0.1') && !functionIsAllowedToOperate('8.8.8.8', '172.16.') && !functionIsAllowedToOperate('172.16.5.9', ''));

echo "Hooks\n";
$body = '{"event":"install"}';
$sig = 'sha256=' . hash_hmac('sha256', "$now.$body", 'geheim');
check('Signatur gültig', hookSignatureValid($body, $sig, 'geheim', (string) $now));
check('falsches Geheimnis', !hookSignatureValid($body, $sig, 'anders', (string) $now));
check('Zeitstempel zu alt', !hookSignatureValid($body, $sig, 'geheim', (string) $now, $now + 400));
check('ohne Zeitstempel', !hookSignatureValid($body, $sig, 'geheim', ''));
check('ohne Geheimnis', !hookSignatureValid($body, $sig, '', (string) $now));

echo "Nachtlauf\n";
require $root . '/lib/nightly.php';
$run = ['projectors' => [['name' => 'B-1', 'status' => 'changed'], ['name' => 'B-2', 'status' => 'error']], 'audioAmplifiers' => [['name' => 'A-1', 'status' => 'skipped']]];
check('Meldung nennt fehlerhafte Geräte', cronSetDefaultsSummary($run, 1) === [1, ['Fehler bei: B-2.', 'Geräte umgestellt: 1, schon richtig: 1.']]);
check('ausserhalb des Zeitfensters ist ein Fehler, doppelter Start nicht', cronSetDefaultsSummary(['message' => 'x'], 2) === [1, ['x']] && cronSetDefaultsSummary(['message' => 'x'], 3)[0] === 0);
foreach (json_decode((string) file_get_contents($root . '/plugin.json'), true)['tasks'] as $task) {
    check('Aufgabe ' . $task['key'] . ': Datei vorhanden', is_file($root . '/' . $task['path']));
}

echo "Konfigurationsprüfung\n";
$example = (string) require $root . '/config.example.php';
[$errors, $warnings, $count] = functionCheckConfigXml($example);
check('Beispielkonfiguration gültig, 7 Projektoren', $errors === [] && $count === 7);
check('Passwort CHANGE-ME gibt Hinweise', count($warnings) >= 7);
check('kaputtes XML', functionCheckConfigXml('<setting><devices>')[0] !== []);
check('leer', functionCheckConfigXml('')[0] !== []);
check('falsche Wurzel', functionCheckConfigXml('<x/>')[0] !== []);
check('kein Projektor', functionCheckConfigXml('<setting><devices></devices></setting>')[0] !== []);
$one = static fn (string $inner): string => "<setting><devices><beamer><name>B-1</name><host>172.16.40.1</host><password>x</password>$inner</beamer></devices></setting>";
check('einfacher Projektor gültig', functionCheckConfigXml($one(''))[0] === []);
check('Namen doppelt', functionCheckConfigXml(str_replace('</devices>', '<beamer><name>B-1</name><host>h</host></beamer></devices>', $one('')))[0] !== []);
check('Host mit Sonderzeichen', functionCheckConfigXml(str_replace('172.16.40.1', 'a b;rm', $one('')))[0] !== []);
check('Name mit Sonderzeichen', functionCheckConfigXml(str_replace('<name>B-1', '<name>B"<1', $one('')))[0] !== []);
check('Quellcode ungültig', functionCheckConfigXml($one('<source><code>1</code></source>'))[0] !== []);
check('Lautstärke min > max', functionCheckConfigXml($one('<audioAmplifier><name>A</name><host>h</host><minVolume>80</minVolume><maxVolume>20</maxVolume></audioAmplifier>'))[0] !== []);
check('Lautstärke über 100', functionCheckConfigXml($one('<audioAmplifier><name>A</name><host>h</host><maxVolume>150</maxVolume></audioAmplifier>'))[0] !== []);
check('externe Entität wird nicht geladen', functionCheckConfigXml('<?xml version="1.0"?><!DOCTYPE s [<!ENTITY x SYSTEM "file:///etc/passwd">]><setting><devices><beamer><name>&x;</name><host>h</host></beamer></devices></setting>')[2] <= 1);

echo "Plugin-Betrieb\n";
check('Betriebsart wird erkannt', inPlugin('echo functionMode();') === 'plugin' && inPlugin('echo functionMode();', ['BEAMER_MODE' => 'standalone']) === 'standalone');
check('Datenordner aus Einstellung', inPlugin('echo functionDataDir();') === str_replace('\\', '/', "$tmp/plugin") || inPlugin('echo functionDataDir();') === "$tmp/plugin");
check('Datenordner ist gesperrt (.htaccess)', is_file("$tmp/plugin/.htaccess"));
check('Pfad der App aus lib/ und hooks/', inPlugin("\$_SERVER['SCRIPT_NAME'] = '/easychurch/plugins/beamer/lib/get-status.php'; echo functionBasePath();") === '/easychurch/plugins/beamer/');
check('ohne Anmeldung: keine Rechte', inPlugin("echo functionCan('view') ? 'ja' : 'nein';") === 'nein');
// Anmeldung anlegen wie start.php und in einem zweiten Prozess nutzen
$session = inPlugin("session_save_path(functionPluginDataDir().'/sessions'); @mkdir(session_save_path(), 0700, true); session_name(functionSessionName()); session_start();"
    . "\$_SESSION['portal'] = ['id'=>'7','name'=>'Anna','rights'=>['view','operate'],'impersonated_by'=>null,'until'=>time()+600,'csrf'=>'x']; echo session_id();");
check('Sitzung angelegt', preg_match('/^[a-z0-9,-]{20,}$/i', $session) === 1);
$withCookie = ['beamer_session' => $session];
check('mit Sitzung: ansehen und bedienen, nicht verwalten',
    inPlugin("echo (functionCan('view')?'v':'-').(functionCan('operate')?'o':'-').(functionCan('admin')?'a':'-');", [], $withCookie) === 'vo-');
check('Akteur steht im Log', inPlugin('echo functionActor();', [], $withCookie) === 'Anna (7)');
check('Plugin: kein Logo, keine Seitenleiste, Menü oben', inPlugin(<<<'PHP'
    $h = functionShellTopHtml(null, 'index.php'); echo (functionShowLogo(null) ? 'L' : '-') . (strpos($h, 'sidebar') === false ? '-' : 'S') . (strpos($h, 'class="topnav"') !== false ? 'T' : '-');
    PHP, [], $withCookie) === '--T');
check('Plugin: Konfiguration im Menü nur für admin', strpos(inPlugin("echo functionShellTopHtml(null, 'index.php');", [], $withCookie), 'settings.php') === false);
check('nur operate genügt auch zum Ansehen', inPlugin("session_save_path(functionPluginDataDir().'/sessions'); session_name(functionSessionName()); session_start(); \$_SESSION['portal']['rights']=['operate']; session_write_close(); echo 'x';", [], $withCookie) === 'x'
    && inPlugin("echo functionCan('view')?'ja':'nein';", [], $withCookie) === 'ja');
check('Aktion wird im Log festgehalten', inPlugin("functionAudit(null, \"B-1: Ein\\nAus\"); echo trim(file_get_contents(functionDataDir().'/actions.log'));", [], $withCookie) !== ''
    && str_contains((string) file_get_contents("$tmp/plugin/actions.log"), "Anna (7)\tB-1: Ein Aus"));
check('abgelaufene Sitzung gilt nicht', inPlugin("session_save_path(functionPluginDataDir().'/sessions'); session_name(functionSessionName()); session_start(); \$_SESSION['portal']['until']=time()-5; session_write_close(); echo 'x';", [], $withCookie) === 'x'
    && inPlugin("echo functionCan('view')?'ja':'nein';", [], $withCookie) === 'nein');
check('install-Hook legt Konfiguration aus der Vorlage an und lässt eine vorhandene in Ruhe',
    inPlugin("require " . var_export($root . '/lib/hooks.php', true) . "; [\$c] = hookInstall([]); file_put_contents(functionConfigPath(), 'EIGENE'); hookInstall([]); echo \$c, file_get_contents(functionConfigPath());") === '0EIGENE');
check('Konfiguration speichern mit Sicherung', inPlugin("require " . var_export($root . '/lib/config-check.php', true)
    . "; file_put_contents(functionConfigPath(), 'ALT'); functionSaveConfigXml('NEU'); echo file_get_contents(functionConfigPath()), count(glob(functionConfigPath().'.bak-*'));") === 'NEU1');
check('Konfiguration wird aus dem Datenordner gelesen', inPlugin("file_put_contents(functionConfigPath(), '<setting><pageTitle>Test</pageTitle><devices/></setting>'); echo functionGetConfig()->pageTitle;") === 'Test');
check('uninstall mit keep_data=false räumt auf, ohne zu behalten',
    inPlugin('require ' . var_export($root . '/lib/hooks.php', true) . '; $d = functionDataDir(); hookUninstall([\'keep_data\'=>true]); echo is_file($d . \'/actions.log\') ? \'bleibt\' : \'weg\'; hookUninstall([\'keep_data\'=>false]); echo is_dir($d) ? \'-Ordner\' : \'-leer\';') === 'bleibt-leer');

echo "Eigenständiger Betrieb\n";
check('Konfiguration kommt weiter aus config.local.php', functionConfigPath() === $root . '/config.local.php');
check('Datenordner wie bisher (Temp-Ordner)', str_contains(functionDataDir(), 'beamer-'));

// Aufräumen
$remove = static function (string $dir) use (&$remove): void {
    foreach (glob($dir . '/{,.}*', GLOB_BRACE) ?: [] as $entry) {
        if (in_array(basename($entry), ['.', '..'], true)) {
            continue;
        }
        is_dir($entry) ? $remove($entry) : @unlink($entry);
    }
    @rmdir($dir);
};
$remove($tmp);

echo $failed === 0 ? "\nAlle Tests bestanden.\n" : "\n$failed Test(s) fehlgeschlagen.\n";
exit($failed === 0 ? 0 : 1);
