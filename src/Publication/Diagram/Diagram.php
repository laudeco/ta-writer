<?php

declare(strict_types=1);

namespace App\Publication\Diagram;

/**
 * A diagram of a node, as the analysis holds it (its source, written in Mermaid).
 */
final class Diagram
{
    public function __construct(
        public readonly string $type,
        public readonly string $content,
    ) {
    }

    /**
     * @param array{type?: string, content?: string} $raw
     */
    public static function fromArray(array $raw): self
    {
        return new self((string) ($raw['type'] ?? 'mermaid'), (string) ($raw['content'] ?? ''));
    }
}
