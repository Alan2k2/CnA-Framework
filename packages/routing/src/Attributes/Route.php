<?php

declare(strict_types=1);

namespace CnA\Routing\Attributes;

use Attribute;

/**
 * PHP 8.4 Attribute for declarative controller route registration.
 *
 * Example: #[Route('/orders/{order}', methods: ['GET'], name: 'orders.show', middleware: ['auth'])]
 */
#[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
class Route
{
    /**
     * @param string $uri
     * @param array<string> $methods
     * @param string|null $name
     * @param array<string> $middleware
     */
    public function __construct(
        public readonly string $uri,
        public readonly array $methods = ['GET'],
        public readonly ?string $name = null,
        public readonly array $middleware = []
    ) {
    }
}
