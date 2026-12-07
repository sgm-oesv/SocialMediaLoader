<?php
declare(strict_types=1);

namespace SMF;

/** Dünner cURL-Wrapper mit Timeout und Status-Prüfung. */
final class Http
{
    /** @return array{0:int,1:string} [status, body] */
    public static function get(string $url, array $headers = [], int $timeout = 15): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 5,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_USERAGENT      => 'SocialMediaLoader/1.0',
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $body = curl_exec($ch);
        if ($body === false) {
            $err = curl_error($ch);
            throw new \RuntimeException("HTTP-Fehler: $err");
        }
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        // curl_close() weglassen: seit PHP 8.0 No-Op, ab 8.5 deprecated
        if ($status >= 400) {
            throw new \RuntimeException("HTTP $status von $url: " . mb_substr((string)$body, 0, 300));
        }
        return [$status, (string)$body];
    }

    /** @return array<mixed> dekodierte JSON-Antwort */
    public static function getJson(string $url, array $headers = [], int $timeout = 15): array
    {
        $headers[] = 'Accept: application/json';
        [, $body] = self::get($url, $headers, $timeout);
        $data = json_decode($body, true);
        if (!is_array($data)) {
            throw new \RuntimeException("Ungültige JSON-Antwort von $url: " . mb_substr($body, 0, 200));
        }
        return $data;
    }
}
