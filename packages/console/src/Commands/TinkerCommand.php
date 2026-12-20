<?php

declare(strict_types=1);

namespace CnA\Console\Commands;

use CnA\Console\Command;

class TinkerCommand extends Command
{
    protected string $name = 'tinker';
    protected string $description = 'Launch an interactive PHP REPL booted with the CnA Framework container';

    public function handle(): int
    {
        $execute = $this->option('execute');
        if (is_string($execute) && $execute !== '') {
            return $this->evaluateStatement($execute) ? Command::SUCCESS : Command::FAILURE;
        }

        $this->info("CnA Framework v{$this->app->version()} Interactive Tinker Shell");
        $this->line("Type PHP expressions (without leading <?php). Type 'exit' or 'quit' to leave.\n");

        $stdin = fopen('php://stdin', 'r');
        if ($stdin === false) {
            $this->error('Unable to open STDIN for interactive session.');
            return Command::FAILURE;
        }

        while (true) {
            echo "\033[36mcna>\033[0m ";
            $line = fgets($stdin);
            if ($line === false) {
                break;
            }
            $line = trim($line);
            if ($line === '' || $line === ';') {
                continue;
            }
            if (in_array(strtolower($line), ['exit', 'quit', 'q'], true)) {
                break;
            }
            $this->evaluateStatement($line);
        }

        fclose($stdin);
        $this->line("\nBye!");
        return Command::SUCCESS;
    }

    public function evaluateStatement(string $code): bool
    {
        $app = $this->app;
        $trimmed = rtrim(trim($code), ';');
        $isAssignmentOrStatement = preg_match('/^(echo|print|if|for|foreach|while|try|return|use|class|function)\b/i', $trimmed) === 1
            || str_contains($trimmed, ';');

        $evalCode = $isAssignmentOrStatement ? "{$trimmed};" : "return {$trimmed};";

        try {
            $result = eval($evalCode);
            if (!$isAssignmentOrStatement) {
                $this->line("\033[32m=>\033[0m " . var_export($result, true));
            }
            return true;
        } catch (\Throwable $e) {
            $this->error(get_class($e) . ': ' . $e->getMessage());
            return false;
        }
    }
}
