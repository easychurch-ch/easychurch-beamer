<?php
declare(strict_types=1);

// Einstiegspunkt im Portal: loest das Start-Ticket ein (?ec_ticket=...&ec_path=...) und oeffnet die eigene Sitzung.
// Eigenstaendig gibt es diese Seite nicht.
require __DIR__ . '/lib/functions.php';

if (!functionIsPlugin()) {
    http_response_code(404);
    exit;
}
require __DIR__ . '/lib/portal.php';

function startFailed(int $status, string $message): never
{
    http_response_code($status);
    echo '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>Anmeldung nicht möglich</title><link rel="stylesheet" href="css/bootstrap.min.css"></head><body><main class="container py-5">'
        . '<div class="alert alert-danger" role="alert"><strong>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8')
        . '</strong> Bitte die App im Portal neu öffnen.</div></main></body></html>';
    exit;
}

function landing(string $requested): never
{
    header('Location: ' . functionBasePath() . functionLandingPath($requested), true, 303);
    exit;
}

functionSendSecurityHeaders();
$ticket = (string) ($_GET['ec_ticket'] ?? '');
if ($ticket === '') {
    // Schon angemeldet (Seite neu geladen): direkt weiter
    if (functionCan('view')) {
        landing((string) ($_GET['ec_path'] ?? ''));
    }
    startFailed(400, 'Es fehlt das Start-Ticket.');
}

try {
    $secret = (string) functionSetting('secret', functionSetting('ticket_secret', ''));
    $apiKey = (string) functionSetting('api_key', '');
    $decoded = Ticket::decode($ticket, $secret, (string) functionSetting('plugin_id', 'beamer'), (string) functionSetting('ticket_issuer', ''));
    $claims = $decoded['claims'];
    // Ohne gemeinsames Secret muss das Portal das Ticket beim Einloesen pruefen
    if (!$decoded['verified'] && $apiKey === '') {
        throw new TicketError('Weder Secret noch API-Schlüssel sind eingerichtet.');
    }
    if (!functionUseTicket((string) $claims['jti'], (int) $claims['exp'])) {
        throw new TicketError('Das Ticket wurde schon verwendet.');
    }
    $user = $claims['user'];
    $by = $claims['impersonated_by'] ?? null;
    if ($apiKey !== '') {
        // Einmaliges Einloesen beim Portal (POST /api/plugin/v1/ticket). Die Antwort des Portals gilt vor dem Ticket.
        $apiUrl = (string) functionSetting('api_url', '');
        $response = (new PortalClient($apiUrl, $apiKey))->redeemTicket($ticket);
        if (is_array($response['user'] ?? null) && isset($response['user']['id'], $response['user']['permissions'])) {
            $user = $response['user'];
        }
        $by = $response['impersonated_by'] ?? $by;
    }
} catch (TicketError | PortalError $e) {
    error_log('Beamer Start-Ticket: ' . $e->getMessage());
    startFailed(403, 'Die Anmeldung über das Portal hat nicht geklappt.');
}

$by = is_array($by) ? (string) ($by['name'] ?? $by['id'] ?? '') : (is_scalar($by) ? (string) $by : '');
$login = functionLoginFromTicketUser($user, $by !== '' ? mb_substr($by, 0, 60) : null, BEAMER_SESSION_SECONDS);
if ($login === null) {
    startFailed(403, 'Dir fehlt das Recht für diese App, oder dein Konto ist nicht aktiv.');
}

// Sitzung zum Schreiben oeffnen (sonst wird sie nur gelesen)
$sessions = functionPluginDataDir() . '/sessions';
if (!is_dir($sessions)) {
    mkdir($sessions, 0700, true);
}
session_save_path($sessions);
ini_set('session.gc_maxlifetime', (string) BEAMER_SESSION_SECONDS);
ini_set('session.gc_probability', '1');
session_name(functionSessionName());
session_start([
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
    'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'cookie_path' => functionBasePath(),
    'use_strict_mode' => true,
]);
session_regenerate_id(true);
$_SESSION['portal'] = $login;
session_write_close();
landing((string) ($_GET['ec_path'] ?? ''));
