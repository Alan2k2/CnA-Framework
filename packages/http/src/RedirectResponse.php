<?php

declare(strict_types=1);

namespace CnA\Http;

use CnA\Auth\SessionManager;
use CnA\Container\Container;
use CnA\Contracts\Exceptions\SecurityException;

class RedirectResponse extends Response
{
    public function __construct(string $url, int $status = 302, array $headers = [])
    {
        if (preg_match('/[\r\n\0]/', $url) === 1) {
            throw new SecurityException('CRLF or null-byte injection detected in redirect URL.');
        }

        if (preg_match('/^\s*(javascript|data|vbscript):/i', $url) === 1) {
            throw new SecurityException('Dangerous URI scheme rejected in redirect URL.');
        }

        $headers['Location'] = $url;
        parent::__construct('', $status, $headers);
    }

    /**
     * Validate that a redirect URL is safe (relative path or matching the allowed same-origin host).
     * Prevents Open Redirect vulnerabilities (CWE-601).
     */
    public static function isSafeRedirectUrl(string $url, ?string $allowedHost = null): bool
    {
        if ($url === '' || preg_match('/[\r\n\0]/', $url) === 1) {
            return false;
        }

        // Reject protocol-relative URLs like //evil.com or /\evil.com
        if (str_starts_with($url, '//') || str_starts_with($url, '/\\')) {
            return false;
        }

        // Relative path starting with single /
        if (str_starts_with($url, '/')) {
            return true;
        }

        $parsed = parse_url($url);
        if ($parsed === false || !isset($parsed['scheme'], $parsed['host'])) {
            return false;
        }

        $scheme = $parsed['scheme'];
        if ($scheme !== 'http' && $scheme !== 'https') {
            return false;
        }

        if ($allowedHost === null || $allowedHost === '') {
            return false;
        }

        return strtolower($parsed['host']) === strtolower($allowedHost);
    }

    public function with(string $key, mixed $value): static
    {
        $session = $this->resolveSession();
        if ($session !== null) {
            $session->flash($key, $value);
        }
        return $this;
    }

    public function withErrors(array $errors): static
    {
        return $this->with('_errors', $errors);
    }

    public function withInput(array $input): static
    {
        unset($input['password'], $input['password_confirmation'], $input['_token']);
        return $this->with('_old_input', $input);
    }

    protected function resolveSession(): ?SessionManager
    {
        $container = Container::getInstance();
        if ($container !== null && $container->has(SessionManager::class)) {
            return $container->make(SessionManager::class);
        }
        return null;
    }
}
