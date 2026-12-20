<?php
require_once('lib/functions.php');

functionSendSecurityHeaders();
$config = functionGetConfig();
// Adressen der Verstaerker nur im Mitarbeiter-WLAN anzeigen
functionRequirePage('view', $config);
$allowed = functionAllowedToOperate($config);
$amplifiers = array();
foreach ($config->devices->children() as $beamer) {
    if (!$allowed || !isset($beamer->audioAmplifier) || trim("" . $beamer->audioAmplifier->host) === '') {
        continue;
    }
    $amplifiers[] = array(
        'beamer' => trim("" . $beamer->name),
        'name' => trim("" . $beamer->audioAmplifier->name),
        'host' => trim("" . $beamer->audioAmplifier->host),
    );
}

/** Datei-URL mit Aenderungszeit, damit Browser-Caches nach Updates erneuert werden */
function asset($path) {
    $file = __DIR__ . '/' . $path;
    return htmlspecialchars($path . (is_file($file) ? '?v=' . filemtime($file) : ''), ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="description" content="LinkPlay Audio-Steuerung">
    <meta name="robots" content="noindex, nofollow">
    <meta name="color-scheme" content="light dark">
    <meta name="theme-color" content="#1e1d1c">
    <title>Audio-Steuerung</title>
    <?php echo functionIconHtml(); ?>
    <link rel="preload" href="fonts/montserrat-latin.woff2" as="font" type="font/woff2" crossorigin>
    <script src="<?php echo asset('js/init.js'); ?>"></script>
    <link rel="stylesheet" href="css/bootstrap.min.css">
    <link rel="stylesheet" href="<?php echo asset('css/app.css'); ?>">
    <script src="<?php echo asset('js/shell.js'); ?>" defer></script>
    <script src="<?php echo asset('js/audio.js'); ?>" defer></script>
</head>
<body>
<a class="skip" href="#inhalt">Zum Inhalt springen</a>

<div class="shell">

    <aside class="sidebar" aria-label="Seitenleiste">
        <a class="brand" href="./" aria-label="Zur Startseite"><?php echo functionBrandHtml($config, 170, 53); ?></a>
        <nav aria-label="Navigation">
            <div>
                <h2>Weiteres</h2>
                <ul>
                    <li><a href="index.php">Projektoren</a></li>
                    <li><a href="audio.php" aria-current="page">Audio-Steuerung</a></li>
                    <?php if (functionCan('admin')) { ?>
                    <li><a href="settings.php">Konfiguration</a></li>
                    <?php } ?>
                </ul>
            </div>
        </nav>
    </aside>

    <div class="content">
        <header class="topbar">
            <a class="brand-m" href="./" aria-label="Zur Startseite"><?php echo functionBrandHtml($config, 109, 34); ?></a>
            <div class="tools">
                <a class="page-link" href="index.php">Projektoren</a>
                <button type="button" class="tool" id="toggle-layout" data-tip="Ansicht wechseln" aria-label="Ansicht wechseln">
                    <svg class="ic-to-desktop" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/></svg>
                    <svg class="ic-to-mobile" viewBox="0 0 24 24" aria-hidden="true"><rect x="7" y="2.5" width="10" height="19" rx="2"/><path d="M11 18.5h2"/></svg>
                </button>
                <button type="button" class="tool" id="toggle-theme" data-tip="Design wechseln" aria-label="Design wechseln">
                    <svg class="ic-to-dark" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 14.5A8 8 0 0 1 9.5 4 8 8 0 1 0 20 14.5z"/></svg>
                    <svg class="ic-to-light" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
                </button>
            </div>
        </header>

        <main id="inhalt">
            <div class="page-head">
                <div>
                    <h1>LinkPlay Audio</h1>
                    <p>Separate Steuerung und Diagnose der konfigurierten Verstärker.</p>
                </div>
                <button id="refreshAudio" type="button" class="btn btn-outline-primary">Status aktualisieren</button>
            </div>

            <?php if (count($amplifiers) === 0) { ?>
                <div class="audio-empty"><?php echo $allowed ? 'Es sind keine LinkPlay-Verstärker konfiguriert.' : (functionIsPlugin() ? 'Dir fehlt das Recht, die Audio-Steuerung zu bedienen.' : htmlspecialchars(functionUnauthorizedHint($config), ENT_QUOTES, 'UTF-8')); ?></div>
            <?php } else { ?>
                <section class="audio-grid" aria-label="LinkPlay-Verstärker">
                    <?php foreach ($amplifiers as $amplifier) {
                        $beamer = htmlspecialchars($amplifier['beamer'], ENT_QUOTES, 'UTF-8');
                        $name = htmlspecialchars($amplifier['name'], ENT_QUOTES, 'UTF-8');
                        $host = htmlspecialchars($amplifier['host'], ENT_QUOTES, 'UTF-8');
                    ?>
                        <article class="audio-card" data-beamer="<?php echo $beamer; ?>">
                            <header class="audio-card-header">
                                <div class="audio-health-slot"><span class="spinner-border audio-status-spinner text-secondary" role="status" aria-label="Audio-Status wird geladen"></span></div>
                                <div>
                                    <h2 class="audio-card-title"><?php echo $name; ?></h2>
                                    <div class="audio-card-room"><?php echo $beamer; ?> · <?php echo $host; ?></div>
                                </div>
                                <a class="btn btn-outline-primary btn-sm audio-web" href="http://<?php echo $host; ?>" target="_blank" rel="noopener" title="Weboberfläche öffnen" aria-label="Weboberfläche öffnen">Web</a>
                            </header>
                            <div class="audio-card-body">
                                <div class="audio-field">
                                    <label class="audio-label">Quelle</label>
                                    <div class="audio-source-control">
                                        <select class="form-select form-select-sm audio-source" aria-label="Audioquelle" disabled><option>Wird geladen</option></select>
                                        <button type="button" class="btn btn-primary btn-sm audio-icon-button audio-source-apply" title="Quelle übernehmen" aria-label="Quelle übernehmen" disabled>&gt;</button>
                                    </div>
                                </div>
                                <div class="audio-field">
                                    <label class="audio-label">Lautstärke</label>
                                    <div class="audio-volume-row">
                                        <input class="audio-volume" type="range" min="0" max="100" step="1" value="0" aria-label="Lautstärke" disabled>
                                        <output class="audio-volume-value">-</output>
                                    </div>
                                </div>
                                <div class="audio-field audio-mute-row">
                                    <div><span class="audio-label">Stummschaltung</span><span class="audio-state"><span class="audio-mute-icon" aria-hidden="true"></span><span class="audio-mute-state"></span></span></div>
                                    <div class="form-check form-switch m-0">
                                        <input class="form-check-input audio-mute" type="checkbox" role="switch" aria-label="Stummschaltung" disabled>
                                    </div>
                                </div>
                                <div class="audio-field audio-group-row">
                                    <div><span class="audio-label">Gruppierung</span><span class="audio-state audio-group-state"></span></div>
                                    <button type="button" class="btn btn-outline-danger btn-sm audio-ungroup" disabled>Gruppe verlassen</button>
                                </div>
                                <div class="audio-error" role="status" aria-live="polite"></div>
                            </div>
                        </article>
                    <?php } ?>
                </section>
            <?php } ?>
        </main>

        <?php echo functionFooterHtml($config); ?>
    </div>
</div>

<div id="audioHealthModal" class="audio-modal" role="dialog" aria-modal="true" aria-labelledby="audioHealthModalTitle" aria-hidden="true">
    <div class="audio-modal-dialog">
        <div class="audio-modal-header">
            <button type="button" class="audio-modal-close" aria-label="Schliessen">&times;</button>
            <h2 id="audioHealthModalTitle" class="h5 mb-0">Verbindungsdetails</h2>
        </div>
        <div id="audioHealthModalBody" class="audio-modal-body"></div>
        <div class="audio-modal-footer">
            <button type="button" class="btn btn-secondary audio-modal-close">Schliessen</button>
        </div>
    </div>
</div>
</body>
</html>
