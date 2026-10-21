<?php

namespace Baseline\Backpack\Auth;

use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Authenticatable;
use Laravel\Sanctum\Sanctum;

/**
 * The "backpack" guard: the normal session guard, falling back to a Sanctum bearer token.
 * Because backpack_user() resolves this guard, everything using it works for both.
 * Token authentication never touches the session and never fires login events.
 */
class BackpackSanctumGuard extends SessionGuard
{
    protected ?int $tokenExpiration = null;

    public function setTokenExpiration(?int $minutes): static
    {
        $this->tokenExpiration = $minutes;
        return $this;
    }

    public function viaToken(): bool
    {
        return $this->user() && method_exists($this->user, 'currentAccessToken')
            && $this->user->currentAccessToken() instanceof \Laravel\Sanctum\PersonalAccessToken;
    }

    public function user()
    {
        if (!is_null($this->user)) {
            return $this->user;
        }
        if ($user = $this->bearerUser()) {
            return $this->user = $user;
        }
        return parent::user();
    }

    /**
     * An opaque string identifying the current login across requests, for both session and token auth.
     * Token logins are keyed on the personal access token id, web logins on the session id.
     * Values are HMAC-hashed with the app key so raw session/token identifiers are never exposed.
     * Returns null when nobody is authenticated.
     */
    public function sessionString(): ?string
    {
        if (!$this->check()) {
            return null;
        }
        if ($this->viaToken()) {
            return $this->hashSessionValue('token', (string) $this->user()->currentAccessToken()->getKey());
        }
        $sessionId = $this->session?->getId();

        return $sessionId ? $this->hashSessionValue('web', $sessionId) : null;
    }

    protected function hashSessionValue(string $type, string $value): string
    {
        return $type . ':' . hash_hmac('sha256', $value, (string) config('app.key'));
    }

    protected function bearerUser(): ?Authenticatable
    {
        $token = $this->request->bearerToken();
        if (!$token) {
            return null;
        }
        $model = Sanctum::$personalAccessTokenModel;
        $accessToken = $model::findToken($token);
        if (!$accessToken
            || ($this->tokenExpiration && $accessToken->created_at?->lte(now()->subMinutes($this->tokenExpiration)))
            || ($accessToken->expires_at && $accessToken->expires_at->isPast())
        ) {
            return null;
        }
        $tokenable = $accessToken->tokenable()->withoutGlobalScopes()->first();
        // the token must belong to a user of this guard's provider
        if (!$tokenable || !($tokenable instanceof Authenticatable)
            || !is_a($tokenable, $this->provider->getModel() ?? $tokenable::class)
        ) {
            return null;
        }
        $accessToken->forceFill(['last_used_at' => now()])->save();
        return $tokenable->withAccessToken($accessToken);
    }

}
