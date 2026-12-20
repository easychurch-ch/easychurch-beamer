<?php
    require_once('lib/pjlink.class.php');
    require_once('lib/functions.php');

    functionSendSecurityHeaders();
    $config = functionGetConfig();
    functionRequirePage('view', $config);
    $pageTitle = isset($config->pageTitle) && trim("".$config->pageTitle) !== ''
        ? trim("".$config->pageTitle)
        : 'Projektor Manager';
    $pageDescription = isset($config->pageDescription) && trim("".$config->pageDescription) !== ''
        ? trim("".$config->pageDescription)
        : 'Mit dieser Seite können alle fix installierten Projektoren im Gebäude verwaltet werden.';
    $escapedPageTitle = htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8');
    $escapedPageDescription = htmlspecialchars($pageDescription, ENT_QUOTES, 'UTF-8');

    /** Datei-URL mit Aenderungszeit, damit Browser-Caches nach Updates erneuert werden */
    function asset($path) {
        $file = __DIR__ . '/' . $path;
        return htmlspecialchars($path . (is_file($file) ? '?v=' . filemtime($file) : ''), ENT_QUOTES, 'UTF-8');
    }

    $floorLabels = array(
        'OG' => 'OG · Obergeschoss',
        'EG' => 'EG · Erdgeschoss',
        'UG' => 'UG · Untergeschoss',
        'other' => 'Weitere Projektoren',
    );
    $floorNames = array('OG' => 'Obergeschoss', 'EG' => 'Erdgeschoss', 'UG' => 'Untergeschoss', 'other' => 'Weitere Projektoren');
    $floorShort = array('OG' => 'OG', 'EG' => 'EG', 'UG' => 'UG', 'other' => '+');
    $floorDevices = array('OG' => array(), 'EG' => array(), 'UG' => array(), 'other' => array());
    foreach ($config->devices->children() as $beamer) {
        $beamername = "".($beamer->name);
        $floor = preg_match('/^B-(OG|EG|UG)-/', $beamername, $matches) ? $matches[1] : 'other';
        $floorDevices[$floor][] = $beamer;
    }
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="description" content="<?php echo $escapedPageDescription; ?>">
    <meta name="author" content="René Zimmerli">
    <meta name="robots" content="noindex, nofollow">
    <meta name="color-scheme" content="light dark">
    <meta name="theme-color" content="#1e1d1c">
    <title><?php echo $escapedPageTitle; ?></title>
    <?php echo functionIconHtml(); ?>
    <link rel="preload" href="fonts/montserrat-latin.woff2" as="font" type="font/woff2" crossorigin>
    <script src="<?php echo asset('js/init.js'); ?>"></script>
    <link rel="stylesheet" href="css/bootstrap.min.css">
    <link rel="stylesheet" href="<?php echo asset('css/app.css'); ?>">
    <script src="<?php echo asset('js/shell.js'); ?>" defer></script>
    <script src="<?php echo asset('js/app.js'); ?>" defer></script>
</head>
<body>
<a class="skip" href="#inhalt">Zum Inhalt springen</a>

