<?php

declare(strict_types=1);

use CnA\Core\Facades\Route;

/*
|--------------------------------------------------------------------------
| AI Agents, Chatbots & MCP Routes
|--------------------------------------------------------------------------
|
| Register custom AI Agent endpoints, Chatbot presets, and MCP tools here.
| Built-in endpoints already active via CnA Framework v4.0:
|   - POST /mcp                         (Native JSON-RPC 2.0 MCP Server)
|   - POST /api/v1/agent/run            (Autonomous ReAct Agent Runner)
|   - GET  /api/v1/chatbots             (List Website/CRM/CMS Chatbots)
|   - POST /api/v1/chatbot/{bot}/chat   (Chat with RAG & Safety Guards)
|   - GET  /api/v1/chatbot/{bot}/widget.js (1-Line Embeddable Chat Widget)
|   - GET  /api/v1/stream/health        (Live SSE Telemetry Stream)
|
*/
