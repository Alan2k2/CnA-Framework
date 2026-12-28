<?php

declare(strict_types=1);

namespace CnA\Ai\Mcp;

use CnA\Ai\Agents\AgentRunner;

/**
 * Native JSON-RPC 2.0 Model Context Protocol (MCP) Server.
 * Exposes CnA Tools and Resources over HTTP (POST /mcp) or CLI stdio (`php cna mcp:serve`)
 * so external AI IDEs and agents (Antigravity, Claude, Cursor) can directly invoke CnA tools.
 */
class McpServer
{
    public const PROTOCOL_VERSION = '2024-11-05';

    /** @var array<string, array{description: string, inputSchema: array, handler: callable}> */
    protected array $tools = [];

    /** @var array<string, array{name: string, mimeType: string, description: string, reader: callable}> */
    protected array $resources = [];

    public function __construct(
        protected string $serverName = 'cna-framework-mcp',
        protected string $serverVersion = '4.0.0'
    ) {
    }

    public function registerTool(string $name, string $description, array $inputSchema, callable $handler): static
    {
        $this->tools[$name] = [
            'description' => $description,
            'inputSchema' => $inputSchema,
            'handler' => $handler,
        ];
        return $this;
    }

    public function registerResource(string $uri, string $name, string $description, callable $reader, string $mimeType = 'application/json'): static
    {
        $this->resources[$uri] = [
            'name' => $name,
            'mimeType' => $mimeType,
            'description' => $description,
            'reader' => $reader,
        ];
        return $this;
    }

    /**
     * Handle a single JSON-RPC 2.0 MCP request payload and return the JSON-RPC 2.0 response array.
     */
    public function handleRequest(array $rpc): array
    {
        $id = $rpc['id'] ?? null;
        $method = (string) ($rpc['method'] ?? '');
        $params = is_array($rpc['params'] ?? null) ? $rpc['params'] : [];

        try {
            $result = match ($method) {
                'initialize' => [
                    'protocolVersion' => self::PROTOCOL_VERSION,
                    'serverInfo' => [
                        'name' => $this->serverName,
                        'version' => $this->serverVersion,
                    ],
                    'capabilities' => [
                        'tools' => ['listChanged' => false],
                        'resources' => ['subscribe' => false, 'listChanged' => false],
                    ],
                ],
                'ping' => new \stdClass(),
                'tools/list' => ['tools' => $this->listTools()],
                'tools/call' => $this->callTool((string) ($params['name'] ?? ''), is_array($params['arguments'] ?? null) ? $params['arguments'] : []),
                'resources/list' => ['resources' => $this->listResources()],
                'resources/read' => $this->readResource((string) ($params['uri'] ?? '')),
                default => throw new \InvalidArgumentException("MCP method [{$method}] not found.", -32601),
            };

            return [
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => $result,
            ];
        } catch (\Throwable $e) {
            $code = ($e->getCode() < 0) ? (int) $e->getCode() : -32603;
            return [
                'jsonrpc' => '2.0',
                'id' => $id,
                'error' => [
                    'code' => $code,
                    'message' => $e->getMessage(),
                ],
            ];
        }
    }

    protected function listTools(): array
    {
        $out = [];
        foreach ($this->tools as $name => $def) {
            $out[] = [
                'name' => $name,
                'description' => $def['description'],
                'inputSchema' => $def['inputSchema'],
            ];
        }
        return $out;
    }

    protected function callTool(string $name, array $arguments): array
    {
        if (!isset($this->tools[$name])) {
            throw new \InvalidArgumentException("MCP tool [{$name}] is not registered.", -32602);
        }

        $result = ($this->tools[$name]['handler'])($arguments);
        $text = is_string($result) ? $result : json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        return [
            'content' => [
                ['type' => 'text', 'text' => (string) $text],
            ],
            'isError' => false,
        ];
    }

    protected function listResources(): array
    {
        $out = [];
        foreach ($this->resources as $uri => $res) {
            $out[] = [
                'uri' => $uri,
                'name' => $res['name'],
                'description' => $res['description'],
                'mimeType' => $res['mimeType'],
            ];
        }
        return $out;
    }

    protected function readResource(string $uri): array
    {
        if (!isset($this->resources[$uri])) {
            throw new \InvalidArgumentException("MCP resource [{$uri}] not found.", -32602);
        }
        $res = $this->resources[$uri];
        $content = ($res['reader'])();
        $text = is_string($content) ? $content : json_encode($content, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        return [
            'contents' => [
                [
                    'uri' => $uri,
                    'mimeType' => $res['mimeType'],
                    'text' => (string) $text,
                ],
            ],
        ];
    }
}
