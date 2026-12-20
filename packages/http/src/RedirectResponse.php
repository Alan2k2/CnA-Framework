<?php

declare(strict_types=1);

namespace CnA\Http;

use CnA\Auth\SessionManager;
use CnA\Container\Container;

class RedirectResponse extends Response
{
    public function __construct(string $url, int $status = 302, array $headers = [])
    {
        $headers['Location'] = $url;
        parent::__construct('', $status, $headers);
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
        // Never flash sensitive password fields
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
