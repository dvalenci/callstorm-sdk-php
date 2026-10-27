<?php

declare(strict_types=1);

/**
 * End-to-end example: upload a lead file, create a campaign from a template, launch it and read results.
 *
 *   VOXCORE_API_KEY=vx_test_... php examples/run-campaign.php path/to/leads.csv
 *
 * Optional environment: VOXCORE_BASE_URL (dev: https://api-dev.callstorm.ai/v1/ext), VOXCORE_TEMPLATE_ID,
 * VOXCORE_TRUNK_ID, VOXCORE_CALLER_ID.
 */

require __DIR__ . '/../vendor/autoload.php';

use Callstorm\Client;
use Callstorm\Exception\ApiException;
use Callstorm\Exception\InsufficientCreditsException;
use Callstorm\Exception\ValidationException;
use Callstorm\Exception\CallstormException;

$apiKey = getenv('VOXCORE_API_KEY');
if (!is_string($apiKey) || $apiKey === '') {
    fwrite(STDERR, "Set VOXCORE_API_KEY first.\n");
    exit(1);
}

$leadFile = $argv[1] ?? (__DIR__ . '/leads.csv');
$baseUrl = getenv('VOXCORE_BASE_URL');

$client = new Client($apiKey, [
    'baseUrl' => is_string($baseUrl) && $baseUrl !== '' ? $baseUrl : Client::DEFAULT_BASE_URL,
    'timeout' => 30,
    'maxRetries' => 2,
]);

try {
    // 0. Who am I? (also validates the key)
    $me = $client->me();
    printf("Account: %s\n", $me['account']['name'] ?? ($me['account']['id'] ?? '?'));

    // 1. Upload the lead file and create the list. Every column except the phone becomes a variable.
    $list = $client->leadLists()->createFromFile($leadFile, [
        'name' => 'Lote ' . date('Y-m-d H:i'),
        'country' => 'CL',
        'columnMapping' => ['telefono' => 'phone', 'nombre' => 'nombre', 'deuda' => 'monto'],
        'consent' => true, // you declare the legal basis to call every number
    ], 'leads-' . md5_file($leadFile));

    $list = $client->leadLists()->waitUntilReady($list['leadListId'], 300, 3);
    printf("Lead list %s READY: %d valid, %d rejected\n", $list['leadListId'], $list['validRows'] ?? 0, $list['rejectedRows'] ?? 0);

    // 2. Pick a template (campaign design) and telephony settings.
    $templateId = getenv('VOXCORE_TEMPLATE_ID') ?: ($client->templates()->list()[0]['templateId'] ?? null);
    $trunkId = getenv('VOXCORE_TRUNK_ID') ?: ($client->account()->trunks()[0]['trunkId'] ?? null);
    $callerId = getenv('VOXCORE_CALLER_ID') ?: ($client->account()->callerIds()[0]['e164'] ?? null);
    if ($templateId === null || $trunkId === null || $callerId === null) {
        throw new CallstormException('Create a template, a trunk and a caller ID in the web app first.');
    }

    // 3. Create the campaign (idempotent: re-running the script with the same key will not create a duplicate).
    $campaign = $client->campaigns()->create([
        'general' => [
            'name' => 'Cobranza ' . date('Y-m-d'),
            'type' => 'VOICEBOT',
            'language' => 'es',
            'trunkId' => $trunkId,
            'callerId' => $callerId,
            'schedule' => [
                'timezone' => 'America/Santiago',
                'windowStart' => '09:00',
                'windowEnd' => '20:00',
                'startDate' => '2026-11-02',
                'endDate' => '2026-11-08',
            ],
            'dialingRules' => ['maxAttempts' => 3, 'retryIntervalMin' => 60, 'maxConcurrency' => 10],
        ],
        'templateId' => $templateId,
        'leadListId' => $list['leadListId'],
    ], 'crm-campaign-' . $list['leadListId']);
    $campaignId = $campaign['campaignId'];
    printf("Campaign %s created (status %s)\n", $campaignId, $campaign['status']);

    // 4. Check the estimate, then launch (or schedule with a startAt).
    $estimate = $client->campaigns()->estimate($campaignId);
    if (!($estimate['canLaunch'] ?? false)) {
        throw new CallstormException('Cannot launch: ' . implode(', ', $estimate['reasons'] ?? []));
    }
    printf("Estimated cost: %.2f USD\n", ($estimate['micros'] ?? 0) / 1_000_000);

    $campaign = $client->campaigns()->launch($campaignId, null, 'launch-' . $campaignId);
    printf("Campaign is now %s\n", $campaign['status']);

    // 5. Results: paginate calls (or subscribe to webhooks, see webhook-receiver.php) and export.
    foreach ($client->calls()->list(campaignId: $campaignId, limit: 100) as $call) {
        printf("  %s  %-12s %-10s %3ds\n", $call['phone'], $call['disposition'] ?? '-', $call['resultCode'] ?? '-', $call['durationSec'] ?? 0);
    }

    $job = $client->exports()->create('CSV', ['campaignId' => $campaignId], 'export-' . $campaignId);
    $job = $client->exports()->waitUntilDone($job['jobId'], 300, 5);
    printf("Export ready: %s\n", $job['fileUrl'] ?? '?');

    $rate = $client->rateLimit();
    if ($rate !== null) {
        printf("Rate limit: %s/%s remaining (resets at %s)\n", $rate['remaining'], $rate['limit'], $rate['resetAt']);
    }
} catch (ValidationException $exception) {
    fwrite(STDERR, "Validation error: " . $exception->getMessage() . "\n");
    foreach ($exception->issues() as $issue) {
        fwrite(STDERR, sprintf("  - %s: %s\n", $issue['path'] ?? '?', $issue['message'] ?? '?'));
    }
    exit(2);
} catch (InsufficientCreditsException $exception) {
    fwrite(STDERR, "Not enough credits: " . $exception->getMessage() . "\n");
    exit(3);
} catch (ApiException $exception) {
    fwrite(STDERR, sprintf("API error %d %s: %s\n", $exception->status(), $exception->apiCode(), $exception->getMessage()));
    exit(4);
} catch (CallstormException $exception) {
    fwrite(STDERR, "Error: " . $exception->getMessage() . "\n");
    exit(5);
}
