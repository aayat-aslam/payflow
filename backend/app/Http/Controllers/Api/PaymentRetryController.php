<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\Payments\PaymentConflictException;
use App\Exceptions\Payments\PaymentGatewayException;
use App\Exceptions\Payments\PaymentNotCreatedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\CreatePaymentRequest;
use App\Http\Resources\PaymentResource;
use App\Services\Payments\PaymentRetryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class PaymentRetryController extends Controller
{
    public function __construct(
        private readonly PaymentRetryService $retryService
    ) {}

    public function store(
        CreatePaymentRequest $request,
        int $orderId
    ): JsonResponse {

        $idempotencyKey = $request->header('Idempotency-Key');

        if (
            ! is_string($idempotencyKey) ||
            ! preg_match('/\A[A-Za-z0-9._:-]{1,100}\z/', $idempotencyKey)
        ) {
            throw ValidationException::withMessages([
                'idempotency_key' => ['A valid Idempotency-Key header is required.'],
            ]);
        }

        try {
            $result = $this->retryService->retry(
                $request->user(),
                $orderId,
                $request->validated('gateway'),
                $idempotencyKey
            );
        } catch (PaymentConflictException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 409);
        } catch (PaymentNotCreatedException) {
            // Trying again needs a new idempotency key.
            return response()->json([
                'message' => 'The payment could not be started. Please try again.',
                'code' => 'PAYMENT_NOT_CREATED',
            ], 502);
        } catch (PaymentGatewayException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'code' => 'PAYMENT_GATEWAY_ERROR',
            ], 502);
        }

        return response()->json([
            'message' => $result['replay']
                ? 'Existing payment returned.'
                : 'Payment retry created.',
            'data' => [
                'payment' => new PaymentResource($result['payment']),
                'checkout' => $result['checkout'],
            ],
        ], $result['replay'] ? 200 : 201);
    }
}
