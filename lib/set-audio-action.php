<?php
/**
 * Async Aktions-Endpoint fuer LinkPlay-Quelle, Lautstaerke und Gruppierung.
 */

require_once('functions.php');

functionSendSecurityHeaders(true);
functionRequireSameSitePost();

$config = functionGetConfig();
$beamername = isset($_POST['beamer']) ? "".$_POST['beamer'] : '';
$operation = isset($_POST['operation']) ? "".$_POST['operation'] : '';
$value = isset($_POST['value']) ? "".$_POST['value'] : '';
$beamer = functionFindBeamer($config, $beamername);

if ($beamer === null || !isset($beamer->audioAmplifier)) {
    http_response_code(404);
    echo json_encode(array('error' => 'Audio-Verstaerker nicht gefunden.'));
    exit;
}

$allowedToOperate = functionAllowedToOperate($config);
if (!$allowedToOperate) {
    http_response_code(403);
    echo json_encode(array('error' => functionIsPlugin()
        ? 'Dir fehlt das Recht, den Verstärker zu bedienen, oder die Sitzung ist abgelaufen. Bitte die App im Portal neu öffnen.'
        : 'Audio-Verstaerker darf aus diesem Netzwerk nicht bedient werden.'));
    exit;
}

$host = trim("".$beamer->audioAmplifier->host);
$volumeLimits = functionGetLinkPlayVolumeLimits($beamer->audioAmplifier);
$result = false;
if ($operation === 'source') {
    $result = functionSetLinkPlaySource($host, $value);
} elseif ($operation === 'volume' && preg_match('/^\d{1,3}$/', $value)) {
    $result = functionSetLinkPlayVolume($host, intval($value), $volumeLimits['min'], $volumeLimits['max']);
} elseif ($operation === 'mute') {
    $result = functionSetLinkPlayMute($host, $value);
} elseif ($operation === 'ungroup') {
    $result = functionUngroupLinkPlay($host);
} else {
    http_response_code(400);
    echo json_encode(array('error' => 'Unbekannte oder ungueltige Audio-Aktion.'));
    exit;
}

if (!$result) {
    http_response_code(502);
    echo json_encode(array('error' => 'LinkPlay-Aktion fehlgeschlagen.'));
    exit;
}

functionAudit($config, $beamername . ' Audio: ' . $operation . ' ' . $value);

usleep(250000);
echo json_encode(functionGetAudioStatusPayload($beamer, $allowedToOperate), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
