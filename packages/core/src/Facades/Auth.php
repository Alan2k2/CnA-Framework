<?php

declare(strict_types=1);

namespace CnA\Core\Facades;

use CnA\Auth\AuthManager;

class Auth extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return AuthManager::class;
    }
}
