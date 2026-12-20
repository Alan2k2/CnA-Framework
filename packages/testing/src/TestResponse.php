<?php

declare(strict_types=1);

namespace CnA\Testing;

use CnA\Contracts\Http\ResponseInterface;

class TestResponse
{
    public function __construct(public readonly ResponseInterface $response)
    {
    }

    public function status(): int
    {
        return $this->response->getStatusCode();
    }

    public function body(): string
    {
        return $this->response->getBody();
    }

    public function json(?string $key = null): mixed
    {
        $data = json_decode($this->body(), true);
        if ($key === null) {
            return $data;
        }

        foreach (explode('.', $key) as $segment) {
            if (is_array($data) && array_key_exists($segment, $data)) {
                $data = $data[$segment];
            } else {
                return null;
            }
        }

        return $data;
    }

    public function assertStatus(int $expected): static
    {
        $actual = $this->status();
        if ($actual !== $expected) {
            throw new \RuntimeException("Expected HTTP status {$expected}, but received {$actual}. Response: {$this->body()}");
        }
        return $this;
    }

    public function assertOk(): static
    {
        return $this->assertStatus(200);
    }

    public function assertCreated(): static
    {
        return $this->assertStatus(201);
    }

    public function assertNotFound(): static
    {
        return $this->assertStatus(404);
    }

    public function assertForbidden(): static
    {
        return $this->assertStatus(403);
    }

    public function assertUnauthorized(): static
    {
        return $this->assertStatus(401);
    }

    public function assertUnprocessable(): static
    {
        return $this->assertStatus(422);
    }

    public function assertJson(array $expected): static
    {
        $actual = $this->json();
        if (!is_array($actual)) {
            throw new \RuntimeException("Response is not valid JSON: {$this->body()}");
        }

        foreach ($expected as $k => $v) {
            if (!array_key_exists($k, $actual) || $actual[$k] !== $v) {
                $actualStr = json_encode($actual);
                $expectedStr = json_encode($expected);
                throw new \RuntimeException("JSON subset check failed. Expected: {$expectedStr}, Actual: {$actualStr}");
            }
        }

        return $this;
    }

    public function assertSee(string $value): static
    {
        if (!str_contains($this->body(), $value)) {
            throw new \RuntimeException("Response body does not contain expected substring [{$value}].");
        }
        return $this;
    }

    public function assertJsonPath(string $path, mixed $expected): static
    {
        $actual = $this->json($path);
        if ($actual !== $expected) {
            throw new \RuntimeException("JSON path [{$path}] mismatch. Expected: " . var_export($expected, true) . ", Actual: " . var_export($actual, true));
        }
        return $this;
    }

    public function assertJsonStructure(array $structure, ?array $data = null): static
    {
        $data ??= $this->json();
        if (!is_array($data)) {
            throw new \RuntimeException("Response is not valid JSON for structure assertion.");
        }

        foreach ($structure as $key => $value) {
            if (is_array($value)) {
                if (!array_key_exists($key, $data) || !is_array($data[$key])) {
                    throw new \RuntimeException("JSON structure missing nested key [{$key}].");
                }
                $this->assertJsonStructure($value, $data[$key]);
            } else {
                if (!array_key_exists($value, $data)) {
                    throw new \RuntimeException("JSON structure missing key [{$value}].");
                }
            }
        }
        return $this;
    }

    public function assertValidationErrors(array $fields): static
    {
        $this->assertUnprocessable();
        $errors = $this->json('errors');
        if (!is_array($errors)) {
            throw new \RuntimeException("Response does not contain validation 'errors' object.");
        }
        foreach ($fields as $field) {
            if (!array_key_exists($field, $errors)) {
                throw new \RuntimeException("Expected validation error for field [{$field}], got: " . json_encode(array_keys($errors)));
            }
        }
        return $this;
    }

    public function assertRedirect(?string $uri = null): static
    {
        $status = $this->status();
        if ($status < 300 || $status >= 400) {
            throw new \RuntimeException("Expected redirect status (3xx), received {$status}.");
        }
        if ($uri !== null) {
            $location = $this->response->getHeaderLine('Location');
            if ($location !== $uri) {
                throw new \RuntimeException("Expected redirect to [{$uri}], got [{$location}].");
            }
        }
        return $this;
    }

    public function assertHeader(string $name, ?string $expected = null): static
    {
        $actual = $this->response->getHeaderLine($name);
        if ($actual === '') {
            throw new \RuntimeException("Expected response header [{$name}] is missing.");
        }
        if ($expected !== null && $actual !== $expected) {
            throw new \RuntimeException("Header [{$name}] mismatch. Expected [{$expected}], got [{$actual}].");
        }
        return $this;
    }
}

