<?php

namespace Baseline\Backpack\Controller;

use Baseline\Backpack\Responses\ErrorResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Issues, revokes and rotates Sanctum personal access tokens for the backpack guard.
 */
class ApiAuthController extends Controller
{
    /** Called by routes/api.php inside the api prefix/middleware group */
    public static function setupApiRoutes(): void
    {
        Route::group(['prefix' => 'auth'], function () {
            Route::post('login', [static::class, 'login'])
                ->middleware('throttle:10,1')
                ->name('bl-backpack.api.login');
            Route::post('logout', [static::class, 'logout'])->name('bl-backpack.api.logout');
            Route::post('refresh', [static::class, 'refresh'])->name('bl-backpack.api.refresh');
        });
    }

    public function login(Request $request)
    {
        $column = backpack_authentication_column();
        $validator = Validator::make($request->all(), [
            $column         => 'required|string',
            'password'      => 'required|string',
            'device_name'   => 'nullable|string|max:255',
        ]);
        if ($validator->fails()) {
            return new ErrorResponse('Validation failed', $validator->errors()->first(), 422);
        }

        $provider = backpack_auth()->getProvider();
        $user = $provider->retrieveByCredentials([$column => $request->input($column)]);
        if (!$user || !$provider->validateCredentials($user, ['password' => $request->input('password')])) {
            return new ErrorResponse('Invalid credentials', null, 401);
        }
        if (isset($user->enabled) && !$user->enabled) {
            return new ErrorResponse('The user is disabled', null, 403);
        }

        return $this->tokenResponse($user, $request->input('device_name', 'api'));
    }

    public function logout(Request $request)
    {
        $token = $this->currentToken($request);
        if (!$token) {
            return new ErrorResponse('Unauthenticated', null, 401);
        }
        $token->delete();

        return response()->json(['success' => true]);
    }

    public function refresh(Request $request)
    {
        $token = $this->currentToken($request);
        if (!$token) {
            return new ErrorResponse('Unauthenticated', null, 401);
        }
        $user = $token->tokenable;
        if (isset($user->enabled) && !$user->enabled) {
            return new ErrorResponse('The user is disabled', null, 403);
        }
        $name = $token->name;
        $abilities = $token->abilities;
        // rotate: the old token stops working as soon as the new one is issued
        $token->delete();

        return $this->tokenResponse($user, $name, $abilities);
    }

    private function currentToken(Request $request): ?PersonalAccessToken
    {
        $guard = backpack_auth();
        if (!$request->bearerToken() || !$guard->check() || !$guard->viaToken()) {
            return null;
        }
        $token = $guard->user()->currentAccessToken();

        return $token instanceof PersonalAccessToken ? $token : null;
    }

    private function tokenResponse($user, string $name, array $abilities = ['*']): JsonResponse
    {
        $expiration = config('sanctum.expiration');
        $expiresAt = $expiration ? now()->addMinutes($expiration) : null;
        $newToken = $user->createToken($name, $abilities, $expiresAt);

        return response()->json([
            'token'      => $newToken->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $expiresAt?->toIso8601String(),
        ]);
    }
}
