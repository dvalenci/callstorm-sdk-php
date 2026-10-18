<?php

declare(strict_types=1);

/**
 * Plain PHP webhook receiver. Point the Callstorm webhook URL at this script (HTTPS required) and set
 * VOXCORE_WEBHOOK_SECRET to the `secret` returned by POST /integrations/webhooks.
 *
 * Rules of thumb: verify the signature over the RAW body, answer 2xx within 8 seconds, drop duplicates by
 * `id`, and do the heavy work asynchronously (queue, cron, ...).
 */

require __DIR__ . '/../vendor/autoload.php';

use Callstorm\Exception\InvalidSignatureException;
use Callstorm\Exception\CallstormException;
use Callstorm\Webhook\Event;

$secret = getenv('VOXCORE_WEBHOOK_SECRET');
if (!is_string($secret) || $secret === '') {
    http_response_code(500);
    exit('Webhook secret not configured');
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    exit('Method not allowed');
}

try {
    $event = Event::fromGlobals($secret);
} catch (InvalidSignatureException $exception) {
    http_response_code(401);
    exit('Invalid signature');
} catch (CallstormException $exception) {
    http_response_code(400);
    exit('Bad payload');
}

// Idempotency: deliveries can be retried, keep the ids you already processed (database, cache, ...).
$seenFile = sys_get_temp_dir() . '/voxcore-webhook-seen.txt';
$seen = is_file($seenFile) ? file($seenFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
if ($event->id !== '' && in_array($event->id, $seen ?: [], true)) {
    http_response_code(200);
    exit('Duplicate ignored');
}
file_put_contents($seenFile, $event->id . PHP_EOL, FILE_APPEND | LOCK_EX);

// Acknowledge first, process later (the response is flushed before the heavy work).
http_response_code(200);
header('Content-Type: text/plain');
echo 'OK';
if (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
}

switch (true) {
    case $event->isCallCompleted():
        // $event->data is the public Call: callId, campaignId, phone, disposition, resultCode, durationSec, variables...
        error_log(sprintf(
            '[voxcore] call %s to %s: %s/%s (%ds)',
            $event->data['callId'] ?? '?',
            $event->data['phone'] ?? '?',
            $event->data['disposition'] ?? '?',
            $event->data['resultCode'] ?? '-',
            $event->data['durationSec'] ?? 0
        ));
        break;

    case $event->isCampaignStatusChanged():
        error_log(sprintf(
            '[voxcore] campaign %s: %s -> %s',
            $event->data['campaignId'] ?? '?',
            $event->data['from'] ?? '?',
            $event->data['to'] ?? '?'
        ));
        break;

    case $event->isLeadListProcessed():
        error_log(sprintf(
            '[voxcore] lead list %s ready: %d valid rows',
            $event->data['leadListId'] ?? '?',
            $event->data['validRows'] ?? 0
        ));
        break;

    case $event->isBalanceLow():
        error_log('[voxcore] balance low: ' . json_encode($event->data));
        break;

    case $event->isPaymentSucceeded():
        error_log('[voxcore] payment ok: ' . ($event->data['paymentId'] ?? '?'));
        break;

    default:
        error_log('[voxcore] unhandled event ' . $event->type);
}