<div class="shell">

    <aside class="sidebar" aria-label="Seitenleiste">
        <a class="brand" href="./" aria-label="Zur Startseite"><?php echo functionBrandHtml($config, 170, 53); ?></a>
        <nav aria-label="Navigation">
            <div>
                <h2>Projektoren</h2>
                <ul>
                    <?php foreach ($floorDevices as $floor => $devices) { if (count($devices) === 0) { continue; } ?>
                    <li><a href="#sec-<?php echo strtolower($floor); ?>"><span><?php echo htmlspecialchars($floorShort[$floor]); ?></span><?php echo htmlspecialchars($floorNames[$floor]); ?></a></li>
                    <?php } ?>
                </ul>
            </div>
            <div>
                <h2>Weiteres</h2>
                <ul>
                    <li><a href="index.php" aria-current="page">Projektoren</a></li>
                    <li><a href="audio.php">Audio-Steuerung</a></li>
                    <li><a href="#doku">Dokumentation</a></li>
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
                <a class="page-link" href="audio.php">Audio</a>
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
                    <h1><?php echo $escapedPageTitle; ?></h1>
                    <p><?php echo $escapedPageDescription; ?></p>
                </div>
                <button type="button" class="btn btn-primary" id="refresh">Aktualisieren</button>
            </div>
            <div id="unauthorized-alert" class="alert alert-danger" role="alert" hidden>
                <?php if (functionIsPlugin()) { ?>
                Dir fehlt das Recht, die Projektoren zu bedienen. Bitte melde dich beim Administrator.
                <?php } else { ?>
                <?php echo htmlspecialchars(functionUnauthorizedHint($config), ENT_QUOTES, 'UTF-8'); ?>
                <?php } ?>
            </div>
            <div id="floorAccordion" class="floor-accordion">
            <?php
            foreach ($floorDevices as $floor => $devices) {
                if (count($devices) === 0) {
                    continue;
                }
                $isOpen = $floor === 'OG';
                $panelId = 'floor-' . strtolower($floor);
                echo '<section class="floor-section" id="sec-' . strtolower($floor) . '">';
                echo '<h2 class="m-0"><button type="button" class="floor-toggle" aria-expanded="' . ($isOpen ? 'true' : 'false') . '" aria-controls="' . $panelId . '">';
                echo '<span class="floor-title">' . htmlspecialchars($floorLabels[$floor]) . '</span>';
                echo '<span class="floor-count">' . count($devices) . '</span></button></h2>';
                echo '<div id="' . $panelId . '" class="floor-panel"' . ($isOpen ? '' : ' hidden') . '>';
                echo '<div class="projector-grid">';
                foreach ($devices as $beamer) {
                    $beamername = "".($beamer->name);
                    $escapedBeamername = htmlspecialchars($beamername, ENT_QUOTES, 'UTF-8');
                    echo '<article class="beamer-card" data-beamer="' . $escapedBeamername . '">';
                    echo '<header class="beamer-card-header"><div class="beamer-status"><span class="spinner-border beamer-status-spinner text-secondary" role="status" aria-label="Status wird geladen"></span></div>';
                    echo '<h3 class="beamer-card-title">' . htmlspecialchars($beamername, ENT_QUOTES, 'UTF-8') . '</h3><div class="beamer-action"></div><div class="beamer-web">-</div></header>';
                    echo '<div class="beamer-card-body">';
                    echo '<div class="beamer-field-label">Video Quelle</div><div class="beamer-field-value beamer-quelle">-</div>';
                    if (isset($beamer->audioAmplifier) && trim("".$beamer->audioAmplifier->host) !== '') {
                        $audioName = htmlspecialchars(trim("".$beamer->audioAmplifier->name), ENT_QUOTES, 'UTF-8');
                        echo '<div class="beamer-audio-section"">';
                        echo '<div class="beamer-audio-header"><div class="beamer-audio-status"><span class="spinner-border beamer-status-spinner text-secondary" role="status" aria-label="Audio-Status wird geladen"></span></div>';
                        echo '<h4 class="beamer-audio-title">' . $audioName . ' <span>(Audio)</span></h4><div class="beamer-audio-web">-</div></div>';
                        echo '<div class="beamer-field-label">Audio Quelle</div>';
                        echo '<div class="beamer-audio-source-control"><select class="form-select form-select-sm beamer-audio-quelle-select" aria-label="Audio Quelle für ' . $escapedBeamername . '" disabled>';
                        echo '<option>Wird geladen</option></select><button type="button" class="btn btn-primary btn-sm beamer-audio-source-btn" title="Ausgewählte Audioquelle übernehmen" aria-label="Ausgewählte Audioquelle übernehmen" disabled>';
                        echo '<span class="beamer-source-arrow" aria-hidden="true">&#10142;</span></button></div>';
                        echo '<div class="beamer-volume-block"><div class="beamer-volume-heading"><div class="beamer-field-label">Lautstärke</div><output class="beamer-volume-value">-</output></div>';
                        echo '<input type="range" class="beamer-volume-slider" min="0" max="100" step="1" value="0" aria-label="Lautstärke für ' . $escapedBeamername . '" disabled></div>';
                        echo '<div class="beamer-grouping-block"><div class="beamer-field-label">Gruppierung</div>';
                        echo '<div class="form-check form-switch beamer-grouping-switch-wrap m-0"><input class="form-check-input beamer-grouping-switch" type="checkbox" role="switch" disabled ';
                        echo 'title="Klicke hier, um die Gruppierung aufzulösen" aria-label="Gruppierung für ' . $escapedBeamername . ' auflösen"></div></div>';
                        echo '<div class="beamer-now-playing" hidden><img class="beamer-cover" alt="Cover" hidden><div class="beamer-track-text"><div class="beamer-track-title"></div><div class="beamer-track-detail"></div></div></div></div>';
                    }
                    echo '</div></article>';
                }
                echo '</div></div></section>';
            }
            ?>
            </div>
            <section class="documentation-panel" id="doku">
                <h2>Dokumentation</h2>
                <p>Powerpoint präsentieren und Filme abspielen, wie alles geht findest Du auf den folgenden weiterführenden Infos.</p>
                <p>
                    <a class="btn btn-primary" href="https://apps.apple.com/us/app/wireless-image-utility/id465540941" target="_blank" rel="noopener">NEC Utility</a>
                    <a class="btn btn-primary" href="https://www.sharp-nec-displays.com/dl/en/soft/multipresenter/index.html" target="_blank" rel="noopener">NEC Multipresenter</a>
                    <?php if (functionHasChromecastGuide()) { ?><a class="btn btn-primary" href="chromecast_anleitung.pdf" target="_blank" rel="noopener">Chromecast</a><?php } ?>
                    <a class="btn btn-primary" href="https://www.barco.com/ch-de/product/clickshare-desktop-app" target="_blank" rel="noopener">ClickShare</a>
                </p>
            </section>
        </main>

        <?php echo functionFooterHtml($config); ?>
    </div>
</div>

<div id="healthModal" class="health-modal" role="dialog" aria-modal="true" aria-labelledby="healthModalTitle">
    <div class="health-modal-dialog">
        <div class="health-modal-header">
            <button type="button" class="health-modal-close" aria-label="Schliessen">&times;</button>
            <h5 id="healthModalTitle">Verbindungsdetails</h5>
        </div>
        <div id="healthModalBody" class="health-modal-body"></div>
        <div class="health-modal-footer">
            <button type="button" class="btn btn-secondary health-modal-close">Schliessen</button>
        </div>
    </div>
</div>
</body>
</html>
