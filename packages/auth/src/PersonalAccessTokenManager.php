<?php

declare(strict_types=1);

namespace CnA\Auth;

/**
 * Scoped Personal Access Token (PAT) Manager with SHA-256 storage hashing, expiration, and abilities.
 */
class PersonalAccessTokenManager
{
    /** @var array<string, array{id: string, user_id: int|string, name: string, hash: string, abilities: array<string>, expires_at: ?int, created_at: int}> */
    protected array $tokens = [];

    /**
     * Issue a new Personal Access Token. Returns the plain-text token ONCE alongside its metadata.
     *
     * @param array<string> $abilities
     * @return array{plain_text_token: string, token_id: string, abilities: array<string>, expires_at: ?int}
     */
    public function createToken(int|string $userId, string $name, array $abilities = ['*'], ?int $ttlSeconds = null): array
    {
        $id = bin2hex(random_bytes(8));
        $secret = bin2hex(random_bytes(24));
        $plainText = "{$id}|{$secret}";
        $now = time();

        $this->tokens[$id] = [
            'id' => $id,
            'user_id' => $userId,
            'name' => $name,
            'hash' => hash('sha256', $secret),
            'abilities' => $abilities,
            'expires_at' => $ttlSeconds !== null ? $now + $ttlSeconds : null,
            'created_at' => $now,
        ];

        return [
            'plain_text_token' => $plainText,
            'token_id' => $id,
            'abilities' => $abilities,
            'expires_at' => $this->tokens[$id]['expires_at'],
        ];
    }

    /**
     * Verify a plain-text PAT and return its token record if valid and unexpired.
     */
    public function verifyToken(string $plainTextToken): ?array
    {
        if (!str_contains($plainTextToken, '|')) {
            return null;
        }

        [$id, $secret] = explode('|', $plainTextToken, 2);
        $record = $this->tokens[$id] ?? null;
        if ($record === null) {
            return null;
        }

        if ($record['expires_at'] !== null && time() > $record['expires_at']) {
            return null;
        }

        if (!hash_equals($record['hash'], hash('sha256', $secret))) {
            return null;
        }

        return $record;
    }

    public function tokenCan(array $tokenRecord, string $ability): bool
    {
        $abilities = $tokenRecord['abilities'] ?? [];
        return in_array('*', $abilities, true) || in_array($ability, $abilities, true);
    }

    public function revoke(string $tokenId): bool
    {
        if (!isset($this->tokens[$tokenId])) {
            return false;
        }
        unset($this->tokens[$tokenId]);
        return true;
    }

    public function revokeAllForUser(int|string $userId): int
    {
        $count = 0;
        foreach ($this->tokens as $id => $record) {
            if ($record['user_id'] === $userId) {
                unset($this->tokens[$id]);
                $count++;
            }
        }
        return $count;
    }
}
