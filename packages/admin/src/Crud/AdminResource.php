<?php

declare(strict_types=1);

namespace CnA\Admin\Crud;

/**
 * Django-style ModelAdmin configuration for any database table or ORM Model.
 */
class AdminResource
{
    public const DEFAULT_HIDDEN = ['password', 'api_token', 'remember_token', 'secret', 'two_factor_secret'];

    /**
     * @param string $table Database table name
     * @param string $label Human-readable model label
     * @param string $primaryKey Primary key column name
     * @param array<string> $columns All column names (auto-discovered if empty)
     * @param array<string> $searchable Columns enabled for search
     * @param array<string> $hidden Sensitive columns stripped from API output
     * @param array<string> $readonly Columns that cannot be modified via Admin CRUD
     */
    public function __construct(
        public readonly string $table,
        public readonly string $label,
        public readonly string $primaryKey = 'id',
        public array $columns = [],
        public array $searchable = [],
        public array $hidden = self::DEFAULT_HIDDEN,
        public array $readonly = ['id', 'created_at', 'updated_at'],
        public int $perPage = 20
    ) {
    }

    public function visibleColumns(): array
    {
        return array_values(array_diff($this->columns, $this->hidden));
    }

    public function editableColumns(): array
    {
        return array_values(array_diff($this->columns, $this->readonly));
    }

    public function toSchema(): array
    {
        return [
            'table' => $this->table,
            'label' => $this->label,
            'primary_key' => $this->primaryKey,
            'columns' => $this->visibleColumns(),
            'editable_columns' => $this->editableColumns(),
            'searchable_columns' => $this->searchable,
            'readonly_columns' => $this->readonly,
            'per_page' => $this->perPage,
        ];
    }
}
