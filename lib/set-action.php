<?php
/**
 * set-action.php
 *
 * Async Action-Endpoint fuer einen einzelnen Beamer (Ein/Aus/Quelle wechseln).
 * Fuehrt die Aktion per PJLink aus und liefert danach den aktuellen Status
 * im selben JSON-Format wie get-status.php zurueck.
 *
 * POST-Parameter:
 *   beamer     Name des Beamers (muss in config.xml existieren)
 *   operation  'Ein' | 'Aus' | 'Submit'
 *   quelle     Quellcode, nur relevant bei operation=Submit
 *
 * @author     René Zimmerli
 * @copyright  2020 René Zimmerli
 * @license    http://www.php.net/license/3_0.txt  PHP License 3.0
 */

require_once('pjlink.class.php');
require_once('functions.php');

functionSendSecurityHeaders(true);
functionRequireSameSitePost();

$config = functionGetConfig();
$beamername = isset($_POST['beamer']) ? "".$_POST['beamer'] : '';
$operation  = isset($_POST['operation']) ? "".$_POST['operation'] : '';
$quelle     = isset($_POST['quelle']) ? "".$_POST['quelle'] : '';

$beamer = functionFindBeamer($config, $beamername);

if ($beamer === null) {
    http_response_code(404);
    echo json_encode(array('error' => 'Beamer nicht gefunden.'));
    exit;
}

$allowedToOperate = functionAllowedToOperate($config);

if (!$allowedToOperate) {
    http_response_code(403);
    echo json_encode(array(
        'error' => functionIsPlugin()
            ? 'Dir fehlt das Recht, die Projektoren zu bedienen, oder die Sitzung ist abgelaufen. Bitte die App im Portal neu öffnen.'
            : functionUnauthorizedHint(isset($config) ? $config : null),
    ));
    exit;
}

$host = "".($beamer->host);
$pass = "".($beamer->password);

$PJLinkBeamer = new PJLink(functionGetPjlinkClass($beamer, $config));
$PJLinkBeamer->setDevice($host, $pass);

$result = false;

switch ($operation) {
    case 'Ein':
        $result = $PJLinkBeamer->powerOn();
        break;
    case 'Aus':
        $result = $PJLinkBeamer->powerOff();
        break;
    case 'Submit':
        // Nur Quellen aus der Konfiguration zulassen (der Wert geht sonst ungeprueft in den PJLink-Befehl)
        if (!functionIsConfiguredSource($beamer, $quelle)) {
            http_response_code(400);
            echo json_encode(array('error' => 'Unbekannte Quelle.'));
            exit;
        }
        $result = $PJLinkBeamer->setInput($quelle);
        break;
    default:
        http_response_code(400);
        echo json_encode(array('error' => 'Unbekannte Aktion.'));
        exit;
}

if ($result === false) {
    $pjlinkError = $PJLinkBeamer->getError() !== ''
        ? $PJLinkBeamer->getError()
        : $PJLinkBeamer->getResponseText();

    if (($operation === 'Ein' || $operation === 'Aus') && functionSetWebPowerState($host, $operation === 'Ein')) {
        usleep(800000);
        functionAudit($config, $beamername . ': ' . $operation . ' (HTTP-Fallback)');
        $payload = functionGetBeamerStatusPayload($beamer, $allowedToOperate, $config);
        $payload['actionSource'] = 'web-fallback';
        $payload['actionMessage'] = 'PJLink nicht verfügbar, HTTP-Fallback verwendet.';
        echo json_encode($payload);
        exit;
    }

    http_response_code(502);
    echo json_encode(array(
        'error' => 'PJLink-Aktion fehlgeschlagen.',
        'details' => ($operation === 'Ein' || $operation === 'Aus')
            ? $pjlinkError . '; HTTP-Fallback ebenfalls fehlgeschlagen.'
            : $pjlinkError,
    ));
    exit;
}

functionAudit($config, $beamername . ': ' . $operation . ($operation === 'Submit' ? ' Quelle ' . $quelle : ''));

// Der Power-Zustand wird von der Weboberflaeche nicht immer sofort aktualisiert.
usleep(800000);

echo json_encode(functionGetBeamerStatusPayload($beamer, $allowedToOperate, $config));
