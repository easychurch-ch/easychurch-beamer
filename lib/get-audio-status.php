<?php
/**
 * Async Status-Endpoint fuer den einem Beamer zugeordneten LinkPlay-Verstaerker.
 */

require_once('functions.php');

functionSendSecurityHeaders(true);

$config = functionGetConfig();
$beamername = isset($_GET['beamer']) ? "".$_GET['beamer'] : '';
$beamer = functionFindBeamer($config, $beamername);

if ($beamer === null || !isset($beamer->audioAmplifier)) {
    http_response_code(404);
    echo json_encode(array('error' => 'Audio-Verstaerker nicht gefunden.'));
    exit;
}

if (!functionCan('view', $config)) {
    http_response_code(403);
    echo json_encode(array('error' => 'Keine Berechtigung oder Sitzung abgelaufen.'));
    exit;
}
$allowedToOperate = functionAllowedToOperate($config);

$payload = functionGetAudioStatusPayload($beamer, $allowedToOperate);
if (!$allowedToOperate) {
    unset($payload["host"], $payload["webUrl"]);
}
echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
