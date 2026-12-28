<?php

declare(strict_types=1);

namespace CnA\Core\Facades;

use CnA\Contracts\Logging\LoggerInterface;

class Log extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return LoggerInterface::class;
    }
}
