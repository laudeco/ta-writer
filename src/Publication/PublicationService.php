<?php

declare(strict_types=1);

namespace App\Publication;

use App\Schema\SchemaValidator;
use App\Storage\TaRepositoryInterface;
use App\Validation\BusinessValidator;

/**
 * Every publication goes through here: the document is validated against the schema and the business rules first,
 * so an invalid analysis is never exported, whatever the format or the entry point (CLI, UI, API).
 *
 * A real run (not a dry run) keeps its progress: each line is kept in the progress file the publish page reads, and
 * given to $onLine when the caller wants it live (the terminal). A publisher that reports its own lines is not repeated.
 */
final class PublicationService
{
    public function __construct(
        private readonly TaRepositoryInterface $repository,
        private readonly SchemaValidator $schema,
        private readonly BusinessValidator $business,
        private readonly PublisherRegistry $registry,
        private readonly PublishProgress $progress,
    ) {
    }

    /**
     * @param array<string, string>  $options
     * @param (\Closure(string): void)|null $onLine receives every line of progress of a real run, as it happens
     */
    public function publish(string $documentId, string $format, array $options, bool $dryRun, ?\Closure $onLine = null): PublishResult
    {
        $stored = $this->repository->get($documentId);
        $this->schema->validate($stored->data);
        $this->business->assertValid($stored->data);
        $publisher = $this->registry->get($format);

        if ($dryRun) {
            return $publisher->publish(new PublishRequest($documentId, $stored->data, $options, true));
        }

        $this->progress->start($documentId);
        $emit = function (string $line) use ($documentId, $onLine): void {
            $this->progress->append($documentId, [$line]);
            if ($onLine !== null) {
                $onLine($line);
            }
        };
        $reported = 0;
        $report = function (string $line) use ($emit, &$reported): void {
            ++$reported;
            $emit($line);
        };

        $emit(sprintf('Publication as %s…', $format));
        try {
            $result = $publisher->publish(new PublishRequest($documentId, $stored->data, $options, false, $report));
        } catch (\Throwable $e) {
            $emit('STOP: '.$e->getMessage());
            $this->progress->finish($documentId);

            throw $e;
        }
        // the lines the publisher did not report (all of them, for a publisher that reports none)
        foreach (array_slice($result->messages, $reported) as $line) {
            $emit($line);
        }
        $this->progress->finish($documentId);

        return $result;
    }

    /**
     * @return list<OptionDefinition>
     */
    public function optionsFor(string $format): array
    {
        return $this->registry->get($format)->getOptionDefinitions();
    }
}
