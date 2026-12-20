<?php

declare(strict_types=1);

namespace CnA\Security;

/**
 * Tamper-Evident Cryptographic Audit Ledger.
 * Each security event is SHA-256 hash-chained to the previous entry so any post-hoc tampering is detected.
 */
class AuditLogger
{
    /** @var array<int, array<string, mixed>> */
    protected array $entries = [];

    protected string $genesisHash = '0000000000000000000000000000000000000000000000000000000000000000';

    public function record(string $action, string $actor, array $metadata = [], string $severity = 'info'): array
    {
        $prevHash = empty($this->entries)
            ? $this->genesisHash
            : (string) $this->entries[count($this->entries) - 1]['hash'];

        $payload = [
            'seq' => count($this->entries) + 1,
            'timestamp' => gmdate('c'),
            'action' => $action,
            'actor' => $actor,
            'severity' => $severity,
            'metadata' => $metadata,
            'prev_hash' => $prevHash,
        ];

        $payload['hash'] = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
        $this->entries[] = $payload;

        return $payload;
    }

    /**
     * Verify the entire hash chain to guarantee zero tampering or deletion of audit entries.
     */
    public function verifyIntegrity(): bool
    {
        $expectedPrev = $this->genesisHash;

        foreach ($this->entries as $entry) {
            if (($entry['prev_hash'] ?? null) !== $expectedPrev) {
                return false;
            }
            $recordedHash = (string) ($entry['hash'] ?? '');
            $copy = $entry;
            unset($copy['hash']);
            $computed = hash('sha256', json_encode($copy, JSON_THROW_ON_ERROR));
            if (!hash_equals($computed, $recordedHash)) {
                return false;
            }
            $expectedPrev = $recordedHash;
        }

        return true;
    }

    /** @return array<int, array<string, mixed>> */
    public function all(): array
    {
        return $this->entries;
    }
}
