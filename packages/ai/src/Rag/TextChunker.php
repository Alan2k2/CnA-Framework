<?php

declare(strict_types=1);

namespace CnA\Ai\Rag;

/**
 * Sliding-window Document Chunker with configurable size and overlap for RAG pipelines.
 */
class TextChunker
{
    /**
     * Split long text into overlapping chunks preserving word boundaries where possible.
     *
     * @return array<int, string>
     */
    public static function chunk(string $text, int $chunkSize = 500, int $overlap = 80): array
    {
        $clean = trim((string) preg_replace('/\s+/', ' ', $text));
        if ($clean === '') {
            return [];
        }

        $chunkSize = max(50, $chunkSize);
        $overlap = max(0, min($overlap, (int) ($chunkSize / 2)));

        if (mb_strlen($clean) <= $chunkSize) {
            return [$clean];
        }

        $chunks = [];
        $length = mb_strlen($clean);
        $offset = 0;

        while ($offset < $length) {
            $slice = mb_substr($clean, $offset, $chunkSize);
            if ($offset + $chunkSize < $length) {
                $lastSpace = mb_strrpos($slice, ' ');
                if ($lastSpace !== false && $lastSpace > ($chunkSize * 0.5)) {
                    $slice = mb_substr($slice, 0, $lastSpace);
                }
            }
            $slice = trim($slice);
            if ($slice !== '') {
                $chunks[] = $slice;
            }
            $advance = max(1, mb_strlen($slice) - $overlap);
            $offset += $advance;
        }

        return $chunks;
    }
}
