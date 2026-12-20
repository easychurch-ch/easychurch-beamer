<?php
/**
 * get-status.php
 *
 * Async Status-Endpoint fuer einen einzelnen Beamer.
 * Wird per AJAX/fetch pro Beamer aufgerufen, damit die Hauptseite
 * nicht auf alle PJLink-Abfragen warten muss.
 *
 * Request-Parameter:
 *   beamer  Name des Beamers (muss in config.xml existieren)
 *
 * @author     René Zimmerli
 * @copyright  2020 René Zimmerli
 * @license    http://www.php.net/license/3_0.txt  PHP License 3.0
 */

require_once('pjlink.class.php');
require_once('functions.php');

functionSendSecurityHeaders(true);

$config = functionGetConfig();
$beamername = isset($_GET['beamer']) ? "".$_GET['beamer'] : '';
$beamer = functionFindBeamer($config, $beamername);

if ($beamer === null) {
    http_response_code(404);
    echo json_encode(array('error' => 'Beamer nicht gefunden.'));
    exit;
}

if (!functionCan('view', $config)) {
    http_response_code(403);
    echo json_encode(array('error' => 'Keine Berechtigung oder Sitzung abgelaufen.'));
    exit;
}
$allowedToOperate = functionAllowedToOperate($config);

$payload = functionGetBeamerStatusPayload($beamer, $allowedToOperate, $config);
if (!$allowedToOperate) {
    // Interne Adressen nur an Geraete im Mitarbeiter-WLAN weitergeben
    unset($payload["host"], $payload["webUrl"]);
}
echo json_encode($payload);
