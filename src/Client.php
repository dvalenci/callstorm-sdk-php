<?php

declare(strict_types=1);

namespace Callstorm;

use DateTimeImmutable;
use Exception;
use InvalidArgumentException;
use Callstorm\Exception\ApiException;
use Callstorm\Exception\TransportException;
use Callstorm\Exception\CallstormException;
use Callstorm\Http\CurlTransport;
use Callstorm\Http\Request;
use Callstorm\Http\Response;
use Callstorm\Http\Transport;
use Callstorm\Resource\Account;
use Callstorm\Resource\Actions;
use Callstorm\Resource\Agents;
use Callstorm\Resource\ApiKeys;
use Callstorm\Resource\Calls;
use Callstorm\Resource\Campaigns;
use Callstorm\Resource\Credits;
use Callstorm\Resource\Dnc;
use Callstorm\Resource\Exports;
use Callstorm\Resource\Files;
use Callstorm\Resource\LeadLists;
use Callstorm\Resource\Templates;
use Callstorm\Resource\Webhooks;

/**
 * Entry point of the Callstorm SDK.
 *
 * ```php
 * $client = new \Callstorm\Client('vx_live_...');
 * $me = $client->me();
 * foreach ($client->campaigns()->list(status: 'RUNNING') as $campaign) { ... }
 * ```
 *
 * Options accepted by the constructor:
 *  - `baseUrl`        (string)   default `https://api.callstorm.ai/v1/ext` (`api.voxcore.io` still works as an alias)
 *  - `timeout`        (float)    total request timeout in seconds, default 30
 *  - `connectTimeout` (float)    connection timeout in seconds, default 10
 *  - `maxRetries`     (int)      retries after the first attempt, default 2
 *  - `userAgent`      (string)   default `callstorm-php/<version>`
 *  - `useBearer`      (bool)     send `Authorization: Bearer` instead of `X-Api-Key`, default false
 *  - `transport`      (Transport) custom HTTP transport, default {@see CurlTransport}
 *  - `sleeper`        (callable(float $seconds): void) used when waiting between retries / polls
 *  - `clock`          (callable(): float) returns the current unix time (seconds, float)
 */
class Client
{
    public const VERSION = '0.4.0';
    public const DEFAULT_BASE_URL = 'https://api.callstorm.ai/v1/ext';

    /** Maximum number of seconds the client waits for a rate-limit window to reset. */
    public const MAX_RATE_LIMIT_WAIT = 60.0;

    private const RETRYABLE_STATUSES = [502, 503, 504];

    private readonly string $apiKey;
    private readonly string $baseUrl;
    private readonly int $maxRetries;
    private readonly string $userAgent;
    private readonly bool $useBearer;
    private readonly Transport $transport;

    /** @var callable(float): void */
    private $sleeper;

    /** @var callable(): float */
    private $clock;

    /** @var array{limit: ?int, remaining: ?int, resetAt: ?string}|null */
    private ?array $rateLimit = null;

    private ?Response $lastResponse = null;

    /**
     * @param array<string, mixed> $options See the class description.
     */
    public function __construct(string $apiKey, array $options = [])
    {
        $apiKey = trim($apiKey);
        if ($apiKey === '') {
            throw new InvalidArgumentException('The Callstorm API key cannot be empty.');
        }

        $timeout = (float) ($options['timeout'] ?? 30.0);
        $connectTimeout = (float) ($options['connectTimeout'] ?? 10.0);

        $this->apiKey = $apiKey;
        $this->baseUrl = rtrim((string) ($options['baseUrl'] ?? self::DEFAULT_BASE_URL), '/');
        $this->maxRetries = max(0, (int) ($options['maxRetries'] ?? 2));
        $this->userAgent = (string) ($options['userAgent'] ?? sprintf('callstorm-php/%s (PHP %s)', self::VERSION, PHP_VERSION));
        $this->useBearer = (bool) ($options['useBearer'] ?? false);

        $transport = $options['transport'] ?? null;
        if ($transport !== null && !$transport instanceof Transport) {
            throw new InvalidArgumentException('Option "transport" must implement ' . Transport::class . '.');
        }
        $this->transport = $transport ?? new CurlTransport($timeout, $connectTimeout);

        $sleeper = $options['sleeper'] ?? null;
        $clock = $options['clock'] ?? null;
        if ($sleeper !== null && !is_callable($sleeper)) {
            throw new InvalidArgumentException('Option "sleeper" must be callable.');
        }
        if ($clock !== null && !is_callable($clock)) {
            throw new InvalidArgumentException('Option "clock" must be callable.');
        }
        $this->sleeper = $sleeper ?? static function (float $seconds): void {
            if ($seconds > 0) {
                usleep((int) round($seconds * 1_000_000));
            }
        };
        $this->clock = $clock ?? static fn (): float => microtime(true);
    }

