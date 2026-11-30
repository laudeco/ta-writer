<?php

declare(strict_types=1);

namespace App\Publication\Confluence;

final class ConfluenceResponse
{
    /**
     * @param array<string, mixed>|list<mixed>|null $body decoded JSON, null when the body is not JSON
     */
    public function __construct(
        public readonly int $status,
        public readonly ?array $body,
        /** the text received, for a diagnosis when the body is not what was expected (a login page, an error page) */
        public readonly string $raw = "",
    ) {
    }

    public function ok(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }
}
