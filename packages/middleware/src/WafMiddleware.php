<?php

declare(strict_types=1);

namespace CnA\Middleware;

use CnA\Contracts\Http\MiddlewareInterface;
use CnA\Contracts\Http\RequestInterface;
use CnA\Contracts\Http\ResponseInterface;
use CnA\Security\Firewall\SecurityFirewall;

class WafMiddleware implements MiddlewareInterface
{
    public function __construct(protected ?SecurityFirewall $firewall = null)
    {
        $this->firewall = $firewall ?? new SecurityFirewall();
    }

    public function process(RequestInterface $request, callable $next): ResponseInterface
    {
        $clientIp = $_SERVER['REMOTE_ADDR'] ?? null;
        $this->firewall->enforce($request, is_string($clientIp) ? $clientIp : null);
        return $next($request);
    }
}
