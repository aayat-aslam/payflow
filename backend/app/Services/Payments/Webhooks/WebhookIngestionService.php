<?php

namespace App\Services\Payments\Webhooks;

use App\Jobs\ProcessWebhookEvent;
use App\Models\WebhookEvent;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class WebhookIngestionService
{
    /**
     * Store a verified event and queue it for processing.
     */
    public function ingest(
        string $gateway,
        string $eventId,
        string $eventType,
        array $payload
    ): array {

        try {

            $event = DB::transaction(function () use (
                $gateway,
                $eventId,
                $eventType,
                $payload
            ) {

                return WebhookEvent::create([
                    'gateway' => $gateway,
                    'event_id' => $eventId,
                    'event_type' => $eventType,
                    'payload' => $payload,

                    'signature_verified_at' => now(),

                    'status' => WebhookEvent::STATUS_RECEIVED,

                    'received_at' => now(),
                ]);
            });

            $duplicate = false;

        } catch (QueryException $exception) {

            /*
             * Only recover if the unique event actually exists.
             * Do not hide unrelated database failures.
             */
            $event = WebhookEvent::query()
                ->where('gateway', $gateway)
                ->where('event_id', $eventId)
                ->first();

            if (! $event) {
                throw $exception;
            }

            $duplicate = true;
        }

        /*
         * A processed event must never be queued again.
         * Received or failed events may be safely retried.
         */
        if ($event->status !== WebhookEvent::STATUS_PROCESSED) {
            ProcessWebhookEvent::dispatch($event->id)
                ->afterCommit();
        }

        return [
            'event' => $event,
            'duplicate' => $duplicate,
        ];
    }
}
