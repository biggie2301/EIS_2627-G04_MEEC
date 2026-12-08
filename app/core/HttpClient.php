<?php
/* =============================================================================
   HttpClient — calls external APIs from PHP (OSRM, MockGateway).
   -----------------------------------------------------------------------------
   External APIs are always called from the server, never from the browser:
   the MockGateway key stays secret and the price is computed with a distance
   the client cannot change.
       $route = HttpClient::getJson('https://router.project-osrm.org/route/v1/driving/...');
       $pay   = HttpClient::postJson($url, ['amount' => 9.70, 'currency' => 'EUR'],
                                     ['Authorization: Bearer ' . $key]);
   Any failure (no internet, timeout, error status, invalid JSON) throws an
   ApiException with status 502, so the page can show a clear message.
   ============================================================================= */
class HttpClient
{
    private const USER_AGENT = 'CMS-EIS-G04/1.0 (FEUP student project)';

    public static function getJson(string $url, array $headers = []): array
    {
        return self::send('GET', $url, null, $headers);
    }

    public static function postJson(string $url, array $body, array $headers = []): array
    {
        $headers[] = 'Content-Type: application/json';
        return self::send('POST', $url, json_encode($body), $headers);
    }

    private static function send(string $method, string $url, ?string $body, array $headers): array
    {
        if (!function_exists('curl_init')) {
            throw new ApiException('The PHP curl extension is not enabled (php.ini: extension=curl)', 500);
        }
        $host = parse_url($url, PHP_URL_HOST) ?: $url;
        $headers[] = 'Accept: application/json';

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_USERAGENT      => self::USER_AGENT,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 15,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        /* Windows/XAMPP: if php.ini has no certificate bundle, use XAMPP's own */
        if (!ini_get('curl.cainfo')) {
            foreach (['C:/xampp/apache/bin/curl-ca-bundle.crt', 'C:/xampp/php/extras/ssl/cacert.pem'] as $ca) {
                if (is_file($ca)) {
                    curl_setopt($ch, CURLOPT_CAINFO, $ca);
                    break;
                }
            }
        }

        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            throw new ApiException("Could not reach $host ($error)", 502);
        }
        $data = json_decode($raw, true);
        if ($status >= 400) {
            $detail = is_array($data) ? ($data['message'] ?? $data['error'] ?? '') : '';
            throw new ApiException(trim("$host answered with error $status. " . (is_string($detail) ? $detail : '')), 502);
        }
        if (!is_array($data)) {
            throw new ApiException("$host sent an answer that is not JSON", 502);
        }
        return $data;
    }
}