    // ------------------------------------------------------------------
    // Resources
    // ------------------------------------------------------------------

    public function campaigns(): Campaigns
    {
        return new Campaigns($this);
    }

    public function templates(): Templates
    {
        return new Templates($this);
    }

    public function leadLists(): LeadLists
    {
        return new LeadLists($this);
    }

    public function files(): Files
    {
        return new Files($this);
    }

    public function dnc(): Dnc
    {
        return new Dnc($this);
    }

    public function calls(): Calls
    {
        return new Calls($this);
    }

    public function exports(): Exports
    {
        return new Exports($this);
    }

    public function account(): Account
    {
        return new Account($this);
    }

    public function credits(): Credits
    {
        return new Credits($this);
    }

    public function webhooks(): Webhooks
    {
        return new Webhooks($this);
    }

    /**
     * Allowed domains and write-only secrets of the HTTP actions of your designs (platform decision #107).
     */
    public function actions(): Actions
    {
        return new Actions($this);
    }

    public function apiKeys(): ApiKeys
    {
        return new ApiKeys($this);
    }

    /**
     * Human agents and the session token of the agent console embedded in your CRM.
     */
    public function agents(): Agents
    {
        return new Agents($this);
    }

    /**
     * GET /me — the key's user and account.
     *
     * @return array<string, mixed>
     */
    public function me(): array
    {
        return $this->expectArray($this->get('/me'));
    }

    /**
     * GET /dashboard — account dashboard figures.
     *
     * @return array<string, mixed>
     */
    public function dashboard(): array
    {
        return $this->expectArray($this->get('/dashboard'));
    }

    // ------------------------------------------------------------------
    // Low-level HTTP verbs
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed>      $query
     * @param array<string, mixed>|null $body
     * @param array<string, mixed>      $options Supports `idempotencyKey`.
     */
    public function get(string $path, array $query = [], ?array $body = null, array $options = []): mixed
    {
        return $this->request('GET', $path, $query, $body, $options);
    }

    /**
     * @param array<string, mixed>      $query
     * @param array<string, mixed>|null $body
     * @param array<string, mixed>      $options Supports `idempotencyKey`.
     */
    public function post(string $path, array $query = [], ?array $body = null, array $options = []): mixed
    {
        return $this->request('POST', $path, $query, $body, $options);
    }

    /**
     * @param array<string, mixed>      $query
     * @param array<string, mixed>|null $body
     * @param array<string, mixed>      $options Supports `idempotencyKey`.
     */
    public function put(string $path, array $query = [], ?array $body = null, array $options = []): mixed
    {
        return $this->request('PUT', $path, $query, $body, $options);
    }

    /**
     * @param array<string, mixed>      $query
     * @param array<string, mixed>|null $body
     * @param array<string, mixed>      $options Supports `idempotencyKey`.
     */
    public function patch(string $path, array $query = [], ?array $body = null, array $options = []): mixed
    {
        return $this->request('PATCH', $path, $query, $body, $options);
    }

    /**
     * @param array<string, mixed>      $query
     * @param array<string, mixed>|null $body
     * @param array<string, mixed>      $options Supports `idempotencyKey`.
     */
    public function delete(string $path, array $query = [], ?array $body = null, array $options = []): mixed
    {
        return $this->request('DELETE', $path, $query, $body, $options);
    }

