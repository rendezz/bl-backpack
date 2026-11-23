<?php

namespace Baseline\Backpack\Controller;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * OAuth 2.1 authorization server (authorization code + PKCE S256, refresh tokens, client credentials,
 * dynamic client registration and discovery metadata). Access tokens are Sanctum personal access tokens
 * whose abilities are the granted scopes, so the backpack guard and all ability/tenant checks work unchanged.
 */
class OAuthController extends Controller
{
    private const LOOPBACK_HOSTS = ['localhost', '127.0.0.1', '[::1]'];

    public static function enabled(): bool
    {
        return (bool)config('bl-backpack.api.oauth.enabled');
    }

    /** Called by routes/api.php */
    public static function setupRoutes(): void
    {
        $path = trim(config('bl-backpack.api.oauth.path', 'oauth'), '/');
        $mcp = trim(config('bl-backpack.api.oauth.mcp_path', 'mcp'), '/');

        Route::get('.well-known/oauth-authorization-server', [static::class, 'authorizationServerMetadata'])->name('bl-backpack.oauth.metadata.server');
        Route::get('.well-known/oauth-protected-resource', [static::class, 'protectedResourceMetadata'])->name('bl-backpack.oauth.metadata.resource');
        Route::get('.well-known/oauth-protected-resource/' . $mcp, [static::class, 'protectedResourceMetadata']);

        Route::middleware('web')->group(function () use ($path) {
            Route::get($path . '/authorize', [static::class, 'authorizeForm'])->name('bl-backpack.oauth.authorize');
            Route::post($path . '/authorize', [static::class, 'authorizeDecision'])
                ->middleware('throttle:20,1')->name('bl-backpack.oauth.authorize.decision');
        });
        Route::middleware('throttle:60,1')->group(function () use ($path) {
            Route::post($path . '/token', [static::class, 'token'])->name('bl-backpack.oauth.token');
            Route::get($path . '/userinfo', [static::class, 'userinfo'])->name('bl-backpack.oauth.userinfo');
            if (config('bl-backpack.api.oauth.registration_enabled', true)) {
                Route::post($path . '/register', [static::class, 'register'])->name('bl-backpack.oauth.register');
            }
        });

        Route::match(['get', 'post', 'delete'], $mcp, [\Baseline\Backpack\Controller\McpController::class, 'handle'])
            ->middleware('api')->name('bl-backpack.mcp');
    }

    public static function issuer(): string
    {
        return rtrim(url('/'), '/');
    }

    public static function mcpUrl(): string
    {
        return self::issuer() . '/' . trim(config('bl-backpack.api.oauth.mcp_path', 'mcp'), '/');
    }

    /** The WWW-Authenticate challenge pointing clients at the protected resource metadata */
    public static function challenge(): string
    {
        return 'Bearer resource_metadata="' . self::issuer() . '/.well-known/oauth-protected-resource"';
    }

    private static function endpoint(string $name): string
    {
        return self::issuer() . '/' . trim(config('bl-backpack.api.oauth.path', 'oauth'), '/') . '/' . $name;
    }

    public function protectedResourceMetadata(): JsonResponse
    {
        return response()->json([
            'resource' => self::mcpUrl(),
            'authorization_servers' => [self::issuer()],
            'scopes_supported' => array_keys(config('bl-backpack.api.oauth.scopes', [])),
            'bearer_methods_supported' => ['header'],
        ]);
    }

    public function authorizationServerMetadata(): JsonResponse
    {
        $metadata = [
            'issuer' => self::issuer(),
            'authorization_endpoint' => self::endpoint('authorize'),
            'token_endpoint' => self::endpoint('token'),
            'userinfo_endpoint' => self::endpoint('userinfo'),
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token', 'client_credentials'],
            'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => ['none', 'client_secret_post', 'client_secret_basic'],
            'scopes_supported' => array_keys(config('bl-backpack.api.oauth.scopes', [])),
        ];
        if (config('bl-backpack.api.oauth.registration_enabled', true)) {
            $metadata['registration_endpoint'] = self::endpoint('register');
        }

        return response()->json($metadata);
    }

    /**
     * Identifies the user behind a bearer access token obtained from /oauth/token.
     * Returns `sub` (the user id) plus any attributes registered with ApiAuthController::registerAuthAttributes().
     */
    public function userinfo(Request $request): JsonResponse
    {
        $guard = backpack_auth();
        $user = $request->bearerToken() && $guard->check() && $guard->viaToken() ? $guard->user() : null;
        if (!$user || (isset($user->enabled) && !$user->enabled)) {
            return response()->json(['error' => 'invalid_token', 'error_description' => 'The access token is invalid or expired'], 401)
                ->header('WWW-Authenticate', 'Bearer error="invalid_token"');
        }

        return response()->json(app(ApiAuthController::class)->userinfoAttributes($user, $request));
    }

