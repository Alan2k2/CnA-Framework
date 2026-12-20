<?php

declare(strict_types=1);

namespace Tests\Feature;

use CnA\Testing\TestCase;

class V31AdminAndChatbotFeatureTest extends TestCase
{
    public function testDjangoStyleAdminModelsAndAuditEndpoints(): void
    {
        $models = $this->get('/admin/api/models');
        $models->assertOk()->assertJsonStructure(['total', 'models']);

        $audit = $this->get('/admin/api/audit');
        $audit->assertOk()
            ->assertJsonPath('integrity_verified', true)
            ->assertJsonStructure(['integrity_verified', 'count', 'entries']);
    }

    public function testTurnkeyChatbotHttpApiAndEmbedWidget(): void
    {
        $list = $this->get('/api/v1/chatbots');
        $list->assertOk()->assertJsonStructure(['total', 'chatbots']);

        $chat = $this->post('/api/v1/chatbot/website/chat', [
            'message' => 'What is CnA Framework?',
            'session_id' => 'test_web_1',
        ]);
        $chat->assertOk()
            ->assertJsonPath('preset', 'website')
            ->assertJsonPath('blocked', false)
            ->assertSee('CnA Framework');

        $widget = $this->get('/api/v1/chatbot/website/widget.js');
        $widget->assertOk()->assertSee('CnA Website Assistant');
    }
}