    /**
     * Sends an authenticated JSON request and returns the decoded body (associative array, scalar or null on 204).
     *
     * @param array<string, mixed>      $query
     * @param array<string, mixed>|null $body
     * @param array<string, mixed>      $options Supports `idempotencyKey` (string, <= 128 chars).
     *
     * @throws ApiException       On any 4xx/5xx answer (mapped to the specific subclass).
     * @throws TransportException When no response could be obtained.
     */
    public function request(string $method, string $path, array $query = [], ?array $body = null, array $options = []): mixed
    {
        $method = strtoupper($method);
        $idempotencyKey = $options['idempotencyKey'] ?? null;
        if ($idempotencyKey !== null && (!is_string($idempotencyKey) || $idempotencyKey === '' || strlen($idempotencyKey) > 128)) {
            throw new InvalidArgumentException('idempotencyKey must be a non-empty string of at most 128 characters.');
        }

        $headers = [
            'Accept' => 'application/json',
            'User-Agent' => $this->userAgent,
        ];
        if ($this->useBearer) {
            $headers['Authorization'] = 'Bearer ' . $this->apiKey;
        } else {
            $headers['X-Api-Key'] = $this->apiKey;
        }
        if ($idempotencyKey !== null) {
            $headers['Idempotency-Key'] = $idempotencyKey;
        }

        $encoded = null;
        if ($body !== null) {
            $encoded = self::encodeJson($body);
            $headers['Content-Type'] = 'application/json';
        }

        $request = new Request($method, $this->buildUrl($path, $query), $headers, $encoded);
        $response = $this->sendWithRetries($request, $idempotencyKey !== null);

        return $this->decode($response);
    }

    /**
     * Sends a request as-is (no auth headers, no retries). Used for pre-signed uploads to object storage.
     *
     * @throws TransportException
     */
    public function sendRaw(Request $request): Response
    {
        return $this->transport->send($request);
    }

    // ------------------------------------------------------------------
    // State accessors
    // ------------------------------------------------------------------

    /**
     * Rate-limit figures of the last response: `['limit' => int|null, 'remaining' => int|null, 'resetAt' => string|null]`.
     * Null before the first request.
     *
     * @return array{limit: ?int, remaining: ?int, resetAt: ?string}|null
     */
    public function rateLimit(): ?array
    {
        return $this->rateLimit;
    }

    /**
     * Last HTTP response received (including error responses). Null before the first request.
     */
    public function lastResponse(): ?Response
    {
        return $this->lastResponse;
    }

    /**
     * True when the last response was served from the idempotency store (`Idempotent-Replayed: true`).
     */
    public function wasReplayed(): bool
    {
        return $this->lastResponse !== null
            && strtolower((string) $this->lastResponse->header('Idempotent-Replayed')) === 'true';
    }

    public function baseUrl(): string
    {
        return $this->baseUrl;
    }

    /**
     * Pauses execution (uses the injected sleeper, so tests do not actually sleep).
     *
     * @internal Used by resources that poll.
     */
    public function sleep(float $seconds): void
    {
        ($this->sleeper)($seconds);
    }

    /**
     * Current unix time in seconds (uses the injected clock).
     *
     * @internal Used by resources that poll.
     */
    public function now(): float
    {
        return (float) ($this->clock)();
    }

    // ------------------------------------------------------------------
    // Internals
    // ------------------------------------------------------------------

