<?php

declare(strict_types=1);

namespace CnA\Http;

use CnA\Contracts\Exceptions\SecurityException;

/**
 * Safe UploadedFile value object wrapping PHP $_FILES entries with MIME sniffing and traversal protection.
 */
class UploadedFile
{
    public function __construct(
        protected string $tmpName,
        protected string $originalName,
        protected string $clientMimeType = 'application/octet-stream',
        protected int $size = 0,
        protected int $error = UPLOAD_ERR_OK,
        protected bool $testMode = false
    ) {
    }

    public static function fromFilesEntry(array $entry): static
    {
        return new static(
            (string) ($entry['tmp_name'] ?? ''),
            (string) ($entry['name'] ?? ''),
            (string) ($entry['type'] ?? 'application/octet-stream'),
            (int) ($entry['size'] ?? 0),
            (int) ($entry['error'] ?? UPLOAD_ERR_NO_FILE)
        );
    }

    public function isValid(): bool
    {
        if ($this->error !== UPLOAD_ERR_OK || $this->tmpName === '' || !file_exists($this->tmpName)) {
            return false;
        }
        return $this->testMode || is_uploaded_file($this->tmpName);
    }

    public function getClientOriginalName(): string
    {
        return basename($this->originalName);
    }

    public function extension(): string
    {
        return strtolower(pathinfo($this->getClientOriginalName(), PATHINFO_EXTENSION));
    }

    public function mimeType(): string
    {
        if (file_exists($this->tmpName) && class_exists(\finfo::class)) {
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $detected = $finfo->file($this->tmpName);
            if (is_string($detected) && $detected !== '') {
                return $detected;
            }
        }
        return $this->clientMimeType;
    }

    public function size(): int
    {
        if ($this->size > 0) {
            return $this->size;
        }
        return file_exists($this->tmpName) ? (int) filesize($this->tmpName) : 0;
    }

    public function path(): string
    {
        return $this->tmpName;
    }

    public function hashName(?string $path = null): string
    {
        $ext = $this->extension();
        $hash = bin2hex(random_bytes(16)) . ($ext !== '' ? '.' . $ext : '');
        return $path !== null ? trim($path, '/\\') . '/' . $hash : $hash;
    }

    /**
     * Store the uploaded file safely under a target base directory with a randomized filename.
     */
    public function store(string $directory, ?string $baseRoot = null): string
    {
        return $this->storeAs($directory, $this->hashName(), $baseRoot);
    }

    /**
     * Store the uploaded file with an explicit filename, enforcing directory containment.
     */
    public function storeAs(string $directory, string $filename, ?string $baseRoot = null): string
    {
        if (!$this->isValid()) {
            throw new \RuntimeException('Cannot store an invalid or failed file upload.');
        }

        if (str_contains($directory, '..') || str_contains($filename, '..') || str_contains($filename, "\0")) {
            throw new SecurityException('Path traversal attempt detected in file upload destination.');
        }

        $safeFilename = basename($filename);
        $root = $baseRoot ?? (function_exists('app') && app()->has('app') ? app('app')->storagePath('app') : sys_get_temp_dir());
        $targetDir = rtrim($root, '/\\') . DIRECTORY_SEPARATOR . trim($directory, '/\\');

        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0755, true);
        }

        $destination = $targetDir . DIRECTORY_SEPARATOR . $safeFilename;

        if ($this->testMode) {
            if (!@copy($this->tmpName, $destination)) {
                throw new \RuntimeException("Failed to store test uploaded file to [{$destination}].");
            }
        } else {
            if (!@move_uploaded_file($this->tmpName, $destination)) {
                throw new \RuntimeException("Failed to move uploaded file to [{$destination}].");
            }
        }

        return trim($directory, '/\\') . '/' . $safeFilename;
    }
}
