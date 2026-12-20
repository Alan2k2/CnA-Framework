<?php

declare(strict_types=1);

namespace CnA\Ai\Chatbot;

use CnA\Ai\AiManager;

/**
 * Central registry for turnkey Website, CRM, CMS, and Support AI Chatbots.
 */
class ChatbotManager
{
    /** @var array<string, Chatbot> */
    protected array $bots = [];

    public function __construct(protected ?AiManager $ai = null)
    {
        $this->ai = $ai ?? new AiManager();
        $this->registerDefaultPresets();
    }

    public function register(string $slug, Chatbot $bot): static
    {
        $this->bots[strtolower($slug)] = $bot;
        return $this;
    }

    public function get(string $slug): ?Chatbot
    {
        return $this->bots[strtolower($slug)] ?? null;
    }

    /** @return array<string, array<string, mixed>> */
    public function all(): array
    {
        $out = [];
        foreach ($this->bots as $slug => $bot) {
            $out[$slug] = array_merge(['slug' => $slug], $bot->toMeta());
        }
        return $out;
    }

    protected function registerDefaultPresets(): void
    {
        $website = Chatbot::forWebsite('CnA Website Assistant', $this->ai)
            ->ingestFaq('What is CnA Framework?', 'CnA Framework v3.1 is a zero-dependency, contract-driven PHP 8.4+ platform with OWASP ASVS Level 2 security, WAF, TOTP 2FA, Django-style Admin Studio, Vite frontend, and turnkey AI Chatbots.')
            ->ingestFaq('How do I install or run CnA?', 'Clone the repo, copy .env.example to .env, run `php cna key:generate`, and start the unified PHP + Vite dev server with `php cna dev`.')
            ->ingestFaq('What license does CnA use?', 'CnA Framework is dual-licensed under GNU AGPLv3 (free for open-source with patent protection) and the CnA Commercial License for closed-source proprietary use.');

        $crm = Chatbot::forCrm('CnA CRM Assistant', $this->ai)
            ->ingestFaq('How do I qualify a lead?', 'Capture contact name, company, budget, timeline, and use case, then store it via the CRM pipeline or trigger a CnA Workflow.')
            ->ingestFaq('How do I check orders?', 'Query `/api/v1/orders` or inspect the `orders` model directly inside the Django-style Admin Studio.');

        $cms = Chatbot::forCms('CnA CMS Assistant', $this->ai)
            ->ingestFaq('How do I optimize SEO?', 'Provide a clear H1 title, a concise 150-character meta description, semantic headings, and structured OpenGraph tags.');

        $this->register('website', $website);
        $this->register('crm', $crm);
        $this->register('cms', $cms);
    }
}
