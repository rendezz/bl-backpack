<?php

namespace Baseline\Backpack\Controller;

use Baseline\Backpack\Controller\JsonApi\JsonApiSupport;
use Baseline\Backpack\Responses\ErrorResponse;
use Closure;
use InvalidArgumentException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Laravel\Sanctum\PersonalAccessToken;
use UnexpectedValueException;

/**
 * Issues, revokes and rotates Sanctum personal access tokens for the backpack guard.
 */
class ApiAuthController extends Controller
{
    use JsonApiSupport;

    /** @var array<int, array{callback: Closure, example: array}> */
    protected static array $authAttributeCallbacks = [];

    /** Called by routes/api.php inside the api prefix/middleware group */
    public static function setupApiRoutes($prefix = null): void
    {
        $documentation = new static();
        $documentation->registerApiCollectionDocumentation('This API collection allows you to authenticate users and manage their access tokens for subsequent API requests.');
        $documentation->registerApiDocumentation('login', 'Authenticates a user and returns a bearer token for subsequent API requests.');
        $documentation->registerApiDocumentation('logout', 'Revokes the bearer token supplied with the request.');
        $documentation->registerApiDocumentation('refresh', 'Rotates the current bearer token and returns a replacement token.');
        $documentation->registerApiDocumentation('userinfo', 'Returns the user (sub and the registered auth attributes) behind the bearer token supplied with the request.');

        Route::group(['prefix' => $prefix], function () use ($documentation) {
            $login = Route::post('login', [static::class, 'login'])
                ->middleware('throttle:10,1')
                ->name('bl-backpack.api.login');
            $logout = Route::post('logout', [static::class, 'logout'])->name('bl-backpack.api.logout');
            $refresh = Route::post('refresh', [static::class, 'refresh'])->name('bl-backpack.api.refresh');
            $userinfo = Route::get('userinfo', [static::class, 'userinfo'])->name('bl-backpack.api.userinfo');
            foreach (['login' => $login, 'logout' => $logout, 'refresh' => $refresh, 'userinfo' => $userinfo] as $operation => $route) {
                $route->setAction(array_merge($route->getAction(), [
                    'operation' => $operation,
                    'api_operation' => $operation,
                    'api_documentation' => $documentation->apiDocumentation($operation),
                    'api_collection_documentation' => $documentation->apiDocumentation(),
                ]));
            }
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

        return $this->tokenResponse($user, $request, 'login', $request->input('device_name', 'api'));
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

    public function userinfo(Request $request)
    {
        $token = $this->currentToken($request);
        if (!$token) {
            return new ErrorResponse('Unauthenticated', null, 401);
        }
        $user = $token->tokenable;
        if (isset($user->enabled) && !$user->enabled) {
            return new ErrorResponse('The user is disabled', null, 403);
        }

        return response()->json($this->userinfoAttributes($user, $request));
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

        return $this->tokenResponse($user, $request, 'refresh', $name, $abilities);
    }

    /**
     * Registers a closure that supplies extra values for the login and refresh responses, e.g. from a service
     * provider's boot(): function ($user, Request $request, string $context): array
     * $context is 'login', 'refresh' or 'userinfo' (the OAuth userinfo endpoint). Several closures may be registered; later ones win on key clashes.
     * Core keys (the token key, token_type, expires_at) cannot be overridden.
     *
     * $example is required: an example of the array the closure returns. The api spec builder uses it
     * (its values and types) to document the login and refresh responses.
     */
    public static function registerAuthAttributes(Closure $callback, array $example): void
    {
        if (!$example) {
            throw new InvalidArgumentException('An example of the returned auth attributes is required');
        }
        $reserved = array_intersect(array_keys($example), self::coreResponseKeys());
        if ($reserved) {
            throw new InvalidArgumentException('The auth attributes example cannot contain the core keys: ' . implode(', ', $reserved));
        }
        static::$authAttributeCallbacks[] = ['callback' => $callback, 'example' => $example];
    }

    /** Removes every registered closure (mainly for tests). */
    public static function clearAuthAttributes(): void
    {
        static::$authAttributeCallbacks = [];
    }

    /** The merged examples of the registered closures, as documented in the api spec */
    public static function authAttributesExample(): array
    {
        $example = [];
        foreach (static::$authAttributeCallbacks as $registration) {
            $example = array_merge($example, $registration['example']);
        }

        return $example;
    }

    /** The claims returned by the userinfo endpoints: `sub` (the user id) plus the registered auth attributes */
    public function userinfoAttributes($user, Request $request): array
    {
        return array_merge(['sub' => (string)$user->getAuthIdentifier()], $this->authAttributes($user, $request, 'userinfo'));
    }

    private function authAttributes($user, Request $request, string $context): array
    {
        $attributes = [];
        foreach (static::$authAttributeCallbacks as $registration) {
            $result = $registration['callback']($user, $request, $context);
            if (!is_array($result)) {
                throw new UnexpectedValueException('An auth attributes closure must return an array');
            }
            $attributes = array_merge($attributes, $result);
        }

        return $attributes;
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

    private function tokenResponse($user, Request $request, string $context, string $name, array $abilities = ['*']): JsonResponse
    {
        $expiration = config('sanctum.expiration');
        $expiresAt = $expiration ? now()->addMinutes($expiration) : null;
        $newToken = $user->createToken($name, $abilities, $expiresAt);

        return response()->json(array_merge($this->authAttributes($user, $request, $context), [
            static::tokenKey() => $newToken->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $expiresAt?->toIso8601String(),
        ]));
    }

    /** The name of the key holding the bearer token in the login and refresh responses (bl-backpack.api.token_key) */
    public static function tokenKey(): string
    {
        return config('bl-backpack.api.token_key') ?: 'token';
    }

    private static function coreResponseKeys(): array
    {
        return [self::tokenKey(), 'token_type', 'expires_at'];
    }
}
