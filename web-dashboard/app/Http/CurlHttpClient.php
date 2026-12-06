<?php

declare(strict_types=1);

namespace WarehouseDashboard\Http;

final class CurlHttpClient implements HttpClientInterface
{
    /**
     * @param list<string> $headers
     */
    public function request(
        string $method,
        string $url,
        array $headers,
        ?string $body,
        int $connectTimeoutMs,
        int $timeoutMs,
    ): HttpResponse {
        if (!function_exists('curl_init')) {
            throw new ApiException(
                'PHP cURL extension is not enabled; enable ext-curl to use the dashboard',
            );
        }

        $handle = curl_init();
        if ($handle === false) {
            throw new ApiException('Unable to initialize a cURL handle');
        }

        $options = [
            CURLOPT_URL => $url,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => false,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT_MS => $connectTimeoutMs,
            CURLOPT_TIMEOUT_MS => $timeoutMs,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT => 'WarehouseDashboard/0.1',
        ];

        if ($body !== null) {
            $options[CURLOPT_POSTFIELDS] = $body;
        }

        curl_setopt_array($handle, $options);
        $responseBody = curl_exec($handle);
        $errorNumber = curl_errno($handle);
        $errorMessage = curl_error($handle);
        $statusCode = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        curl_close($handle);

        if ($responseBody === false || $errorNumber !== 0) {
            $message = $errorMessage !== ''
                ? $errorMessage
                : 'unknown cURL error';
            throw new ApiException('API request failed: ' . $message);
        }

        return new HttpResponse($statusCode, (string) $responseBody);
    }
}