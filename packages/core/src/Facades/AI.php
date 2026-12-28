<?php

declare(strict_types=1);

namespace CnA\Core\Facades;

use CnA\Ai\Agents\AgentRunner;
use CnA\Ai\AiManager;
use CnA\Ai\Chatbot\Chatbot;
use CnA\Ai\Chatbot\ChatbotManager;
use CnA\Ai\Mcp\McpServer;
use CnA\Container\Container;

class AI extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return AiManager::class;
    }

    public static function agent(string $name = 'CnA Agent', string $systemPrompt = ''): AgentRunner
    {
        $ai = static::getFacadeRoot();
        return new AgentRunner($name, $ai, $systemPrompt ?: 'You are an autonomous enterprise AI agent.');
    }

    public static function chatbot(string $slug): ?Chatbot
    {
        $container = Container::getInstance();
        if ($container !== null && $container->has(ChatbotManager::class)) {
            return $container->make(ChatbotManager::class)->get($slug);
        }
        return null;
    }

    public static function mcp(): McpServer
    {
        $container = Container::getInstance();
        if ($container !== null && $container->has(McpServer::class)) {
            return $container->make(McpServer::class);
        }
        return new McpServer();
    }
}
