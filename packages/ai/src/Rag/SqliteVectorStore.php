<?php

declare(strict_types=1);

namespace CnA\Ai\Rag;

/**
 * Persistent Disk-Backed SQLite Hybrid Vector Store (Cosine Similarity + Keyword BM25-style Boost)
 * with metadata filtering and zero external dependencies.
 */
class SqliteVectorStore
{
    protected \PDO $pdo;

    public function __construct(string $databasePath = ':memory:')
    {
        $dsn = $databasePath === ':memory:' ? 'sqlite::memory:' : 'sqlite:' . $databasePath;
        $this->pdo = new \PDO($dsn);
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $this->migrate();
    }

    protected function migrate(): void
    {
        $this->pdo->exec(<<<SQL
CREATE TABLE IF NOT EXISTS cna_vectors (
    id TEXT PRIMARY KEY,
    content TEXT NOT NULL,
    embedding TEXT NOT NULL,
    metadata TEXT NOT NULL DEFAULT '{}',
    created_at INTEGER NOT NULL
)
SQL);
    }

    /**
     * Upsert a document chunk with its float embedding vector and arbitrary JSON metadata.
     *
     * @param array<int, float> $embedding
     */
    public function upsert(string $id, string $content, array $embedding, array $metadata = []): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT OR REPLACE INTO cna_vectors (id, content, embedding, metadata, created_at) VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $id,
            $content,
            json_encode($embedding),
            json_encode($metadata),
            time(),
        ]);
    }

    public function delete(string $id): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM cna_vectors WHERE id = ?');
        $stmt->execute([$id]);
    }

    public function count(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM cna_vectors')->fetchColumn();
    }

    /**
     * Hybrid search combining cosine vector similarity (75% weight) + keyword overlap (25% weight)
     * with optional exact metadata filtering.
     *
     * @param array<int, float> $queryVector
     * @return array<int, array{id: string, content: string, metadata: array, score: float}>
     */
    public function search(array $queryVector, int $topK = 5, string $keywordQuery = '', array $metaFilter = []): array
    {
        $rows = $this->pdo->query('SELECT id, content, embedding, metadata FROM cna_vectors')->fetchAll(\PDO::FETCH_ASSOC);
        $keywords = array_filter(preg_split('/\W+/', strtolower($keywordQuery)) ?: [], fn($t) => strlen($t) >= 3);

        $scored = [];
        foreach ($rows as $row) {
            $meta = json_decode((string) $row['metadata'], true) ?: [];
            $matchMeta = true;
            foreach ($metaFilter as $k => $v) {
                if (($meta[$k] ?? null) !== $v) {
                    $matchMeta = false;
                    break;
                }
            }
            if (!$matchMeta) {
                continue;
            }

            $vec = json_decode((string) $row['embedding'], true) ?: [];
            $cos = $this->cosineSimilarity($queryVector, $vec);

            $kwScore = 0.0;
            if (!empty($keywords)) {
                $lower = strtolower((string) $row['content']);
                $hits = 0;
                foreach ($keywords as $kw) {
                    if (str_contains($lower, $kw)) {
                        $hits++;
                    }
                }
                $kwScore = $hits / count($keywords);
            }

            $finalScore = empty($keywords) ? $cos : ($cos * 0.75) + ($kwScore * 0.25);

            $scored[] = [
                'id' => (string) $row['id'],
                'content' => (string) $row['content'],
                'metadata' => $meta,
                'score' => round($finalScore, 6),
            ];
        }

        usort($scored, fn($a, $b) => $b['score'] <=> $a['score']);
        return array_slice($scored, 0, max(1, $topK));
    }

    protected function cosineSimilarity(array $a, array $b): float
    {
        $len = min(count($a), count($b));
        if ($len === 0) {
            return 0.0;
        }
        $dot = 0.0;
        $normA = 0.0;
        $normB = 0.0;
        for ($i = 0; $i < $len; $i++) {
            $va = (float) $a[$i];
            $vb = (float) $b[$i];
            $dot += $va * $vb;
            $normA += $va * $va;
            $normB += $vb * $vb;
        }
        if ($normA == 0.0 || $normB == 0.0) {
            return 0.0;
        }
        return $dot / (sqrt($normA) * sqrt($normB));
    }
}
