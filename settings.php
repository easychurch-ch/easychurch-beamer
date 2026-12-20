<?php
require_once('lib/functions.php');
require_once('lib/config-check.php');

functionSendSecurityHeaders();
// Konfiguration bearbeiten gibt es nur im Betrieb als Plugin, nur mit dem Recht admin
functionRequirePage('admin');

$login = functionPortalLogin();
$csrf = is_array($login) && isset($login['csrf']) ? (string)$login['csrf'] : '';
$file = functionConfigPath();
$current = is_file($file) ? (string)file_get_contents($file) : '';
$text = $current;
$errors = array();
$warnings = array();
$saved = isset($_GET['saved']);

if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($csrf === '' || !isset($_POST['csrf']) || !hash_equals($csrf, (string)$_POST['csrf'])) {
        http_response_code(400);
        exit('Die Seite ist abgelaufen. Bitte zurückgehen und neu laden.');
    }
    // Zeilenenden vereinheitlichen, damit Windows-Browser keine Doppelzeilen erzeugen
    $text = str_replace("\r\n", "\n", (string)(isset($_POST['config']) ? $_POST['config'] : ''));
    list($errors, $warnings, $count) = functionCheckConfigXml($text);
    if (count($errors) === 0) {
        if (!functionSaveConfigXml($text)) {
            $errors[] = 'Die Datei konnte nicht geschrieben werden (Rechte im Datenordner prüfen).';
        } else {
            functionAudit(functionGetConfig(), 'Konfiguration gespeichert (' . $count . ' Projektoren)');
            header('Location: settings.php?saved=1', true, 303);
            exit;
        }
    }
} else {
    list($errors, $warnings) = array(array(), array());
    if ($current !== '') {
        list($errors, $warnings) = functionCheckConfigXml($current);
    }
}

// Nur fuer Kopf und Fusszeile; eine ungueltige Datei darf das Bearbeiten nicht verhindern
$config = $current !== '' ? @simplexml_load_string($current) : false;
$config = $config === false ? null : $config;

/** Datei-URL mit Aenderungszeit, damit Browser-Caches nach Updates erneuert werden */
function asset($path) {
    $file = __DIR__ . '/' . $path;
    return htmlspecialchars($path . (is_file($file) ? '?v=' . filemtime($file) : ''), ENT_QUOTES, 'UTF-8');
}
function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="de"<?php echo functionModeAttr(); ?>>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="color-scheme" content="light dark">
    <meta name="theme-color" content="#1e1d1c">
    <title>Konfiguration</title>
    <?php echo functionIconHtml(); ?>
    <link rel="preload" href="fonts/montserrat-latin.woff2" as="font" type="font/woff2" crossorigin>
    <script src="<?php echo asset('js/init.js'); ?>"></script>
    <link rel="stylesheet" href="css/bootstrap.min.css">
    <link rel="stylesheet" href="<?php echo asset('css/app.css'); ?>">
    <script src="<?php echo asset('js/shell.js'); ?>" defer></script>
</head>
<body>
<a class="skip" href="#inhalt">Zum Inhalt springen</a>

<div class="shell">

    <?php echo functionShellTopHtml($config, 'settings.php'); ?>

        <main id="inhalt">
            <div class="page-head">
                <div>
                    <h1>Konfiguration</h1>
                    <p>Projektoren, Verstärker, Quellen und die Nachtschaltung. Gespeichert wird nur, was gültig ist; die bisherige Fassung bleibt als Sicherung im Datenordner.</p>
                </div>
            </div>

            <?php if ($saved) { ?>
                <div class="alert alert-success" role="status">Gespeichert.</div>
            <?php } ?>
            <?php if (count($errors) > 0) { ?>
                <div class="alert alert-danger" role="alert"><strong>Nicht gespeichert:</strong>
                    <ul class="mb-0"><?php foreach ($errors as $error) { echo '<li>' . e($error) . '</li>'; } ?></ul>
                </div>
            <?php } ?>
            <?php if (count($warnings) > 0) { ?>
                <div class="alert alert-warning" role="status"><strong>Hinweise:</strong>
                    <ul class="mb-0"><?php foreach ($warnings as $warning) { echo '<li>' . e($warning) . '</li>'; } ?></ul>
                </div>
            <?php } ?>

            <form method="post" action="settings.php" class="config-editor">
                <input type="hidden" name="csrf" value="<?php echo e($csrf); ?>">
                <label for="config" class="form-label">Konfiguration (XML)</label>
                <textarea id="config" name="config" class="form-control config-text" rows="28" spellcheck="false" autocomplete="off" autocapitalize="off"><?php echo e($text); ?></textarea>
                <p class="config-hint">Enthält die Zugangspasswörter der Projektoren. Quellen mit <code>&lt;show&gt;true&lt;/show&gt;</code> erscheinen in der Auswahl.
                    Beispiel und alle Felder: <code>config.example.php</code> im Plugin-Ordner.</p>
                <button type="submit" class="btn btn-primary">Speichern</button>
                <a class="btn btn-outline-secondary" href="settings.php">Verwerfen</a>
            </form>
        </main>

        <?php echo functionFooterHtml($config); ?>
    </div>
</div>
</body>
</html>
