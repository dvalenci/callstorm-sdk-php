<?php

declare(strict_types=1);

namespace Callstorm\Http;

use Callstorm\Exception\TransportException;

/**
 * Default transport built on ext-curl.
 */
final class CurlTransport implements Transport
{
    /**
     * @param float $timeout        Total request timeout in seconds.
     * @param float $connectTimeout Connection timeout in seconds.
     */
    public function __construct(
        private readonly float $timeout = 30.0,
        private readonly float $connectTimeout = 10.0,
    ) {
    }

    public function send(Request $request): Response
    {
        $handle = curl_init();
        if ($handle === false) {
            throw new TransportException('Unable to initialise cURL.');
        }

        $headerLines = ['Expect:'];
        foreach ($request->headers as $name => $value) {
            $headerLines[] = $name . ': ' . $value;
        }

        /** @var array<string, string[]> $responseHeaders */
        $responseHeaders = [];

        $options = [
            CURLOPT_URL => $request->url,
            CURLOPT_CUSTOMREQUEST => $request->method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER => $headerLines,
            CURLOPT_TIMEOUT_MS => (int) round($this->timeout * 1000),
            CURLOPT_CONNECTTIMEOUT_MS => (int) round($this->connectTimeout * 1000),
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$responseHeaders): int {
                $length = strlen($line);
                $separator = strpos($line, ':');
                if ($separator !== false) {
                    $name = strtolower(trim(substr($line, 0, $separator)));
                    $value = trim(substr($line, $separator + 1));
                    $responseHeaders[$name][] = $value;
                }

                return $length;
            },
        ];

        if ($request->body !== null) {
            $options[CURLOPT_POSTFIELDS] = $request->body;
        }

        curl_setopt_array($handle, $options);

        $body = curl_exec($handle);
        if ($body === false) {
            $message = curl_error($handle);
            $errno = curl_errno($handle);
            curl_close($handle);

            throw new TransportException(sprintf('cURL error %d: %s', $errno, $message), $errno);
        }

        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        curl_close($handle);

        return new Response($status, $responseHeaders, is_string($body) ? $body : '');
    }
}
