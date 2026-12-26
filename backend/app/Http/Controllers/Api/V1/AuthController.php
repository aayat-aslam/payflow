<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use PHPOpenSourceSaver\JWTAuth\Exceptions\JWTException;

class AuthController extends Controller
{
    /**
     * Register a new customer.
     */
    public function register(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],

            'email' => [
                'required',
                'email',
                'max:255',
                'unique:users,email',
            ],

            'password' => [
                'required',
                'string',
                'min:8',
                'confirmed',
            ],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => $request->password,
        ]);

        $token = Auth::guard('api')->login($user);

        return $this->respondWithToken(
            $token,
            201,
            'Account created successfully.'
        );
    }

    /**
     * Authenticate customer.
     */
    public function login(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $credentials = $request->only([
            'email',
            'password',
        ]);

        $token = Auth::guard('api')->attempt($credentials);

        if (! $token) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid email or password.',
            ], 401);
        }

        if (Auth::guard('api')->user()->blocked_at !== null) {
            Auth::guard('api')->logout();

            return response()->json([
                'success' => false,
                'message' => 'This account is blocked. Please contact support.',
            ], 403);
        }

        return $this->respondWithToken(
            $token,
            200,
            'Login successful.'
        );
    }

    /**
     * Logout and invalidate current token.
     */
    public function logout(): JsonResponse
    {
        Auth::guard('api')->logout();

        return response()->json([
            'success' => true,
            'message' => 'Successfully logged out.',
            'data' => null,
        ]);
    }

    /**
     * Refresh JWT token.
     */
    public function refresh(): JsonResponse
    {
        try {
            $token = Auth::guard('api')->refresh();
        } catch (JWTException) {
            return response()->json([
                'success' => false,
                'message' => 'Token is invalid or can no longer be refreshed.',
            ], 401);
        }

        return $this->respondWithToken(
            $token,
            200,
            'Token refreshed successfully.'
        );
    }

    /**
     * Return authenticated user.
     */
    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'User retrieved successfully.',

            'data' => [
                'user' => $request->user(),
            ],
        ]);
    }

    /**
     * Standard JWT response.
     */
    private function respondWithToken(
        string $token,
        int $status,
        string $message
    ): JsonResponse {

        return response()->json([
            'success' => true,
            'message' => $message,

            'data' => [
                'access_token' => $token,
                'token_type' => 'Bearer',
                'expires_in' => config('jwt.ttl') * 60,
            ],
        ], $status);
    }
}
