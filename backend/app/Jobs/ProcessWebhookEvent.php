<?php

namespace App\Jobs;

use App\Models\WebhookEvent;
use App\Services\Payments\RefundService;
use App\Services\Payments\Webhooks\PaymentStateTransitionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

class ProcessWebhookEvent implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 5;

    public array $backoff = [10, 30, 60, 120];

    public int $timeout = 30;

    public function __construct(
        public readonly int $webhookEventId
    ) {}

    public function handle(
        PaymentStateTransitionService $transitionService,
        RefundService $refundService
    ): void {

        DB::transaction(function () use ($transitionService, $refundService) {

            $event = WebhookEvent::query()
                ->lockForUpdate()
                ->findOrFail($this->webhookEventId);

            if (
                $event->status === WebhookEvent::STATUS_PROCESSED
            ) {
                return;
            }

            $event->status = WebhookEvent::STATUS_PROCESSING;
            $event->save();

            if (str_starts_with($event->event_type, 'refund.')) {
                $refundService->applyEvent($event->gateway, $event->payload);
            } else {
                $transitionService->apply(
                    $event->gateway,
                    $event->event_type,
                    $event->payload
                );
            }

            $event->status = WebhookEvent::STATUS_PROCESSED;
            $event->processed_at = now();
            $event->processing_error = null;

            $event->save();
        }, attempts: 3);
    }

    /**
     * Called after all queue retries have failed.
     */
    public function failed(?Throwable $exception): void
    {
        $event = WebhookEvent::find($this->webhookEventId);

        if (! $event) {
            return;
        }

        if (
            $event->status !== WebhookEvent::STATUS_PROCESSED
        ) {
            $event->status = WebhookEvent::STATUS_FAILED;

            $event->processing_error = mb_substr(
                $exception?->getMessage() ?? 'Unknown processing error',
                0,
                5000
            );

            $event->save();
        }
    }
}
