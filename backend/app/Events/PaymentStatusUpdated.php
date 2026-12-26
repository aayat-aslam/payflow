<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PaymentStatusUpdated implements ShouldBroadcast
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(
        public int $paymentId,
        public int $userId,
        public string $status,
        public ?string $paymentReference = null,
    ) {}

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel(
                "payments.{$this->paymentId}"
            ),
        ];
    }

    public function broadcastAs(): string
    {
        return 'payment.status.updated';
    }

    public function broadcastWith(): array
    {
        return [
            'payment_id' => $this->paymentId,
            'status' => $this->status,
            'payment_reference' => $this->paymentReference,
        ];
    }

    public function broadcastQueue(): string
    {
        return 'default';
    }
}
