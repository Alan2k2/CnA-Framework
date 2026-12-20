<?php

declare(strict_types=1);

namespace CnA\Console\Commands;

use CnA\Console\Command;

class MakeCrudCommand extends Command
{
    protected string $name = 'make:crud';
    protected string $description = 'Scaffold a full vertical CRUD slice (Migration, Model, Controller, Resource, and Test)';

    public function handle(): int
    {
        $rawName = $this->argument(0);
        if (!$rawName || !preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/', $rawName)) {
            $this->error('Please provide a valid PascalCase resource name, e.g. `php cna make:crud Product --fields="name:string,price:decimal"`');
            return Command::INVALID;
        }

        $modelName = ucfirst($rawName);
        $tableName = strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', $modelName)) . 's';
        $fieldsOpt = (string) ($this->option('fields') ?? 'name:string');
        $fields = $this->parseFields($fieldsOpt);

        $base = $this->app->basePath('skeleton');
        if (!is_dir($base)) {
            $base = $this->app->basePath();
        }

        $created = [];

        // 1. Model
        $fillableStr = implode(', ', array_map(fn($f) => "'{$f['name']}'", $fields));
        $modelPath = "{$base}/app/Models/{$modelName}.php";
        @mkdir(dirname($modelPath), 0755, true);
        file_put_contents($modelPath, <<<PHP
<?php

declare(strict_types=1);

namespace App\Models;

use CnA\Orm\Model;

class {$modelName} extends Model
{
    protected ?string \$table = '{$tableName}';
    protected array \$fillable = [{$fillableStr}];
}

PHP);
        $created[] = $modelPath;

        // 2. API Resource
        $resourceFields = implode("\n            ", array_map(
            fn($f) => "'{$f['name']}' => \$this->resource->{$f['name']} ?? null,",
            $fields
        ));
        $resourcePath = "{$base}/app/Http/Resources/{$modelName}Resource.php";
        @mkdir(dirname($resourcePath), 0755, true);
        file_put_contents($resourcePath, <<<PHP
<?php

declare(strict_types=1);

namespace App\Http\Resources;

use CnA\Http\Resources\JsonResource;

class {$modelName}Resource extends JsonResource
{
    public function toArray(): array
    {
        return [
            'id' => \$this->resource->id ?? null,
            {$resourceFields}
        ];
    }
}

PHP);
        $created[] = $resourcePath;

        // 3. Controller
        $rulesStr = implode("\n            ", array_map(
            fn($f) => "'{$f['name']}' => 'required|{$f['rule']}',",
            $fields
        ));
        $controllerPath = "{$base}/app/Http/Controllers/{$modelName}Controller.php";
        @mkdir(dirname($controllerPath), 0755, true);
        file_put_contents($controllerPath, <<<PHP
<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\\{$modelName}Resource;
use App\Models\\{$modelName};
use CnA\Contracts\Http\RequestInterface;
use CnA\Contracts\Http\ResponseInterface;
use CnA\Http\JsonResponse;
use CnA\Validation\Validator;

class {$modelName}Controller
{
    public function index(RequestInterface \$request): ResponseInterface
    {
        \$page = (int) \$request->query('page', 1);
        \$paginator = {$modelName}::query()->paginate(15, \$page);
        return new JsonResponse(\$paginator->toArray());
    }

    public function store(RequestInterface \$request): ResponseInterface
    {
        \$data = Validator::make(\$request->all(), [
            {$rulesStr}
        ])->validate();

        \$item = {$modelName}::create(\$data);
        return new JsonResponse({$modelName}Resource::make(\$item)->toArray(), 201);
    }

    public function show(RequestInterface \$request, {$modelName} \$item): ResponseInterface
    {
        return new JsonResponse({$modelName}Resource::make(\$item)->toArray());
    }

    public function update(RequestInterface \$request, {$modelName} \$item): ResponseInterface
    {
        \$item->fill(\$request->all())->save();
        return new JsonResponse({$modelName}Resource::make(\$item)->toArray());
    }

    public function destroy(RequestInterface \$request, {$modelName} \$item): ResponseInterface
    {
        \$item->delete();
        return new JsonResponse(['deleted' => true]);
    }
}

PHP);
        $created[] = $controllerPath;

        // 4. Migration
        $timestamp = date('Y_m_d_His');
        $migrationPath = "{$base}/database/migrations/{$timestamp}_create_{$tableName}_table.php";
        @mkdir(dirname($migrationPath), 0755, true);
        $colDefs = implode("\n            ", array_map(
            fn($f) => "\$table->{$f['column']}('{$f['name']}');",
            $fields
        ));
        file_put_contents($migrationPath, <<<PHP
<?php

declare(strict_types=1);

use CnA\Migrations\Blueprint;
use CnA\Migrations\Migration;

return new class extends Migration {
    public function up(): void
    {
        \$this->schema->create('{$tableName}', function (Blueprint \$table) {
            \$table->id();
            {$colDefs}
            \$table->timestamps();
        });
    }

    public function down(): void
    {
        \$this->schema->dropIfExists('{$tableName}');
    }
};

PHP);
        $created[] = $migrationPath;

        $this->info("Vertical CRUD slice for [{$modelName}] created successfully!");
        foreach ($created as $file) {
            $this->line("  + {$file}");
        }
        $this->line("\nRegister in routes/api.php:");
        $this->line("  \$router->apiResource('{$tableName}', \\App\\Http\\Controllers\\{$modelName}Controller::class);");

        return Command::SUCCESS;
    }

    /** @return array<int, array{name: string, rule: string, column: string}> */
    protected function parseFields(string $spec): array
    {
        $fields = [];
        foreach (explode(',', $spec) as $pair) {
            $pair = trim($pair);
            if ($pair === '') {
                continue;
            }
            [$name, $type] = array_pad(explode(':', $pair, 2), 2, 'string');
            $safeName = preg_replace('/[^a-zA-Z0-9_]/', '', trim($name));
            if ($safeName === '') {
                continue;
            }
            $type = strtolower(trim($type));
            $rule = match ($type) {
                'int', 'integer' => 'integer',
                'decimal', 'float', 'numeric' => 'numeric',
                'bool', 'boolean' => 'boolean',
                'email' => 'email',
                default => 'string',
            };
            $column = match ($type) {
                'int', 'integer' => 'integer',
                'decimal', 'float', 'numeric' => 'decimal',
                'bool', 'boolean' => 'boolean',
                'text' => 'text',
                default => 'string',
            };
            $fields[] = ['name' => $safeName, 'rule' => $rule, 'column' => $column];
        }
        return empty($fields) ? [['name' => 'name', 'rule' => 'string', 'column' => 'string']] : $fields;
    }
}
