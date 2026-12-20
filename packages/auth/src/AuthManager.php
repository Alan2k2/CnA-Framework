<?php

declare(strict_types=1);

namespace CnA\Auth;

use CnA\Contracts\Exceptions\AuthenticationException;
use CnA\Contracts\Http\RequestInterface;

class AuthManager
{
    protected ?object $user = null;
    protected ?array $activeToken = null;

    public function __construct(
        protected Hasher $hasher,
        protected ?string $userModel = null,
        protected ?SessionManager $session = null,
        protected ?PersonalAccessTokenManager $tokens = null
    ) {
        $this->tokens = $tokens ?? new PersonalAccessTokenManager();
    }

    public function setUser(?object $user): void
    {
        $this->user = $user;
    }

    public function login(object $user): void
    {
        $this->user = $user;
        if ($this->session !== null) {
            $this->session->regenerate();
            $this->session->put('_auth_user_id', $user->id ?? null);
        }
    }

    public function logout(): void
    {
        $this->user = null;
        $this->activeToken = null;
        if ($this->session !== null) {
            $this->session->forget('_auth_user_id');
            $this->session->regenerate();
        }
    }

    public function user(): ?object
    {
        return $this->user;
    }

    public function id(): int|string|null
    {
        return $this->user?->id ?? null;
    }

    public function check(): bool
    {
        return $this->user !== null;
    }

    public function guest(): bool
    {
        return !$this->check();
    }

    public function tokens(): PersonalAccessTokenManager
    {
        return $this->tokens;
    }

    public function createToken(int|string $userId, string $name, array $abilities = ['*'], ?int $ttlSeconds = null): array
    {
        return $this->tokens->createToken($userId, $name, $abilities, $ttlSeconds);
    }

    public function tokenCan(string $ability): bool
    {
        if ($this->activeToken === null) {
            return false;
        }
        return $this->tokens->tokenCan($this->activeToken, $ability);
    }

    public function authenticate(RequestInterface $request): object
    {
        if ($this->user !== null) {
            return $this->user;
        }

        // 1. Check Session Guard
        if ($this->session !== null) {
            $sessionUserId = $this->session->get('_auth_user_id');
            if ($sessionUserId !== null && $this->userModel !== null && method_exists($this->userModel, 'find')) {
                $user = $this->userModel::find($sessionUserId);
                if ($user !== null) {
                    $this->user = $user;
                    return $user;
                }
            }
        }

        $token = $request->bearerToken();
        if ($token === null) {
            throw new AuthenticationException('Unauthenticated.');
        }

        // 2. Check Scoped Personal Access Token (PAT) Guard
        $patRecord = $this->tokens->verifyToken($token);
        if ($patRecord !== null) {
            $this->activeToken = $patRecord;
            if ($this->userModel !== null && method_exists($this->userModel, 'find')) {
                $user = $this->userModel::find($patRecord['user_id']);
                if ($user !== null) {
                    $this->user = $user;
                    return $user;
                }
            }
            $this->user = (object) ['id' => $patRecord['user_id'], 'token_name' => $patRecord['name']];
            return $this->user;
        }

        // 3. Fallback: Legacy static api_token column lookup
        if ($this->userModel !== null && method_exists($this->userModel, 'where')) {
            $user = $this->userModel::where('api_token', hash('sha256', $token))->first();
            if ($user !== null) {
                $this->user = $user;
                return $user;
            }
        }

        throw new AuthenticationException('Invalid bearer token.');
    }

    public function attempt(string $email, string $password): bool
    {
        if ($this->userModel === null || !method_exists($this->userModel, 'where')) {
            return false;
        }

        $user = $this->userModel::where('email', $email)->first();
        if ($user === null) {
            return false;
        }

        if ($this->hasher->check($password, (string) $user->password)) {
            $this->login($user);
            return true;
        }

        return false;
    }

    public function reset(): void
    {
        $this->user = null;
        $this->activeToken = null;
    }
}
