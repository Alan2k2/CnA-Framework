<?php

declare(strict_types=1);

namespace CnA\Core\Facades;

use CnA\Database\ConnectionManager;
use CnA\QueryBuilder\QueryBuilder;

class DB extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return ConnectionManager::class;
    }

    public static function table(string $table, ?string $connection = null): QueryBuilder
    {
        /** @var ConnectionManager $manager */
        $manager = static::getFacadeRoot();
        return (new QueryBuilder($manager->connection($connection)))->from($table);
    }

    public static function select(string $sql, array $bindings = []): array
    {
        return static::getFacadeRoot()->connection()->select($sql, $bindings);
    }

    public static function transaction(callable $callback): mixed
    {
        $conn = static::getFacadeRoot()->connection();
        $conn->beginTransaction();
        try {
            $result = $callback($conn);
            $conn->commit();
            return $result;
        } catch (\Throwable $e) {
            $conn->rollBack();
            throw $e;
        }
    }
}