    /** RFC 7591 dynamic client registration; only public PKCE clients with allow-listed redirect URIs */
    public function register(Request $request): JsonResponse
    {
        $uris = $request->input('redirect_uris');
        if (!is_array($uris) || !$uris || count($uris) > 10) {
            return $this->oauthError('invalid_redirect_uri', 'redirect_uris is required');
        }
        foreach ($uris as $uri) {
            if (!is_string($uri) || !$this->redirectAllowed($uri, (array)config('bl-backpack.api.oauth.allowed_redirect_uris', []))) {
                return $this->oauthError('invalid_redirect_uri', 'The redirect URI is not allowed');
            }
        }
        $name = Str::limit(trim((string)$request->input('client_name', 'MCP client')), 100, '');
        $id = (string)Str::uuid();
        DB::table('bl_oauth_clients')->insert([
            'id' => $id,
            'name' => $name !== '' ? $name : 'MCP client',
            'redirect_uris' => json_encode(array_values($uris)),
            'grant_types' => json_encode(['authorization_code', 'refresh_token']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'client_id' => $id,
            'client_name' => $name,
            'redirect_uris' => array_values($uris),
            'grant_types' => ['authorization_code', 'refresh_token'],
            'response_types' => ['code'],
            'token_endpoint_auth_method' => 'none',
        ], 201);
    }

    public function authorizeForm(Request $request)
    {
        $params = $this->validateAuthorizeRequest($request);
        if ($params instanceof \Symfony\Component\HttpFoundation\Response) {
            return $params;
        }

        return response()->view('bl-backpack::oauth.authorize', [
            'client' => $params['client'],
            'params' => $params['params'],
            'scopes' => array_intersect_key(config('bl-backpack.api.oauth.scopes', []), array_flip($params['scopes'])),
            'loggedIn' => backpack_auth()->check(),
            'column' => backpack_authentication_column(),
            'error' => null,
        ])->header('X-Frame-Options', 'DENY');
    }

    public function authorizeDecision(Request $request)
    {
        $params = $this->validateAuthorizeRequest($request);
        if ($params instanceof \Symfony\Component\HttpFoundation\Response) {
            return $params;
        }
        $redirect = $params['params']['redirect_uri'];
        $state = $params['params']['state'] ?? null;
        if ($request->input('decision') !== 'approve') {
            return $this->redirectWith($redirect, ['error' => 'access_denied', 'state' => $state]);
        }

        $user = backpack_auth()->check() ? backpack_auth()->user() : null;
        if (!$user) {
            $column = backpack_authentication_column();
            $provider = backpack_auth()->getProvider();
            $candidate = $provider->retrieveByCredentials([$column => (string)$request->input($column)]);
            if (!$candidate || !$provider->validateCredentials($candidate, ['password' => (string)$request->input('password')])) {
                return response()->view('bl-backpack::oauth.authorize', [
                    'client' => $params['client'],
                    'params' => $params['params'],
                    'scopes' => array_intersect_key(config('bl-backpack.api.oauth.scopes', []), array_flip($params['scopes'])),
                    'loggedIn' => false,
                    'column' => $column,
                    'error' => 'Invalid credentials',
                ], 401)->header('X-Frame-Options', 'DENY');
            }
            $user = $candidate;
        }
        if (isset($user->enabled) && !$user->enabled) {
            return $this->redirectWith($redirect, ['error' => 'access_denied', 'error_description' => 'The user is disabled', 'state' => $state]);
        }

        $code = Str::random(64);
        DB::table('bl_oauth_authorization_codes')->insert([
            'code_hash' => hash('sha256', $code),
            'client_id' => $params['client']->id,
            'user_id' => (string)$user->getAuthIdentifier(),
            'redirect_uri' => $redirect,
            'code_challenge' => $params['params']['code_challenge'],
            'scopes' => json_encode($params['scopes']),
            'expires_at' => now()->addMinutes((int)config('bl-backpack.api.oauth.auth_code_minutes', 5)),
        ]);

        return $this->redirectWith($redirect, ['code' => $code, 'state' => $state]);
    }

    public function token(Request $request): JsonResponse
    {
        $client = $this->authenticateClient($request);
        if (!$client) {
            return $this->oauthError('invalid_client', 'Client authentication failed', 401);
        }
        $grantType = (string)$request->input('grant_type');
        if (!in_array($grantType, json_decode($client->grant_types, true), true)) {
            return $this->oauthError('unauthorized_client', 'The client may not use this grant type');
        }

        return match ($grantType) {
            'authorization_code' => $this->authorizationCodeGrant($request, $client),
            'refresh_token' => $this->refreshTokenGrant($request, $client),
            'client_credentials' => $this->clientCredentialsGrant($request, $client),
            default => $this->oauthError('unsupported_grant_type', 'Unsupported grant_type'),
        };
    }

    private function authorizationCodeGrant(Request $request, object $client): JsonResponse
    {
        $hash = hash('sha256', (string)$request->input('code'));
        $row = DB::table('bl_oauth_authorization_codes')->where('code_hash', $hash)->first();
        // single use: whoever deletes the row owns the code
        if (!$row || DB::table('bl_oauth_authorization_codes')->where('code_hash', $hash)->delete() !== 1) {
            return $this->oauthError('invalid_grant', 'Invalid authorization code');
        }
        if ($row->client_id !== $client->id || now()->gt($row->expires_at) || $row->redirect_uri !== (string)$request->input('redirect_uri')) {
            return $this->oauthError('invalid_grant', 'Invalid authorization code');
        }
        $verifier = (string)$request->input('code_verifier');
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        if (!preg_match('/^[A-Za-z0-9\-._~]{43,128}$/', $verifier) || !hash_equals($row->code_challenge, $challenge)) {
            return $this->oauthError('invalid_grant', 'PKCE verification failed');
        }
        $user = $this->findUser($row->user_id);
        if (!$user || (isset($user->enabled) && !$user->enabled)) {
            return $this->oauthError('invalid_grant', 'The user is not available');
        }

        return $this->issueTokens($user, $client, json_decode($row->scopes, true), true);
    }

    private function refreshTokenGrant(Request $request, object $client): JsonResponse
    {
        $hash = hash('sha256', (string)$request->input('refresh_token'));
        $row = DB::table('bl_oauth_refresh_tokens')->where('token_hash', $hash)->first();
        // rotation: a refresh token works once
        if (!$row || DB::table('bl_oauth_refresh_tokens')->where('token_hash', $hash)->delete() !== 1) {
            return $this->oauthError('invalid_grant', 'Invalid refresh token');
        }
        if ($row->client_id !== $client->id || now()->gt($row->expires_at)) {
            return $this->oauthError('invalid_grant', 'Invalid refresh token');
        }
        $user = $this->findUser($row->user_id);
        if (!$user || (isset($user->enabled) && !$user->enabled)) {
            return $this->oauthError('invalid_grant', 'The user is not available');
        }
        if ($row->access_token_id) {
            $user->tokens()->whereKey($row->access_token_id)->delete();
        }
        $scopes = json_decode($row->scopes, true);
        if ($request->filled('scope')) {
            $requested = preg_split('/\s+/', trim((string)$request->input('scope')));
            if (array_diff($requested, $scopes)) {
                return $this->oauthError('invalid_scope', 'Scope exceeds the original grant');
            }
            $scopes = $requested;
        }

        return $this->issueTokens($user, $client, $scopes, true);
    }

    private function clientCredentialsGrant(Request $request, object $client): JsonResponse
    {
        $user = $client->user_id ? $this->findUser($client->user_id) : null;
        if (!$client->secret || !$user || (isset($user->enabled) && !$user->enabled)) {
            return $this->oauthError('unauthorized_client', 'The client is not available for client credentials');
        }
        $scopes = $this->resolveScopes((string)$request->input('scope'));
        if ($scopes === null) {
            return $this->oauthError('invalid_scope', 'Unknown scope');
        }

        return $this->issueTokens($user, $client, $scopes, false);
    }

    private function issueTokens($user, object $client, array $scopes, bool $withRefresh): JsonResponse
    {
        $minutes = (int)config('bl-backpack.api.oauth.access_token_minutes', 60);
        $expiresAt = now()->addMinutes($minutes);
        $access = $user->createToken('oauth:' . $client->name, $scopes, $expiresAt);
        $body = [
            'access_token' => $access->plainTextToken,
            'token_type' => 'Bearer',
            'expires_in' => $minutes * 60,
            'scope' => implode(' ', $scopes),
        ];
        if ($withRefresh) {
            $refresh = Str::random(80);
            DB::table('bl_oauth_refresh_tokens')->insert([
                'token_hash' => hash('sha256', $refresh),
                'client_id' => $client->id,
                'user_id' => (string)$user->getAuthIdentifier(),
                'access_token_id' => $access->accessToken->getKey(),
                'scopes' => json_encode($scopes),
                'expires_at' => now()->addDays((int)config('bl-backpack.api.oauth.refresh_token_days', 30)),
            ]);
            $body['refresh_token'] = $refresh;
        }

        return response()->json($body)->withHeaders(['Cache-Control' => 'no-store', 'Pragma' => 'no-cache']);
    }

    /** @return array{client: object, params: array, scopes: array}|\Illuminate\Http\Response */
    private function validateAuthorizeRequest(Request $request)
    {
        $client = DB::table('bl_oauth_clients')->where('id', (string)$request->input('client_id'))->first();
        $redirect = (string)$request->input('redirect_uri');
        $registered = $client ? json_decode($client->redirect_uris, true) : [];
        if (!$client || !$redirect || !$this->redirectMatches($redirect, $registered)
            || !in_array('authorization_code', json_decode($client->grant_types, true), true)) {
            return response('Invalid client or redirect URI', 400);
        }
        $state = $request->input('state');
        if ($request->input('response_type') !== 'code') {
            return $this->redirectWith($redirect, ['error' => 'unsupported_response_type', 'state' => $state]);
        }
        $challenge = (string)$request->input('code_challenge');
        if ($request->input('code_challenge_method') !== 'S256' || !preg_match('/^[A-Za-z0-9\-._~]{43,128}$/', $challenge)) {
            return $this->redirectWith($redirect, ['error' => 'invalid_request', 'error_description' => 'PKCE with S256 is required', 'state' => $state]);
        }
        $scopes = $this->resolveScopes((string)$request->input('scope'));
        if ($scopes === null) {
            return $this->redirectWith($redirect, ['error' => 'invalid_scope', 'state' => $state]);
        }

        return [
            'client' => $client,
            'scopes' => $scopes,
            'params' => [
                'client_id' => $client->id,
                'redirect_uri' => $redirect,
                'response_type' => 'code',
                'scope' => implode(' ', $scopes),
                'state' => $state,
                'code_challenge' => $challenge,
                'code_challenge_method' => 'S256',
            ],
        ];
    }

    /** null when an unknown scope is requested */
    private function resolveScopes(string $requested): ?array
    {
        $requested = array_values(array_filter(preg_split('/\s+/', trim($requested))));
        if (!$requested) {
            return array_values((array)config('bl-backpack.api.oauth.default_scopes', ['jsonapi']));
        }
        $known = config('bl-backpack.api.oauth.scopes', []);
        foreach ($requested as $scope) {
            if (!isset($known[$scope])) {
                return null;
            }
        }

        return $requested;
    }

    private function authenticateClient(Request $request): ?object
    {
        $id = $request->input('client_id');
        $secret = $request->input('client_secret');
        if ($request->getUser() !== null) {
            $id = urldecode($request->getUser());
            $secret = urldecode((string)$request->getPassword());
        }
        $client = $id ? DB::table('bl_oauth_clients')->where('id', (string)$id)->first() : null;
        if (!$client) {
            return null;
        }
        if ($client->secret !== null && !Hash::check((string)$secret, $client->secret)) {
            return null;
        }

        return $client;
    }

    private function findUser($id)
    {
        $model = backpack_auth()->getProvider()->getModel();

        return $model::withoutGlobalScopes()->find($id);
    }

    private function redirectAllowed(string $uri, array $allowed): bool
    {
        foreach ($allowed as $candidate) {
            if ($this->redirectMatches($uri, [$candidate])) {
                return true;
            }
        }

        return false;
    }

    /** Exact match; loopback redirects may differ in port only (RFC 8252) */
    private function redirectMatches(string $uri, array $registered): bool
    {
        foreach ($registered as $candidate) {
            if (hash_equals($candidate, $uri)) {
                return true;
            }
            $a = parse_url($uri);
            $b = parse_url($candidate);
            if ($a && $b && ($a['scheme'] ?? '') === 'http' && ($b['scheme'] ?? '') === 'http'
                && in_array($a['host'] ?? '', self::LOOPBACK_HOSTS, true) && ($a['host'] ?? '') === ($b['host'] ?? null)
                && ($a['path'] ?? '') === ($b['path'] ?? '') && ($a['query'] ?? '') === ($b['query'] ?? '')
            ) {
                return true;
            }
        }

        return false;
    }

    private function redirectWith(string $uri, array $params)
    {
        $query = http_build_query(array_filter($params, fn($v) => $v !== null));

        return redirect()->away($uri . (str_contains($uri, '?') ? '&' : '?') . $query);
    }

    private function oauthError(string $error, string $description, int $status = 400): JsonResponse
    {
        return response()->json(['error' => $error, 'error_description' => $description], $status)
            ->withHeaders(['Cache-Control' => 'no-store']);
    }
}
