<?php

declare(strict_types=1);

namespace Callstorm\Resource;

use InvalidArgumentException;
use Callstorm\Exception\TransportException;
use Callstorm\Http\Request;

/**
 * `/files` — pre-signed uploads to object storage (lead files and audio).
 */
final class Files extends AbstractResource
{
    public const KIND_LEADS = 'leads';
    public const KIND_AUDIO = 'audio';

    private const CONTENT_TYPES = [
        'csv' => 'text/csv',
        'txt' => 'text/plain',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'xls' => 'application/vnd.ms-excel',
        'mp3' => 'audio/mpeg',
        'wav' => 'audio/wav',
        'ogg' => 'audio/ogg',
        'm4a' => 'audio/mp4',
    ];

    /**
     * POST /files/presign (scope `leads:write`).
     *
     * @param string $kind `leads` or `audio`.
     *
     * @return array<string, mixed> `{uploadUrl, key, expiresIn?, method?, headers?}`
     */
    public function presign(string $kind, string $fileName, string $contentType, int $size): array
    {
        return self::asObject($this->client->post('/files/presign', [], [
            'kind' => $kind,
            'fileName' => $fileName,
            'contentType' => $contentType,
            'size' => $size,
        ]));
    }

    /**
     * Presigns and uploads a local file. Returns the storage `key` to reference in other calls
     * (`sourceFileKey` for lead lists).
     *
     * @throws InvalidArgumentException When the file cannot be read.
     * @throws TransportException       When the upload to storage fails.
     */
    public function upload(string $path, string $kind = self::KIND_LEADS, ?string $fileName = null, ?string $contentType = null): string
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new InvalidArgumentException(sprintf('File "%s" does not exist or is not readable.', $path));
        }

        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new InvalidArgumentException(sprintf('Unable to read file "%s".', $path));
        }

        $fileName ??= basename($path);
        $contentType ??= self::contentTypeFor($fileName);

        $presigned = $this->presign($kind, $fileName, $contentType, strlen($contents));
        $this->putPresigned($presigned, $contents, $contentType);

        $key = $presigned['key'] ?? null;
        if (!is_string($key) || $key === '') {
            throw new TransportException('The presign response did not include a storage key.');
        }

        return $key;
    }

    /**
     * Uploads raw contents to a pre-signed URL using the method/headers returned by {@see presign()}
     * (defaults: PUT with the given Content-Type).
     *
     * @param array<string, mixed> $presigned
     *
     * @throws TransportException
     */
    public function putPresigned(array $presigned, string $contents, string $contentType): void
    {
        $uploadUrl = $presigned['uploadUrl'] ?? null;
        if (!is_string($uploadUrl) || $uploadUrl === '') {
            throw new TransportException('The presign response did not include an upload URL.');
        }

        $method = isset($presigned['method']) && is_string($presigned['method']) ? strtoupper($presigned['method']) : 'PUT';

        $headers = [];
        if (isset($presigned['headers']) && is_array($presigned['headers'])) {
            foreach ($presigned['headers'] as $name => $value) {
                if (is_string($name) && is_scalar($value)) {
                    $headers[$name] = (string) $value;
                }
            }
        }
        if (!self::hasHeader($headers, 'Content-Type')) {
            $headers['Content-Type'] = $contentType;
        }

        $response = $this->client->sendRaw(new Request($method, $uploadUrl, $headers, $contents));
        if (!$response->isSuccess()) {
            throw new TransportException(sprintf(
                'Upload to storage failed with HTTP %d: %s',
                $response->status,
                substr(trim($response->body), 0, 500)
            ));
        }
    }

    /**
     * Guesses a MIME type from the file extension (csv, xlsx, xls, txt, mp3, wav, ogg, m4a).
     */
    public static function contentTypeFor(string $fileName): string
    {
        $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

        return self::CONTENT_TYPES[$extension] ?? 'application/octet-stream';
    }

    /**
     * @param array<string, string> $headers
     */
    private static function hasHeader(array $headers, string $name): bool
    {
        foreach (array_keys($headers) as $key) {
            if (strtolower((string) $key) === strtolower($name)) {
                return true;
            }
        }

        return false;
    }
}
