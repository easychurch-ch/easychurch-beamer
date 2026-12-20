<?php
declare(strict_types=1);

/**
 * portal.php
 *
 * Anbindung an das Portal easychurch (nur Plugin-Betrieb, PHP 8.2):
 * Start-Ticket pruefen, beim Portal einloesen, Anmeldung in der eigenen Sitzung ablegen.
 */

final class TicketError extends RuntimeException
{
}


// Start-Ticket des Portals: JWT mit HS256. Prüft Aufbau, Signatur, Ablauf, Zielgruppe (aud) und Aussteller (iss).
// Die Einmaligkeit sichert zusätzlich das Portal beim Einlösen und die App über die jti-Liste.
final class Ticket
{
    // Gibt die Behauptungen (claims) zurück; 'verified' ist false, wenn kein gemeinsames Secret eingestellt ist.
    public static function decode(string $jwt, ?string $secret, string $audience, ?string $issuer = null, ?int $now = null): array
    {
        $now ??= time();
        $parts = explode('.', $jwt);
        if (strlen($jwt) > 8192 || count($parts) !== 3) {
            throw new TicketError('Das Ticket ist kein gültiges JWT.');
        }
        [$head, $body, $signature] = $parts;
        // Nur HS256: «none» oder ein anderes Verfahren wird nie akzeptiert
        if ((self::json($head)['alg'] ?? null) !== 'HS256') {
            throw new TicketError('Das Ticket nutzt ein nicht erlaubtes Signaturverfahren.');
        }
        $verified = false;
        if ($secret !== null && $secret !== '') {
            if (!hash_equals(self::encode(hash_hmac('sha256', "$head.$body", $secret, true)), $signature)) {
                throw new TicketError('Die Signatur des Tickets stimmt nicht.');
            }
            $verified = true;
        }
        $claims = self::json($body);


        $exp = $claims['exp'] ?? null;
        if (!is_int($exp) && !is_float($exp)) {
            throw new TicketError('Das Ticket hat kein Ablaufdatum.');
        }
        if ($exp < $now - 5) {
            throw new TicketError('Das Ticket ist abgelaufen.');
        }
        if ($exp > $now + 600) {
            throw new TicketError('Das Ticket hat ein unplausibles Ablaufdatum.');
        }
        $aud = $claims['aud'] ?? null;
        if (!(is_string($aud) ? $aud === $audience : (is_array($aud) && in_array($audience, $aud, true)))) {
            throw new TicketError('Das Ticket gilt nicht für diese App.');
        }
        if ($issuer !== null && $issuer !== '' && ($claims['iss'] ?? null) !== $issuer) {
            throw new TicketError('Das Ticket stammt von einem unbekannten Aussteller.');
        }
        foreach (['jti', 'sub'] as $name) {
            if (!isset($claims[$name]) || !is_scalar($claims[$name]) || (string) $claims[$name] === '') {
                throw new TicketError("Im Ticket fehlt «{$name}».");
            }
        }
        if (!is_array($claims['user'] ?? null)) {
            throw new TicketError('Im Ticket fehlen die Benutzerdaten.');
        }
        return ['claims' => $claims, 'verified' => $verified];
    }


    public static function encode(string $binary): string
    {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }


    private static function json(string $part): array
    {
        $raw = base64_decode(strtr($part, '-_', '+/') . str_repeat('=', (4 - strlen($part) % 4) % 4), true);
        $data = $raw === false ? null : json_decode($raw, true);
        if (!is_array($data)) {
            throw new TicketError('Das Ticket ist beschädigt.');
        }
        return $data;
    }
}

final class PortalError extends RuntimeException
{
}

// Zugriff auf die Plugin-API v1 des Portals. Die App weist sich mit ihrem eigenen Schlüssel aus
// (Authorization: Bearer <api_key>), nicht mit dem Ticket. Kein Zugriff auf die Datenbank des Portals.
final class PortalClient
{
    // $transport: fn(string $url, array $headers, string $body): array{0:int,1:string} (für Tests)
    public function __construct(
        private readonly string $apiUrl,
        private readonly string $apiKey,
        private readonly ?Closure $transport = null,
    ) {
        if ($apiUrl === '' || $apiKey === '') {
            throw new PortalError('Portal-Adresse oder API-Schlüssel fehlen.');
        }
    }

