<?php

declare(strict_types=1);

namespace SaatPilot\BotanicalSynonyms;

/**
 * Minimal JSON-over-HTTPS fetcher (cURL when available, PHP streams otherwise).
 *
 * Only the two fixed API origins are ever contacted; the only user data in a request is the plant name.
 */
final class HttpFetcher
{
    public const USER_AGENT = 'saatpilot-botanical-synonyms/1.0 (+https://www.saatpilot.de)';

    public function __construct(private readonly int $timeout = 15)
    {
    }

    /**
     * @return mixed Decoded JSON
     *
     * @throws \RuntimeException On network errors, non-2xx status or invalid JSON
     */
    public function __invoke(string $url): mixed
    {
        if (!str_starts_with($url, Lookup::COL_ORIGIN . '/') && !str_starts_with($url, Lookup::GBIF_ORIGIN . '/')) {
            throw new \RuntimeException('Refusing to fetch an unexpected origin.');
        }
        $headers = ['Accept: application/json', 'User-Agent: ' . self::USER_AGENT];
        if (function_exists('curl_init')) {
            $handle = curl_init($url);
            curl_setopt_array($handle, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 3,
                CURLOPT_TIMEOUT => $this->timeout,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            ]);
            $body = curl_exec($handle);
            $status = (int)curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            $error = curl_error($handle);
            curl_close($handle);
        } else {
            $context = stream_context_create(['http' => [
                'method' => 'GET',
                'header' => implode("\r\n", $headers),
                'timeout' => $this->timeout,
                'ignore_errors' => true,
            ]]);
            $body = @file_get_contents($url, false, $context);
            $status = 0;
            $error = $body === false ? 'request failed' : '';
            foreach ($http_response_header ?? [] as $line) {
                if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
                    $status = (int)$m[1];
                }
            }
        }
        if ($body === false || $status < 200 || $status >= 300) {
            throw new \RuntimeException('HTTP request failed (' . ($status ?: $error) . ')');
        }
        return json_decode((string)$body, true, 512, JSON_THROW_ON_ERROR);
    }
}
