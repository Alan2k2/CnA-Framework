<?php

declare(strict_types=1);

namespace CnA\Auth;

use CnA\Security\CsrfTokenManager;

/**
 * First-class, request-isolated Session Manager with flash messaging and CSRF token rotation.
 * Supports in-memory (testing/worker) and file-backed persistence.
 */
class SessionManager
{
    protected string $id;
    protected bool $started = false;
    protected array $attributes = [];

    public function __construct(
        protected ?string $storagePath = null,
        protected string $cookieName = 'cna_session'
    ) {
        $this->id = bin2hex(random_bytes(20));
    }

    public function start(?string $sessionId = null): bool
    {
        if ($sessionId !== null && preg_match('/^[a-f0-9]{20,64}$/i', $sessionId) === 1) {
            $this->id = $sessionId;
        }

        if ($this->storagePath !== null) {
            $file = $this->sessionFilePath();
            if (is_file($file)) {
                $raw = @file_get_contents($file);
                $decoded = is_string($raw) ? json_decode($raw, true) : null;
                if (is_array($decoded)) {
                    $this->attributes = $decoded;
                }
            }
        }

        if (!isset($this->attributes['_token'])) {
            $this->attributes['_token'] = CsrfTokenManager::generateToken();
        }

        $this->started = true;
        return true;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function cookieName(): string
    {
        return $this->cookieName;
    }

    /**
     * Build a hardened OWASP ASVS Set-Cookie header value (HttpOnly, SameSite, Secure).
     */
    public function cookieHeader(bool $secure = true, string $sameSite = 'Lax', int $maxAge = 7200): string
    {
        $parts = [
            "{$this->cookieName}={$this->id}",
            'Path=/',
            "Max-Age={$maxAge}",
            'HttpOnly',
            "SameSite={$sameSite}",
        ];
        if ($secure) {
            $parts[] = 'Secure';
        }
        return implode('; ', $parts);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $this->attributes)) {
            return $this->attributes[$key];
        }
        return $this->attributes['_flash']['old'][$key]
            ?? $this->attributes['_flash']['new'][$key]
            ?? $default;
    }

    public function put(string $key, mixed $value): void
    {
        $this->attributes[$key] = $value;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->attributes)
            || isset($this->attributes['_flash']['old'][$key])
            || isset($this->attributes['_flash']['new'][$key]);
    }

    public function forget(string $key): void
    {
        unset($this->attributes[$key]);
    }

    public function flash(string $key, mixed $value): void
    {
        $this->attributes['_flash']['new'][$key] = $value;
    }

    public function ageFlashData(): void
    {
        $this->attributes['_flash']['old'] = $this->attributes['_flash']['new'] ?? [];
        $this->attributes['_flash']['new'] = [];
    }

    public function token(): string
    {
        if (!isset($this->attributes['_token'])) {
            $this->attributes['_token'] = CsrfTokenManager::generateToken();
        }
        return (string) $this->attributes['_token'];
    }

    public function regenerateToken(): string
    {
        $this->attributes['_token'] = CsrfTokenManager::generateToken();
        return $this->attributes['_token'];
    }

    /**
     * Regenerate session ID to prevent session fixation attacks.
     */
    public function regenerate(bool $destroyOld = true): string
    {
        $oldFile = $this->storagePath !== null ? $this->sessionFilePath() : null;
        $this->id = bin2hex(random_bytes(20));
        if ($destroyOld && $oldFile !== null && is_file($oldFile)) {
            @unlink($oldFile);
        }
        return $this->id;
    }

    public function save(): void
    {
        if ($this->storagePath === null) {
            return;
        }
        if (!is_dir($this->storagePath)) {
            @mkdir($this->storagePath, 0750, true);
        }
        @file_put_contents($this->sessionFilePath(), json_encode($this->attributes, JSON_THROW_ON_ERROR), LOCK_EX);
    }

    public function flush(): void
    {
        $this->attributes = ['_token' => CsrfTokenManager::generateToken()];
    }

    public function reset(): void
    {
        $this->attributes = [];
        $this->started = false;
        $this->id = bin2hex(random_bytes(20));
    }

    public function all(): array
    {
        return $this->attributes;
    }

    protected function sessionFilePath(): string
    {
        return rtrim((string) $this->storagePath, '/\\') . DIRECTORY_SEPARATOR . 'sess_' . $this->id . '.json';
    }
}
