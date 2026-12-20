<?php

declare(strict_types=1);

namespace CnA\Validation;

use CnA\Contracts\Exceptions\ValidationException;
use CnA\Database\ConnectionManager;
use CnA\Http\UploadedFile;

class Validator
{
    protected array $errors = [];

    public function __construct(
        protected array $data = [],
        protected array $rules = [],
        protected array $customMessages = []
    ) {
    }

    public static function make(array $data, array $rules, array $messages = []): static
    {
        return new static($data, $rules, $messages);
    }

    public function validate(): array
    {
        if ($this->fails()) {
            throw new ValidationException($this->errors());
        }
        return $this->validated();
    }

    public function passes(): bool
    {
        $this->errors = [];

        foreach ($this->rules as $fieldPattern => $fieldRules) {
            $rulesList = is_string($fieldRules) ? explode('|', $fieldRules) : (array) $fieldRules;

            if (str_contains($fieldPattern, '*')) {
                foreach ($this->expandWildcardFields($fieldPattern) as $concreteField => $value) {
                    $this->validateField($concreteField, $value, $rulesList, true);
                }
                continue;
            }

            $exists = $this->hasNestedKey($this->data, $fieldPattern);
            $value = $this->getNestedValue($this->data, $fieldPattern);
            $this->validateField($fieldPattern, $value, $rulesList, $exists);
        }

        return empty($this->errors);
    }

    public function fails(): bool
    {
        return !$this->passes();
    }

    public function errors(): array
    {
        return $this->errors;
    }

    public function validated(): array
    {
        $validated = [];
        foreach (array_keys($this->rules) as $field) {
            if (str_contains($field, '*')) {
                $root = explode('.', $field)[0];
                if (array_key_exists($root, $this->data)) {
                    $validated[$root] = $this->data[$root];
                }
                continue;
            }
            if ($this->hasNestedKey($this->data, $field)) {
                $this->setNestedValue($validated, $field, $this->getNestedValue($this->data, $field));
            }
        }
        return $validated;
    }

    protected function validateField(string $field, mixed $value, array $rulesList, bool $keyExists): void
    {
        $isSometimes = in_array('sometimes', $rulesList, true);
        if ($isSometimes && !$keyExists) {
            return;
        }

        $isNullable = in_array('nullable', $rulesList, true);

        foreach ($rulesList as $ruleItem) {
            if ($ruleItem instanceof \Closure) {
                $ruleItem($field, $value, function (string $msg) use ($field): void {
                    $this->errors[$field][] = $msg;
                });
                continue;
            }

            $ruleStr = (string) $ruleItem;
            [$rule, $param] = array_pad(explode(':', $ruleStr, 2), 2, null);

            if ($rule === 'nullable' || $rule === 'sometimes') {
                continue;
            }

            if ($rule === 'required') {
                if ($value === null || $value === '' || (is_array($value) && empty($value))) {
                    $this->addError($field, $rule, "The {$field} field is required.");
                    return;
                }
                continue;
            }

            if ($value === null || ($value === '' && !$isNullable)) {
                continue;
            }
            if ($isNullable && $value === null) {
                continue;
            }

            $this->validateRule($field, $rule, $param, $value);
        }
    }