    // Löst ein Start-Ticket einmalig ein (POST /api/plugin/v1/ticket) und gibt die Antwort des Portals zurück.
    public function redeemTicket(string $ticket): array
    {
        return $this->post('/ticket', ['ticket' => $ticket]);
    }

    private function post(string $path, array $payload): array
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $headers = ['Authorization: Bearer ' . $this->apiKey, 'Content-Type: application/json', 'Accept: application/json'];
        [$status, $response] = $this->transport !== null
            ? ($this->transport)($this->apiUrl . $path, $headers, $body)
            : $this->curl($this->apiUrl . $path, $headers, $body);
        $data = json_decode($response, true);
        if ($status < 200 || $status >= 300) {
            throw new PortalError("Das Portal hat die Anfrage abgelehnt (HTTP $status).");
        }
        return is_array($data) ? $data : [];
    }

    private function curl(string $url, array $headers, string $body): array
    {
        $handle = curl_init($url);
        curl_setopt_array($handle, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 6,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        ]);
        $response = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $error = curl_error($handle);
        curl_close($handle);
        if ($response === false) {
            throw new PortalError('Das Portal ist nicht erreichbar: ' . $error);
        }
        return [$status, (string) $response];
    }
}

/**
 * Aus den Benutzerdaten des Tickets den Sitzungseintrag bauen. Gibt null zurueck, wenn der Benutzer inaktiv ist
 * oder keines der Rechte der App hat. $user['permissions'] ist eine Liste mit Kurznamen ["view", "operate"]
 * (oder eine Zuordnung {"view": true}).
 */
function functionLoginFromTicketUser(array $user, ?string $impersonatedBy, int $seconds): ?array
{
    if (($user['active'] ?? true) === false || !isset($user['id']) || !is_scalar($user['id']) || (string) $user['id'] === '') {
        return null;
    }
    $permissions = $user['permissions'] ?? [];
    $keys = is_array($permissions) && !array_is_list($permissions) ? array_keys(array_filter($permissions)) : (array) $permissions;
    $rights = array_values(array_filter(['view', 'operate', 'admin'], static fn (string $right): bool => in_array($right, $keys, true)));
    if ($rights === []) {
        return null;
    }
    $name = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string) ($user['name'] ?? $user['id'])));
    return [
        'id' => (string) $user['id'],
        'name' => mb_substr($name, 0, 60),
        'rights' => $rights,
        'impersonated_by' => $impersonatedBy,
        'until' => time() + $seconds,
        'csrf' => bin2hex(random_bytes(16)),
    ];
}

/**
 * Ein Ticket gilt nur einmal: die Kennung (jti) wird als Datei angelegt; gibt es sie schon, ist das Ticket verbraucht.
 * Alte Dateien werden aufgeraeumt.
 */
function functionUseTicket(string $jti, int $expires): bool
{
    $dir = functionPluginDataDir() . '/tickets';
    if (!is_dir($dir)) {
        mkdir($dir, 0700, true);
    }
    foreach (glob($dir . '/*') ?: [] as $old) {
        if (is_file($old) && filemtime($old) < time() - 900) {
            @unlink($old);
        }
    }
    $handle = @fopen($dir . '/' . hash('sha256', $jti), 'x');
    if ($handle === false) {
        return false;
    }
    fwrite($handle, (string) $expires);
    fclose($handle);
    return true;
}

/** Ziel nach der Anmeldung: nur Seiten dieser App, nie eine freie Adresse */
function functionLandingPath(string $requested): string
{
    $allowed = ['index.php', 'audio.php', 'settings.php'];
    if (preg_match('/^([a-z]+\.php)(\?[A-Za-z0-9=&_.,-]{0,200})?$/', ltrim($requested, '/'), $m) && in_array($m[1], $allowed, true)) {
        return $m[1] . ($m[2] ?? '');
    }
    return 'index.php';
}
