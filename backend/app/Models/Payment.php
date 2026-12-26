<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payment extends Model
{
    use HasFactory;

    public const STATUS_INITIATED = 'initiated';

    public const STATUS_PENDING = 'pending';

    public const STATUS_SUCCEEDED = 'succeeded';

    public const STATUS_FAILED = 'failed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_PARTIALLY_REFUNDED = 'partially_refunded';

    public const STATUS_REFUNDED = 'refunded';

    /** The provider refused to start the payment. */
    public const FAILURE_NOT_CREATED = 'gateway_not_created';

    /** Paid, including payments refunded later. */
    public const PAID_STATUSES = [
        self::STATUS_SUCCEEDED,
        self::STATUS_PARTIALLY_REFUNDED,
        self::STATUS_REFUNDED,
    ];

    public const CHECKOUT_ACTIVE = 'active';

    public const CHECKOUT_EXPIRED = 'expired';

    /** Reopening the checkout starts this again. */
    public const CHECKOUT_MINUTES = 30;

    protected $attributes = [
        'refunded_amount' => 0,
    ];

    protected $fillable = [
        'order_id',
        'user_id',
        'payment_reference',
        'gateway',
        'gateway_order_id',
        'gateway_payment_id',
        'idempotency_key',
        'amount',
        'refunded_amount',
        'currency',
        'status',
        'payment_method',
        'failure_code',
        'failure_message',
        'gateway_response',
        'gateway_client_secret',
        'initiated_at',
        'paid_at',
        'failed_at',
        'cancelled_at',
        'attempt_number',
        'retry_allowed_at',
        'checkout_status',
        'checkout_expires_at',
        'abandoned_at',
        'gateway_checked_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'refunded_amount' => 'integer',
            'gateway_response' => 'array',

            // Automatically encrypted and decrypted by Laravel.
            'gateway_client_secret' => 'encrypted',

            'initiated_at' => 'datetime',
            'paid_at' => 'datetime',
            'failed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'attempt_number' => 'integer',
            'retry_allowed_at' => 'datetime',

            'checkout_expires_at' => 'datetime',
            'abandoned_at' => 'datetime',
            'gateway_checked_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Payments matching a reference, provider ID, order number or customer.
     */
    #[Scope]
    protected function search(Builder $query, string $text): void
    {
        $pattern = '%'.addcslashes($text, '%_\\').'%';

        $query->where(fn (Builder $query) => $query
            ->whereLike('payment_reference', $pattern)
            ->orWhereLike('gateway_order_id', $pattern)
            ->orWhereLike('gateway_payment_id', $pattern)
            ->orWhereHas('order', fn ($query) => $query->whereLike('order_number', $pattern))
            ->orWhereHas('user', fn ($query) => $query->search($text)));
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    /**
     * What can still be refunded. Pending refunds count as refunded, because
     * they may still go through.
     */
    public function refundableAmount(): int
    {
        if (! $this->hasBeenPaid()) {
            return 0;
        }

        return max(0, $this->amount - (int) $this->refunds
            ->where('status', '!=', Refund::STATUS_FAILED)
            ->sum('amount'));
    }

    public function isSuccessful(): bool
    {
        return $this->status === self::STATUS_SUCCEEDED;
    }

    /**
     * Whether the customer has paid, including payments refunded later.
     */
    public function hasBeenPaid(): bool
    {
        return in_array(
            $this->status,
            self::PAID_STATUSES,
            true
        );
    }

    public function isActive(): bool
    {
        return in_array(
            $this->status,
            [
                self::STATUS_INITIATED,
                self::STATUS_PENDING,
            ],
            true
        );
    }

    public function canRetry(): bool
    {
        return in_array(
            $this->status,
            ['failed', 'cancelled'],
            true
        );
    }

    public function isTerminal(): bool
    {
        return in_array(
            $this->status,
            ['succeeded', 'failed', 'cancelled'],
            true
        );
    }

    public function canExpireCheckout(): bool
    {
        return $this->isActive()
            && $this->checkout_status === self::CHECKOUT_ACTIVE
            && (bool) $this->checkout_expires_at?->isPast();
    }
}
