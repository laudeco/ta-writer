<?php

declare(strict_types=1);

namespace App\Publication;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * What a live publication has done so far, kept in one file per document: the publish page reads it while the run goes on
 * (the run itself answers only at its end). Only the runs that write are recorded; a dry run leaves nothing.
 */
final class PublishProgress
{
    public function __construct(
        #[Autowire('%kernel.project_dir%/var/progress')] private readonly string $directory,
    ) {
    }

    public function start(string $documentId): void
    {
        $this->write($documentId, ['running' => true, 'lines' => []]);
    }

    /**
     * @param list<string> $lines
     */
    public function append(string $documentId, array $lines): void
    {
        if ($lines === []) {
            return;
        }
        $state = $this->read($documentId);
        $state['lines'] = [...$state['lines'], ...$lines];
        $this->write($documentId, $state);
    }

    public function finish(string $documentId): void
    {
        $state = $this->read($documentId);
        $state['running'] = false;
        $this->write($documentId, $state);
    }

    /**
     * @return array{running: bool, lines: list<string>}
     */
    public function snapshot(string $documentId): array
    {
        return $this->read($documentId);
    }

    /**
     * @return array{running: bool, lines: list<string>}
     */
    private function read(string $documentId): array
    {
        $raw = @file_get_contents($this->file($documentId));
        $state = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($state)) {
            return ['running' => false, 'lines' => []];
        }

        return ['running' => (bool) ($state['running'] ?? false), 'lines' => array_values(array_map('strval', $state['lines'] ?? []))];
    }

    /**
     * @param array{running: bool, lines: list<string>} $state
     */
    private function write(string $documentId, array $state): void
    {
        if (!is_dir($this->directory) && !mkdir($this->directory, 0775, true) && !is_dir($this->directory)) {
            throw new \RuntimeException(sprintf('Cannot create the progress directory %s', $this->directory));
        }
        $file = $this->file($documentId);
        $temporary = $file.'.'.bin2hex(random_bytes(4)).'.tmp';
        file_put_contents($temporary, json_encode($state, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        rename($temporary, $file);
    }

    private function file(string $documentId): string
    {
        return $this->directory.'/'.preg_replace('/[^A-Za-z0-9_.-]/', '_', $documentId).'.json';
    }
}
