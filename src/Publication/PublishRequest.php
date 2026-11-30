<?php

declare(strict_types=1);

namespace App\Publication;

final class PublishRequest
{
    /**
     * @param array<string, mixed>  $document the validated document
     * @param array<string, string> $options  answers to the format's OptionDefinition list
     * @param \Closure|null         $report   receives each line of progress as it happens (see report())
     */
    public function __construct(
        public readonly string $documentId,
        public readonly array $document,
        public readonly array $options,
        public readonly bool $dryRun,
        public readonly ?\Closure $report = null,
    ) {
    }

    /**
     * A line of progress, in the order the run produces them: the publish page and the terminal show it while the run goes on.
     * A publisher that reports its lines this way returns the same lines in its result, in the same order.
     */
    public function report(string $line): void
    {
        if ($this->report !== null) {
            ($this->report)($line);
        }
    }
}
