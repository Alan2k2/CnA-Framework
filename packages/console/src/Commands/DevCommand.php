<?php

declare(strict_types=1);

namespace CnA\Console\Commands;

use CnA\Console\Command;

class DevCommand extends Command
{
    protected string $name = 'dev';
    protected string $description = 'Start the unified development environment (PHP server + Vite HMR concurrently)';

    public function handle(): int
    {
        $host = (string) ($this->option('host') ?? '127.0.0.1');
        $port = (string) ($this->option('port') ?? '8000');
        $noVite = (bool) $this->option('no-vite');

        $this->info("Starting CnA Framework v{$this->app->version()} Unified Dev Environment...\n");
        $this->line("  \033[36m[PHP]\033[0m  http://{$host}:{$port}");
        if (!$noVite && file_exists($this->app->basePath('package.json'))) {
            $this->line("  \033[35m[VITE]\033[0m http://127.0.0.1:5173 (HMR)");
        }
        $this->line("  Press Ctrl+C to stop all services.\n");

        $processes = [];
        $pipesMap = [];

        $serverScript = $this->app->basePath('server.php');
        $docRoot = $this->app->publicPath();
        $phpCmd = sprintf(
            '%s -S %s:%s -t %s %s',
            escapeshellarg(PHP_BINARY),
            escapeshellarg($host),
            escapeshellarg($port),
            escapeshellarg($docRoot),
            file_exists($serverScript) ? escapeshellarg($serverScript) : ''
        );

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $phpProc = @proc_open($phpCmd, $descriptors, $phpPipes, $this->app->basePath());
        if (is_resource($phpProc)) {
            stream_set_blocking($phpPipes[1], false);
            stream_set_blocking($phpPipes[2], false);
            $processes['PHP'] = $phpProc;
            $pipesMap['PHP'] = $phpPipes;
        }

        if (!$noVite && file_exists($this->app->basePath('package.json'))) {
            $npmCmd = PHP_OS_FAMILY === 'Windows' ? 'npm.cmd run dev' : 'npm run dev';
            $viteProc = @proc_open($npmCmd, $descriptors, $vitePipes, $this->app->basePath());
            if (is_resource($viteProc)) {
                stream_set_blocking($vitePipes[1], false);
                stream_set_blocking($vitePipes[2], false);
                $processes['VITE'] = $viteProc;
                $pipesMap['VITE'] = $vitePipes;
            }
        }

        if (empty($processes)) {
            $this->error('Failed to launch development server processes.');
            return Command::FAILURE;
        }

        $colors = ['PHP' => "\033[36m", 'VITE' => "\033[35m"];

        while (!empty($processes)) {
            foreach ($processes as $label => $proc) {
                $status = proc_get_status($proc);
                foreach ([1, 2] as $fd) {
                    $out = stream_get_contents($pipesMap[$label][$fd]);
                    if (is_string($out) && $out !== '') {
                        foreach (explode("\n", trim($out)) as $line) {
                            $color = $colors[$label] ?? "\033[37m";
                            $this->line("{$color}[{$label}]\033[0m {$line}");
                        }
                    }
                }
                if (!$status['running']) {
                    foreach ($pipesMap[$label] as $pipe) {
                        @fclose($pipe);
                    }
                    proc_close($proc);
                    unset($processes[$label], $pipesMap[$label]);
                }
            }
            usleep(100000);
        }

        return Command::SUCCESS;
    }
}
