<?php

declare(strict_types=1);

/**
 * Laravel controller sketch for Callstorm webhooks.
 *
 * 1. config/services.php:   'voxcore' => ['webhook_secret' => env('VOXCORE_WEBHOOK_SECRET')],
 * 2. routes/api.php:        Route::post('/webhooks/voxcore', CallstormWebhookController::class);
 *    (routes under routes/api.php are not CSRF-protected; if you use routes/web.php, add the path to the
 *    `$except` list of VerifyCsrfToken.)
 * 3. Create a queued job (ProcessCallstormEvent) that receives the event as an array and does the real work.
 */

namespace App\Http\Controllers;

use App\Jobs\ProcessCallstormEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Callstorm\Exception\InvalidSignatureException;
use Callstorm\Exception\CallstormException;
use Callstorm\Webhook\Event;

final class CallstormWebhookController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $secret = (string) config('services.voxcore.webhook_secret');

        try {
            // $request->getContent() is the RAW body; headers come as PSR-7 style arrays and are accepted as-is.
            $event = Event::fromRequest($request->getContent(), $request->headers->all(), $secret);
        } catch (InvalidSignatureException $exception) {
            return response()->json(['error' => 'invalid signature'], 401);
        } catch (CallstormException $exception) {
            return response()->json(['error' => 'bad payload'], 400);
        }

        // Deliveries are retried up to 3 times: ignore ids already seen (24 h is more than enough).
        if ($event->id !== '' && !Cache::add('voxcore:webhook:' . $event->id, true, now()->addDay())) {
            return response()->json(['status' => 'duplicate'], 200);
        }

        // Answer within 8 s: push the work to the queue.
        ProcessCallstormEvent::dispatch($event->toArray());

        return response()->json(['status' => 'queued'], 202);
    }
}

/*
 * Symfony equivalent (controller action):
 *
 *   #[Route('/webhooks/voxcore', methods: ['POST'])]
 *   public function voxcore(Request $request, MessageBusInterface $bus): Response
 *   {
 *       try {
 *           $event = Event::fromRequest($request->getContent(), $request->headers->all(), $_ENV['VOXCORE_WEBHOOK_SECRET']);
 *       } catch (InvalidSignatureException) {
 *           return new Response('invalid signature', 401);
 *       }
 *       $bus->dispatch(new ProcessCallstormEvent($event->toArray()));
 *       return new Response('', 202);
 *   }
 */
