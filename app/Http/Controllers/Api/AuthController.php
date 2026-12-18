<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\LoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function login(LoginRequest $request): JsonResponse
    {
        $credentials = $request->validated();

        $this->ensureIsNotRateLimited($request);

        $user = User::query()
            ->where('email', $credentials['email'])
            ->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            RateLimiter::hit($this->throttleKey($request), 60);

            throw ValidationException::withMessages([
                'email' => 'Email atau kata sandi tidak cocok.',
            ]);
        }

        if (! $user->isKader()) {
            RateLimiter::hit($this->throttleKey($request), 60);

            return response()->json([
                'message' => 'API ini hanya dapat digunakan oleh akun kader. Silakan gunakan portal web untuk akun orang tua.',
            ], 403);
        }

        if (! $user->isActive()) {
            RateLimiter::hit($this->throttleKey($request), 60);

            return response()->json([
                'message' => 'Akun Anda sedang tidak aktif. Hubungi kader Posyandu.',
            ], 403);
        }

        RateLimiter::clear($this->throttleKey($request));

        $ttlHours = (int) config('api.token_expiration_hours', 12);
        $expiresAt = $ttlHours > 0 ? now()->addHours($ttlHours) : null;

        $token = $user->createToken(
            $credentials['device_name'] ?? 'posyandu-client',
            ['kader'],
            $expiresAt,
        );

        return response()->json([
            'message' => 'Berhasil masuk.',
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $expiresAt?->toISOString(),
            'user' => new UserResource($user),
        ]);
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()?->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return response()->json([
            'message' => 'Berhasil keluar.',
        ]);
    }

    private function ensureIsNotRateLimited(Request $request): void
    {
        if (RateLimiter::tooManyAttempts($this->throttleKey($request), 5)) {
            $seconds = RateLimiter::availableIn($this->throttleKey($request));

            abort(429, "Terlalu banyak percobaan masuk. Coba lagi dalam {$seconds} detik.", [
                'Retry-After' => $seconds,
            ]);
        }
    }

    private function throttleKey(Request $request): string
    {
        return 'api-login:'.Str::transliterate(Str::lower((string) $request->input('email')).'|'.$request->ip());
    }
}
