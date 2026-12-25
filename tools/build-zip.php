<?php
// Baut das ZIP. Es dient beidem: als Plugin fuer easychurch (plugin.json liegt im Wurzelordner) und fuer die
// eigenstaendige Installation (entpacken, config.example.php nach config.local.php kopieren). Es braucht keinen Build-Schritt.
//   php tools/build-zip.php [--tag v1.0.0]     (--tag prueft, dass der Tag zur Version in plugin.json passt)
declare(strict_types=1);

$root = dirname(__DIR__);
$manifest = json_decode((string) file_get_contents($root . '/plugin.json'), true, 512, JSON_THROW_ON_ERROR);
$version = (string) ($manifest['version'] ?? '');
if (!preg_match('/^\d+\.\d+\.\d+$/', $version)) {
    fwrite(STDERR, "plugin.json: version fehlt oder ist nicht von der Form 1.2.3\n");
    exit(1);
}
$tag = array_search('--tag', $argv, true);
if ($tag !== false && ($argv[$tag + 1] ?? '') !== 'v' . $version) {
    fwrite(STDERR, 'Der Tag ' . ($argv[$tag + 1] ?? '(leer)') . " passt nicht zu plugin.json (Version $version).\n");
    exit(1);
}

// Was ins ZIP kommt. Nie: Konfiguration mit Passwoertern, Schluessel, Logs, Entwicklungsdateien.
$include = ['plugin.json', 'config.example.php', '.htaccess', 'README.md', 'LICENSE', 'css', 'fonts', 'img', 'js', 'lib', 'hooks'];
$never = ['config.local.php', 'easychurch.key.php'];
$list = [];
foreach (glob($root . '/*.php') ?: [] as $file) {
    if (!in_array(basename($file), $never, true)) {
        $list[basename($file)] = $file;
    }
}
$add = static function (string $path) use (&$add, &$list, $root): void {
    // Logo und Unterlagen der eigenen Gemeinde gehoeren nie ins ZIP
    $relative = str_replace('\\', '/', ltrim(substr($path, strlen($root)), '/\\'));
    if (in_array($relative, ['img/logo.png', 'img/icon.png', 'img/icon-512.png', 'img/pfimi-logo-weiss.png', 'chromecast_anleitung.pdf'], true)) {
        return;
    }
    if (is_file($path)) {
        $list[ltrim(substr($path, strlen($root)), '/\\')] = $path;
        return;
    }
    foreach (scandir($path) ?: [] as $entry) {
        if ($entry !== '.' && $entry !== '..') {
            $add("$path/$entry");
        }
    }
};
foreach ($include as $entry) {
    if (file_exists("$root/$entry")) {
        $add("$root/$entry");
    }
}

@mkdir("$root/dist", 0775, true);
$target = "$root/dist/beamer-$version.zip";
@unlink($target);
$zip = new ZipArchive();
if ($zip->open($target, ZipArchive::CREATE) !== true) {
    fwrite(STDERR, "ZIP kann nicht angelegt werden\n");
    exit(1);
}
ksort($list);
foreach ($list as $name => $path) {
    $zip->addFile($path, str_replace('\\', '/', $name));
}
$zip->close();

// Kontrolle: Pflichtdateien da, keine Geheimnisse und keine Passwoerter
$check = new ZipArchive();
$check->open($target);
$names = [];
for ($i = 0; $i < $check->numFiles; $i++) {
    $names[] = $check->getNameIndex($i);
}
$fail = static function (string $message) use ($check, $target): never {
    $check->close();
    @unlink($target);
    fwrite(STDERR, $message . "\n");
    exit(1);
};
foreach ($names as $name) {
    if (preg_match('#(^|/)(config\.local\.php|easychurch\.key\.php|config\.xml|.*\.log|.*\.hash)$#', $name)) {
        $fail("Verbotene Datei im ZIP: $name");
    }
}
foreach (['plugin.json', 'start.php', 'index.php', 'audio.php', 'settings.php', 'cronsetdefaults.php', 'config.example.php', 'lib/functions.php', 'lib/portal.php', 'lib/nightly.php', 'hooks/install.php', 'hooks/task.php'] as $needed) {
    if (!in_array($needed, $names, true)) {
        $fail("Das ZIP ist unvollständig: $needed fehlt.");
    }
}
// Die Vorlage darf nur Platzhalter-Passwoerter enthalten
if (preg_match_all('#<password>(?!CHANGE-ME</password>)[^<]*</password>#', (string) $check->getFromName('config.example.php'), $m) && $m[0] !== []) {
    $fail('config.example.php enthält ein echtes Passwort statt CHANGE-ME.');
}
$check->close();
printf("%s: %d Dateien, %.1f MB\n", $target, count($names), filesize($target) / 1048576);
