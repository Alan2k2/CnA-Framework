<?php

declare(strict_types=1);

namespace CnA\Console\Commands;

use CnA\Console\Command;

class MakeChatbotCommand extends Command
{
    protected string $name = 'make:chatbot';
    protected string $description = 'Scaffold a turnkey AI Chatbot class for Website, CRM, CMS, or Support';

    public function handle(): int
    {
        $rawName = $this->argument(0);
        if (!$rawName || !preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/', $rawName)) {
            $this->error('Usage: `php cna make:chatbot SalesBot --preset=crm` (presets: website, crm, cms, support)');
            return Command::INVALID;
        }

        $className = ucfirst($rawName);
        $preset = strtolower((string) ($this->option('preset') ?? 'website'));
        if (!in_array($preset, ['website', 'crm', 'cms', 'support'], true)) {
            $preset = 'website';
        }

        $factoryMethod = match ($preset) {
            'crm' => 'forCrm',
            'cms' => 'forCms',
            'support' => 'forSupport',
            default => 'forWebsite',
        };

        $base = is_dir($this->app->basePath('skeleton')) ? $this->app->basePath('skeleton') : $this->app->basePath();
        $path = "{$base}/app/Ai/Chatbots/{$className}.php";
        @mkdir(dirname($path), 0755, true);

        file_put_contents($path, <<<PHP
<?php

declare(strict_types=1);

namespace App\Ai\Chatbots;

use CnA\Ai\AiManager;
use CnA\Ai\Chatbot\Chatbot;

class {$className}
{
    public static function create(?AiManager \$ai = null): Chatbot
    {
        return Chatbot::{$factoryMethod}('{$className}', \$ai)
            ->ingestFaq('Who are you?', 'I am {$className}, an AI assistant powered by CnA Framework.')
            ->withMaxHistory(12);
    }
}

PHP);

        $slug = strtolower(preg_replace('/(?<!^)[A-Z]/', '-$0', $className));
        $this->info("AI Chatbot [{$className}] ({$preset} preset) scaffolded at: {$path}");
        $this->line("\nEmbed on any website, CRM, or CMS:");
        $this->line("  <script src=\"/api/v1/chatbot/{$slug}/widget.js\" defer></script>");

        return Command::SUCCESS;
    }
}
