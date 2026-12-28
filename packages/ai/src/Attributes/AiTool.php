<?php

declare(strict_types=1);

namespace CnA\Ai\Attributes;

use Attribute;

/**
 * PHP 8.4 Attribute to expose any PHP method as a schema-validated AI Agent & MCP Tool.
 *
 * Example:
 * #[AiTool('get_order', 'Retrieve an order summary by ID')]
 * public function getOrder(int $id): array { ... }
 */
#[Attribute(Attribute::TARGET_METHOD)]
class AiTool
{
    public function __construct(
        public readonly string $name,
        public readonly string $description
    ) {
    }
}