    protected function validateRule(string $field, string $rule, ?string $param, mixed $value): void
    {
        match ($rule) {
            'string' => is_string($value) ?: $this->addError($field, $rule, "The {$field} field must be a string."),
            'integer', 'int' => (filter_var($value, FILTER_VALIDATE_INT) !== false) ?: $this->addError($field, $rule, "The {$field} field must be an integer."),
            'numeric' => is_numeric($value) ?: $this->addError($field, $rule, "The {$field} field must be a number."),
            'boolean', 'bool' => (is_bool($value) || in_array($value, [0, 1, '0', '1', true, false], true)) ?: $this->addError($field, $rule, "The {$field} field must be true or false."),
            'email' => (filter_var($value, FILTER_VALIDATE_EMAIL) !== false) ?: $this->addError($field, $rule, "The {$field} field must be a valid email address."),
            'url' => (filter_var($value, FILTER_VALIDATE_URL) !== false) ?: $this->addError($field, $rule, "The {$field} field must be a valid URL."),
            'uuid' => (is_string($value) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $value) === 1) ?: $this->addError($field, $rule, "The {$field} field must be a valid UUID."),
            'alpha_dash' => (is_string($value) && preg_match('/^[a-zA-Z0-9_-]+$/', $value) === 1) ?: $this->addError($field, $rule, "The {$field} field may only contain letters, numbers, dashes, and underscores."),
            'json' => (is_string($value) && json_validate($value)) ?: $this->addError($field, $rule, "The {$field} field must be a valid JSON string."),
            'date' => (is_string($value) && strtotime($value) !== false) ?: $this->addError($field, $rule, "The {$field} field is not a valid date."),
            'date_format' => $this->validateDateFormat($field, (string) $param, $value),
            'regex' => (is_string($value) && $param !== null && @preg_match($param, $value) === 1) ?: $this->addError($field, $rule, "The {$field} field format is invalid."),
            'min' => $this->validateMin($field, $param, $value),
            'max' => $this->validateMax($field, $param, $value),
            'between' => $this->validateBetween($field, $param, $value),
            'in' => $this->validateIn($field, $param, $value),
            'not_in' => $this->validateNotIn($field, $param, $value),
            'confirmed' => $this->validateConfirmed($field, $value),
            'array' => is_array($value) ?: $this->addError($field, $rule, "The {$field} field must be an array."),
            'unique' => $this->validateDatabasePresence($field, $param, $value, true),
            'exists' => $this->validateDatabasePresence($field, $param, $value, false),
            'file' => ($value instanceof UploadedFile && $value->isValid()) ?: $this->addError($field, $rule, "The {$field} field must be a valid uploaded file."),
            'mimes' => $this->validateMimes($field, $param, $value),
            'max_kb' => $this->validateMaxKb($field, $param, $value),
            default => null,
        };
    }

    protected function validateDateFormat(string $field, string $format, mixed $value): void
    {
        if (!is_string($value)) {
            $this->addError($field, 'date_format', "The {$field} field does not match the format {$format}.");
            return;
        }
        $dt = \DateTimeImmutable::createFromFormat($format, $value);
        if ($dt === false || $dt->format($format) !== $value) {
            $this->addError($field, 'date_format', "The {$field} field does not match the format {$format}.");
        }
    }

    protected function validateMin(string $field, ?string $param, mixed $value): void
    {
        $min = (float) $param;
        if (is_numeric($value) && $value < $min) {
            $this->addError($field, 'min', "The {$field} field must be at least {$param}.");
        } elseif (is_string($value) && mb_strlen($value) < (int) $param) {
            $this->addError($field, 'min', "The {$field} field must be at least {$param} characters.");
        } elseif (is_array($value) && count($value) < (int) $param) {
            $this->addError($field, 'min', "The {$field} field must have at least {$param} items.");
        }
    }

    protected function validateMax(string $field, ?string $param, mixed $value): void
    {
        $max = (float) $param;
        if (is_numeric($value) && $value > $max) {
            $this->addError($field, 'max', "The {$field} field must not exceed {$param}.");
        } elseif (is_string($value) && mb_strlen($value) > (int) $param) {
            $this->addError($field, 'max', "The {$field} field must not exceed {$param} characters.");
        } elseif (is_array($value) && count($value) > (int) $param) {
            $this->addError($field, 'max', "The {$field} field must not have more than {$param} items.");
        }
    }

    protected function validateBetween(string $field, ?string $param, mixed $value): void
    {
        [$minStr, $maxStr] = array_pad(explode(',', (string) $param, 2), 2, '0');
        $min = (float) $minStr;
        $max = (float) $maxStr;

        if (is_numeric($value)) {
            if ($value < $min || $value > $max) {
                $this->addError($field, 'between', "The {$field} field must be between {$minStr} and {$maxStr}.");
            }
        } elseif (is_string($value)) {
            $len = mb_strlen($value);
            if ($len < (int) $min || $len > (int) $max) {
                $this->addError($field, 'between', "The {$field} field must be between {$minStr} and {$maxStr} characters.");
            }
        }
    }

    protected function validateIn(string $field, ?string $param, mixed $value): void
    {
        $options = explode(',', (string) $param);
        if (!in_array((string) $value, $options, true)) {
            $this->addError($field, 'in', "The selected {$field} is invalid.");
        }
    }

    protected function validateNotIn(string $field, ?string $param, mixed $value): void
    {
        $options = explode(',', (string) $param);
        if (in_array((string) $value, $options, true)) {
            $this->addError($field, 'not_in', "The selected {$field} is not allowed.");
        }
    }

    protected function validateConfirmed(string $field, mixed $value): void
    {
        $confirmation = $this->data["{$field}_confirmation"] ?? null;
        if ($value !== $confirmation) {
            $this->addError($field, 'confirmed', "The {$field} confirmation does not match.");
        }
    }

    protected function validateDatabasePresence(string $field, ?string $param, mixed $value, bool $mustBeUnique): void
    {
        $parts = explode(',', (string) $param);
        $table = preg_replace('/[^a-zA-Z0-9_]/', '', $parts[0] ?? '');
        $column = preg_replace('/[^a-zA-Z0-9_]/', '', $parts[1] ?? $field);
        $exceptId = $parts[2] ?? null;

        if ($table === '' || $column === '' || !function_exists('app') || !app()->has(ConnectionManager::class)) {
            return;
        }

        /** @var ConnectionManager $manager */
        $manager = app(ConnectionManager::class);
        $conn = $manager->connection();

        $sql = "SELECT COUNT(*) as aggregate FROM {$table} WHERE {$column} = ?";
        $bindings = [$value];
        if ($mustBeUnique && $exceptId !== null && $exceptId !== '') {
            $sql .= ' AND id != ?';
            $bindings[] = $exceptId;
        }

        $row = $conn->selectOne($sql, $bindings);
        $count = (int) ($row['aggregate'] ?? 0);

        if ($mustBeUnique && $count > 0) {
            $this->addError($field, 'unique', "The {$field} has already been taken.");
        } elseif (!$mustBeUnique && $count === 0) {
            $this->addError($field, 'exists', "The selected {$field} does not exist.");
        }
    }

    protected function validateMimes(string $field, ?string $param, mixed $value): void
    {
        if (!$value instanceof UploadedFile) {
            $this->addError($field, 'mimes', "The {$field} must be a file of type: {$param}.");
            return;
        }
        $allowed = array_map('strtolower', array_map('trim', explode(',', (string) $param)));
        if (!in_array($value->extension(), $allowed, true)) {
            $this->addError($field, 'mimes', "The {$field} must be a file of type: {$param}.");
        }
    }

    protected function validateMaxKb(string $field, ?string $param, mixed $value): void
    {
        if (!$value instanceof UploadedFile) {
            return;
        }
        $maxBytes = (int) $param * 1024;
        if ($value->size() > $maxBytes) {
            $this->addError($field, 'max_kb', "The {$field} must not be larger than {$param} kilobytes.");
        }
    }

    protected function expandWildcardFields(string $pattern): array
    {
        $segments = explode('.', $pattern);
        $results = ['' => $this->data];

        foreach ($segments as $segment) {
            $next = [];
            foreach ($results as $prefix => $current) {
                if (!is_array($current)) {
                    continue;
                }
                if ($segment === '*') {
                    foreach ($current as $idx => $item) {
                        $key = $prefix === '' ? (string) $idx : "{$prefix}.{$idx}";
                        $next[$key] = $item;
                    }
                } else {
                    $key = $prefix === '' ? $segment : "{$prefix}.{$segment}";
                    $next[$key] = $current[$segment] ?? null;
                }
            }
            $results = $next;
        }

        return $results;
    }

    protected function hasNestedKey(array $array, string $key): bool
    {
        $current = $array;
        foreach (explode('.', $key) as $segment) {
            if (!is_array($current) || !array_key_exists($segment, $current)) {
                return false;
            }
            $current = $current[$segment];
        }
        return true;
    }

    protected function getNestedValue(array $array, string $key): mixed
    {
        $current = $array;
        foreach (explode('.', $key) as $segment) {
            if (!is_array($current) || !array_key_exists($segment, $current)) {
                return null;
            }
            $current = $current[$segment];
        }
        return $current;
    }

    protected function setNestedValue(array &$array, string $key, mixed $value): void
    {
        $segments = explode('.', $key);
        $current = &$array;
        foreach ($segments as $segment) {
            if (!isset($current[$segment]) || !is_array($current[$segment])) {
                $current[$segment] = [];
            }
            $current = &$current[$segment];
        }
        $current = $value;
    }

    protected function addError(string $field, string $rule, string $defaultMessage): void
    {
        $key = "{$field}.{$rule}";
        $message = $this->customMessages[$key] ?? $this->customMessages[$field] ?? $defaultMessage;
        $this->errors[$field][] = $message;
    }
}
