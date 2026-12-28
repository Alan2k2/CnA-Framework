<?php

declare(strict_types=1);

namespace CnA\Core\Facades;

use CnA\Contracts\Routing\RouterInterface;

class Route extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return RouterInterface::class;
    }
}
