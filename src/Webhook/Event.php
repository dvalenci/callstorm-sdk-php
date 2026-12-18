<?php

declare(strict_types=1);

namespace Callstorm\Webhook;

use Callstorm\Exception\InvalidSignatureException;
use Callstorm\Exception\CallstormException;

/**
 * A verified webhook delivery: `{id, type, time, data}`.
 *
 * ```php
 * $event = Event::fromGlobals($secret);           // or Event::fromRequest($rawBody, $headers, $secret)
 * if ($event->isCallCompleted()) { $call = $event->data; }
 * ```
 */
final class Event
{
    public const CALL_RINGING = 'call.ringing';
    public const CALL_ANSWERED = 'call.answered';
    public const CALL_COMPLETED = 'call.completed';
    public const CALL_TRANSFERRED = 'call.transferred';
    public const CAMPAIGN_STATUS_CHANGED = 'campaign.status_changed';
    public const CAMPAIGN_STARTED = 'campaign.started';
    public const CAMPAIGN_COMPLETED = 'campaign.completed';
    public const CAMPAIGN_PAUSED = 'campaign.paused';
    public const LEAD_LIST_PROCESSED = 'lead_list.processed';
    public const BALANCE_LOW = 'balance.low';
    public const CREDITS_LOW = 'credits.low';
    public const PAYMENT_SUCCEEDED = 'payment.succeeded';

    public const HEADER_EVENT = 'X-Voxcore-Event';
    public const HEADER_DELIVERY = 'X-Voxcore-Delivery';

    /**
     * @param array<string, mixed> $data    Event payload (shape depends on `type`).
     * @param array<string, mixed> $payload Whole decoded body.
     */
    public function __construct(
        public readonly string $id,
        public readonly string $type,
        public readonly ?string $time,
        public readonly array $data,
        public readonly array $payload = [],
    ) {
    }

    /**
     * Verifies the signature and parses the delivery.
     *
     * @param array<string, string|string[]> $headers Request headers (names are matched case-insensitively;
     *                                                PSR-7 style `string[]` values are accepted).
     *
     * @throws InvalidSignatureException When the signature header is missing or does not match.
     * @throws CallstormException          When the body is not a valid JSON event.
     */
    public static function fromRequest(string $rawBody, array $headers, string $secret): self
    {
        $signature = self::header($headers, Signature::HEADER);
        if ($signature === null || $signature === '') {
            throw new InvalidSignatureException('Missing ' . Signature::HEADER . ' header.');
        }
        if (!Signature::verify($rawBody, $signature, $secret)) {
            throw new InvalidSignatureException('Webhook signature does not match the payload.');
        }

        $payload = json_decode($rawBody, true);
        if (!is_array($payload)) {
            throw new CallstormException('Webhook body is not a JSON object.');
        }

        return self::fromArray(
            $payload,
            self::header($headers, self::HEADER_DELIVERY),
            self::header($headers, self::HEADER_EVENT)
        );
    }

    /**
     * Reads the current PHP request (`php://input` + `getallheaders()` / `$_SERVER`) and verifies it.
     *
     * @throws InvalidSignatureException
     * @throws CallstormException
     */
    public static function fromGlobals(string $secret): self
    {
        $rawBody = file_get_contents('php://input');
        $rawBody = $rawBody === false ? '' : $rawBody;

        return self::fromRequest($rawBody, self::globalHeaders(), $secret);
    }

    /**
     * Builds an event from an already-decoded body (no signature check).
     *
     * @param array<string, mixed> $payload
     *
     * @throws CallstormException When neither the body nor the headers carry a type.
     */
    public static function fromArray(array $payload, ?string $fallbackId = null, ?string $fallbackType = null): self
    {
        $type = isset($payload['type']) && is_string($payload['type']) ? $payload['type'] : $fallbackType;
        if ($type === null || $type === '') {
            throw new CallstormException('Webhook event has no type.');
        }

        $id = isset($payload['id']) && is_string($payload['id']) ? $payload['id'] : ($fallbackId ?? '');
        $time = isset($payload['time']) && is_string($payload['time']) ? $payload['time'] : null;
        $data = isset($payload['data']) && is_array($payload['data']) ? $payload['data'] : [];

        return new self($id, $type, $time, $data, $payload);
    }

    /**
     * True for `call.completed` and its alias `call.transferred` (the call ended transferred).
     */
    public function isCallCompleted(): bool
    {
        return $this->type === self::CALL_COMPLETED || $this->type === self::CALL_TRANSFERRED;
    }

    /**
     * True for `call.ringing` and `call.answered`: progress of a single call placed with `POST /calls`; `data` is the
     * live call (`state` DIALING / IN_CALL) without result yet.
     */
    public function isCallLive(): bool
    {
        return $this->type === self::CALL_RINGING || $this->type === self::CALL_ANSWERED;
    }

    /**
     * True for `campaign.status_changed` and its aliases (`campaign.started|completed|paused`).
     */
    public function isCampaignStatusChanged(): bool
    {
        return in_array($this->type, [
            self::CAMPAIGN_STATUS_CHANGED,
            self::CAMPAIGN_STARTED,
            self::CAMPAIGN_COMPLETED,
            self::CAMPAIGN_PAUSED,
        ], true);
    }

    public function isLeadListProcessed(): bool
    {
        return $this->type === self::LEAD_LIST_PROCESSED;
    }

    /**
     * True for `balance.low` and its alias `credits.low`.
     */
    public function isBalanceLow(): bool
    {
        return $this->type === self::BALANCE_LOW || $this->type === self::CREDITS_LOW;
    }

    public function isPaymentSucceeded(): bool
    {
        return $this->type === self::PAYMENT_SUCCEEDED;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'time' => $this->time,
            'data' => $this->data,
        ];
    }

    /**
     * @param array<string, string|string[]> $headers
     */
    private static function header(array $headers, string $name): ?string
    {
        $wanted = strtolower(str_replace('_', '-', $name));
        foreach ($headers as $key => $value) {
            if (strtolower(str_replace('_', '-', (string) $key)) !== $wanted) {
                continue;
            }
            if (is_array($value)) {
                $value = $value[0] ?? null;
            }

            return $value === null ? null : (string) $value;
        }

        return null;
    }

    /**
     * @return array<string, string>
     */
    private static function globalHeaders(): array
    {
        if (function_exists('getallheaders')) {
            $headers = getallheaders();
            if (is_array($headers)) {
                $normalised = [];
                foreach ($headers as $key => $value) {
                    $normalised[(string) $key] = is_array($value) ? implode(', ', $value) : (string) $value;
                }

                return $normalised;
            }
        }

        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (!is_string($key) || !is_string($value)) {
                continue;
            }
            if (str_starts_with($key, 'HTTP_')) {
                $headers[str_replace('_', '-', substr($key, 5))] = $value;
            } elseif ($key === 'CONTENT_TYPE' || $key === 'CONTENT_LENGTH') {
                $headers[str_replace('_', '-', $key)] = $value;
            }
        }

        return $headers;
    }
}
