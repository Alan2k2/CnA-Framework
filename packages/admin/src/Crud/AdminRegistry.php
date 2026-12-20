<?php

declare(strict_types=1);

namespace CnA\Admin\Crud;

use CnA\Contracts\Core\ApplicationInterface;
use CnA\Contracts\Database\ConnectionInterface;
use CnA\Database\ConnectionManager;

/**
 * Django-style `admin.site` Registry with automatic database schema introspection and safe parameterized CRUD.
 */
class AdminRegistry
{
    /** @var array<string, AdminResource> */
    protected array $resources = [];

    protected bool $discovered = false;

    public function __construct(protected ApplicationInterface $app)
    {
    }

    public function register(string $slug, AdminResource $resource): static
    {
        $this->resources[$this->sanitizeIdentifier($slug)] = $resource;
        return $this;
    }

    /** @return array<string, AdminResource> */
    public function all(): array
    {
        $this->discoverTablesIfNeeded();
        return $this->resources;
    }

    public function get(string $slug): ?AdminResource
    {
        $this->discoverTablesIfNeeded();
        return $this->resources[$this->sanitizeIdentifier($slug)] ?? null;
    }

    /**
     * List all registered & discovered models with live row counts.
     */
    public function summary(): array
    {
        $conn = $this->connection();
        $out = [];
        foreach ($this->all() as $slug => $res) {
            $count = 0;
            if ($conn !== null) {
                try {
                    $row = $conn->selectOne("SELECT COUNT(*) as cnt FROM {$res->table}");
                    $count = (int) ($row['cnt'] ?? 0);
                } catch (\Throwable) {
                }
            }
            $out[] = array_merge($res->toSchema(), [
                'slug' => $slug,
                'count' => $count,
            ]);
        }
        return $out;
    }

