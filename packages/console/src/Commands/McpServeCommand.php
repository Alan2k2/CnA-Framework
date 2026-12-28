<?php

declare(strict_types=1);

namespace CnA\Console\Commands;

use CnA\Ai\Mcp\McpServer;
use CnA\Console\Command;

class McpServeCommand extends Command
{
    protected string $name = 'mcp:serve';
    protected string $description = 'Start the native JSON-RPC 2.0 Model Context Protocol (MCP) stdio server';

    public function handle(): int
    {
        /** @var McpServer $server */
        $server = $this->app->has(McpServer::class)
            ? $this->app->make(McpServer::class)
            : new McpServer('cna-framework-mcp', $this->app->version());

        $once = $this->option('once');
        if (is_string($once) && $once !== '') {
            $req = json_decode($once, true);
            if (!is_array($req)) {
                $this->error('Invalid JSON-RPC payload.');
                return Command::INVALID;
            }
            echo json_encode($server->handleRequest($req), JSON_UNESCAPED_SLASHES) . PHP_EOL;
            return Command::SUCCESS;
        }

        $stdin = fopen('php://stdin', 'r');
        if ($stdin === false) {
            return Command::FAILURE;
        }

        while (($line = fgets($stdin)) !== false) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $req = json_decode($line, true);
            if (is_array($req)) {
                fwrite(STDOUT, json_encode($server->handleRequest($req), JSON_UNESCAPED_SLASHES) . PHP_EOL);
                fflush(STDOUT);
            }
        }

        fclose($stdin);
        return Command::SUCCESS;
    }
}