    /**
     * Retry policy:
     *  - 429: wait until `details.resetAt` / `X-RateLimit-Reset` (capped at 60 s) and retry, for every method
     *    (a rate-limited request was rejected before executing, so retrying is always safe);
     *  - network errors and 502/503/504: exponential backoff (0.5 s, 1 s, 2 s, ... capped at 8 s), only for GET
     *    requests or when an Idempotency-Key was provided;
     *  - at most `maxRetries` retries in total per request.
     */
    private function sendWithRetries(Request $request, bool $hasIdempotencyKey): Response
    {
        $safeToRetry = $request->method === 'GET' || $hasIdempotencyKey;
        $attempt = 0;

        while (true) {
            try {
                $response = $this->transport->send($request);
            } catch (TransportException $exception) {
                if ($safeToRetry && $attempt < $this->maxRetries) {
                    $attempt++;
                    $this->sleep(self::backoffSeconds($attempt));
                    continue;
                }

                throw $exception;
            }

            $this->lastResponse = $response;
            $this->rememberRateLimit($response);

            if ($response->status === 429 && $attempt < $this->maxRetries) {
                $attempt++;
                $this->sleep($this->rateLimitWaitSeconds($response, $attempt));
                continue;
            }

            if (in_array($response->status, self::RETRYABLE_STATUSES, true) && $safeToRetry && $attempt < $this->maxRetries) {
                $attempt++;
                $this->sleep(self::backoffSeconds($attempt));
                continue;
            }

            if ($response->status >= 400) {
                throw ApiException::fromResponse($response);
            }

            return $response;
        }
    }

    private function rateLimitWaitSeconds(Response $response, int $attempt): float
    {
        $resetAt = null;
        $payload = $response->json();
        if (is_array($payload) && isset($payload['details']['resetAt']) && is_string($payload['details']['resetAt'])) {
            $resetAt = $payload['details']['resetAt'];
        }
        $resetAt ??= $response->header('X-RateLimit-Reset');

        if ($resetAt !== null && $resetAt !== '') {
            try {
                $reset = (float) (new DateTimeImmutable($resetAt))->format('U.u');
                $wait = $reset - $this->now();
                if ($wait > 0) {
                    return min(self::MAX_RATE_LIMIT_WAIT, $wait + 0.05);
                }

                return 0.0;
            } catch (Exception) {
                // fall through to backoff
            }
        }

        return self::backoffSeconds($attempt);
    }

    private static function backoffSeconds(int $attempt): float
    {
        return min(8.0, 0.5 * (2 ** max(0, $attempt - 1)));
    }

    private function rememberRateLimit(Response $response): void
    {
        $limit = $response->header('X-RateLimit-Limit');
        $remaining = $response->header('X-RateLimit-Remaining');
        $resetAt = $response->header('X-RateLimit-Reset');

        if ($limit === null && $remaining === null && $resetAt === null) {
            return;
        }

        $this->rateLimit = [
            'limit' => $limit !== null && is_numeric($limit) ? (int) $limit : null,
            'remaining' => $remaining !== null && is_numeric($remaining) ? (int) $remaining : null,
            'resetAt' => $resetAt !== null && $resetAt !== '' ? $resetAt : null,
        ];
    }

    /**
     * @param array<string, mixed> $query
     */
    private function buildUrl(string $path, array $query): string
    {
        $url = $this->baseUrl . '/' . ltrim($path, '/');

        $parameters = [];
        foreach ($query as $key => $value) {
            if ($value === null) {
                continue;
            }
            if (is_bool($value)) {
                $value = $value ? 'true' : 'false';
            } elseif (is_array($value)) {
                $value = implode(',', array_map('strval', $value));
            }
            $parameters[$key] = (string) $value;
        }

        if ($parameters !== []) {
            $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($parameters, '', '&', PHP_QUERY_RFC3986);
        }

        return $url;
    }

    private function decode(Response $response): mixed
    {
        if ($response->status === 204 || trim($response->body) === '') {
            return null;
        }

        $decoded = json_decode($response->body, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new CallstormException(sprintf(
                'The API returned a non-JSON body (HTTP %d): %s',
                $response->status,
                json_last_error_msg()
            ));
        }

        return $decoded;
    }

    /**
     * @param array<string, mixed> $body
     */
    private static function encodeJson(array $body): string
    {
        if ($body === []) {
            return '{}';
        }

        return json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @return array<string, mixed>
     */
    private function expectArray(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }
}