    public function listRecords(string $slug, string $search = '', int $page = 1, ?int $perPage = null): array
    {
        $res = $this->requireResource($slug);
        $conn = $this->requireConnection();

        $perPage = max(1, min(100, $perPage ?? $res->perPage));
        $page = max(1, $page);
        $offset = ($page - 1) * $perPage;

        $whereSql = '';
        $bindings = [];

        if ($search !== '' && !empty($res->searchable)) {
            $clauses = [];
            foreach ($res->searchable as $col) {
                $safeCol = $this->sanitizeIdentifier($col);
                $clauses[] = "CAST({$safeCol} AS TEXT) LIKE ?";
                $bindings[] = "%{$search}%";
            }
            $whereSql = ' WHERE ' . implode(' OR ', $clauses);
        }

        $totalRow = $conn->selectOne("SELECT COUNT(*) as cnt FROM {$res->table}{$whereSql}", $bindings);
        $total = (int) ($totalRow['cnt'] ?? 0);

        $rows = $conn->select(
            "SELECT * FROM {$res->table}{$whereSql} ORDER BY {$res->primaryKey} DESC LIMIT {$perPage} OFFSET {$offset}",
            $bindings
        );

        // Strip sensitive/hidden fields from every returned row
        $sanitizedRows = array_map(function (array $row) use ($res): array {
            foreach ($res->hidden as $hiddenCol) {
                unset($row[$hiddenCol]);
            }
            return $row;
        }, $rows);

        return [
            'model' => $res->toSchema(),
            'data' => $sanitizedRows,
            'meta' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => max(1, (int) ceil($total / $perPage)),
            ],
        ];
    }

    public function createRecord(string $slug, array $payload): array
    {
        $res = $this->requireResource($slug);
        $conn = $this->requireConnection();

        $allowed = $res->editableColumns();
        $data = [];
        foreach ($allowed as $col) {
            if (array_key_exists($col, $payload)) {
                $val = $payload[$col];
                if ($col === 'password' && is_string($val) && $val !== '') {
                    $val = password_hash($val, PASSWORD_DEFAULT);
                }
                $data[$col] = $val;
            }
        }

        if (empty($data)) {
            throw new \InvalidArgumentException('No valid editable fields provided.');
        }

        $cols = array_keys($data);
        $placeholders = implode(', ', array_fill(0, count($cols), '?'));
        $colSql = implode(', ', $cols);

        $conn->insert("INSERT INTO {$res->table} ({$colSql}) VALUES ({$placeholders})", array_values($data));
        $id = $conn->lastInsertId();

        return ['created' => true, 'id' => $id, 'table' => $res->table];
    }

    public function updateRecord(string $slug, int|string $id, array $payload): array
    {
        $res = $this->requireResource($slug);
        $conn = $this->requireConnection();

        $allowed = $res->editableColumns();
        $sets = [];
        $bindings = [];

        foreach ($allowed as $col) {
            if (array_key_exists($col, $payload)) {
                $val = $payload[$col];
                if ($col === 'password' && is_string($val)) {
                    if ($val === '') {
                        continue; // Never overwrite password with blank
                    }
                    $val = password_hash($val, PASSWORD_DEFAULT);
                }
                $sets[] = "{$col} = ?";
                $bindings[] = $val;
            }
        }

        if (empty($sets)) {
            throw new \InvalidArgumentException('No valid editable fields provided for update.');
        }

        $bindings[] = $id;
        $affected = $conn->update(
            "UPDATE {$res->table} SET " . implode(', ', $sets) . " WHERE {$res->primaryKey} = ?",
            $bindings
        );

        return ['updated' => $affected > 0, 'affected' => $affected, 'id' => $id];
    }

    public function deleteRecord(string $slug, int|string $id): array
    {
        $res = $this->requireResource($slug);
        $conn = $this->requireConnection();

        $affected = $conn->delete("DELETE FROM {$res->table} WHERE {$res->primaryKey} = ?", [$id]);
        return ['deleted' => $affected > 0, 'affected' => $affected, 'id' => $id];
    }

    protected function discoverTablesIfNeeded(): void
    {
        if ($this->discovered) {
            return;
        }
        $this->discovered = true;

        $conn = $this->connection();
        if ($conn === null) {
            return;
        }

        try {
            $tables = $conn->select("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name");
            foreach ($tables as $t) {
                $tableName = $this->sanitizeIdentifier((string) ($t['name'] ?? ''));
                if ($tableName === '' || isset($this->resources[$tableName])) {
                    continue;
                }
                $colsInfo = $conn->select("PRAGMA table_info({$tableName})");
                $cols = [];
                $pk = 'id';
                foreach ($colsInfo as $c) {
                    $colName = $this->sanitizeIdentifier((string) ($c['name'] ?? ''));
                    if ($colName !== '') {
                        $cols[] = $colName;
                        if (!empty($c['pk'])) {
                            $pk = $colName;
                        }
                    }
                }
                $searchable = array_values(array_diff($cols, AdminResource::DEFAULT_HIDDEN));
                $label = ucwords(str_replace('_', ' ', $tableName));
                $this->resources[$tableName] = new AdminResource(
                    $tableName,
                    $label,
                    $pk,
                    $cols,
                    $searchable
                );
            }
        } catch (\Throwable) {
            // Non-SQLite or uninitialized DB; explicit registrations still work
        }
    }

    protected function requireResource(string $slug): AdminResource
    {
        $res = $this->get($slug);
        if ($res === null) {
            throw new \CnA\Contracts\Exceptions\NotFoundException("Admin model [{$slug}] not found.", 404);
        }
        return $res;
    }

    protected function connection(): ?ConnectionInterface
    {
        if (!$this->app->has(ConnectionManager::class)) {
            return null;
        }
        try {
            return $this->app->make(ConnectionManager::class)->connection();
        } catch (\Throwable) {
            return null;
        }
    }

    protected function requireConnection(): ConnectionInterface
    {
        $conn = $this->connection();
        if ($conn === null) {
            throw new \RuntimeException('Database connection is not configured.');
        }
        return $conn;
    }

    protected function sanitizeIdentifier(string $name): string
    {
        return preg_replace('/[^a-zA-Z0-9_]/', '', $name) ?? '';
    }
}
