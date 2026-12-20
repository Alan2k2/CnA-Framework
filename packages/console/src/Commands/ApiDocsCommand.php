<?php

declare(strict_types=1);

namespace CnA\Console\Commands;

use CnA\Console\Command;
use CnA\Contracts\Routing\RouterInterface;
use CnA\Http\OpenApi\OpenApiGenerator;

class ApiDocsCommand extends Command
{
    protected string $name = 'api:docs';
    protected string $description = 'Generate an OpenAPI 3.1.0 specification JSON file from registered routes';

    public function handle(): int
    {
        if (!$this->app->has(RouterInterface::class)) {
            $this->error('Router is not registered.');
            return Command::FAILURE;
        }

        $router = $this->app->make(RouterInterface::class);
        $title = (string) ($this->option('title') ?? 'CnA Framework API');
        $output = (string) ($this->option('output') ?? $this->app->publicPath('openapi.json'));

        $generator = new OpenApiGenerator($router, $title, $this->app->version());
        $spec = $generator->generate();

        @mkdir(dirname($output), 0755, true);
        file_put_contents($output, json_encode($spec, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL);

        $this->info('OpenAPI 3.1.0 specification generated successfully!');
        $this->line('Paths indexed: ' . count($spec['paths']));
        $this->line("Output: {$output}");

        return Command::SUCCESS;
    }
}
