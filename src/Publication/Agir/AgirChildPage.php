<?php

declare(strict_types=1);

namespace App\Publication\Agir;

use App\Component\ComponentRepository;
use App\Publication\Confluence\AgirActionClient;
use App\Reference\ReferenceResolver;
use App\Publication\PublishResult;

/**
 * Creates one AGIR child page: the node of a TA document (epic, technical story or subtask) is written in a new page,
 * cloned from a template page and placed under a parent. Shared by the create-page command and the publish page.
 * A dry run reads the template and the parent, and writes nothing.
 */
final class AgirChildPage
{
    public function __construct(
        private readonly AgirActionClient $client,
        private readonly string $baseUrl,
        private readonly ReferenceResolver $references,
        private readonly ?ComponentRepository $components = null,
    ) {
    }

    /**
     * @param array<string, mixed>  $document
     * @param array<string, string> $templates template page id by node kind
     *
     * @throws \InvalidArgumentException when the pointer, the template or the storage does not fit
     * @throws \RuntimeException         when AGIR refuses the token or the write
     */
    public function run(array $document, string $pointer, array $templates, string $parent, string $space, string $title, bool $dryRun): PublishResult
    {
        if (!$this->client->configured()) {
            throw new \RuntimeException('CONFLUENCE_AGIR_PAT is empty: set it in .env.local.');
        }

        $target = TaPageContent::nodeAt($document, $pointer);
        $template = trim($templates[$target['kind']] ?? '');
        if ($template === '') {
            throw new \InvalidArgumentException(sprintf('The template page id of a %s is required.', $target['kind']));
        }
        foreach (['parent' => $parent, 'space' => $space] as $name => $value) {
            if (trim($value) === '') {
                throw new \InvalidArgumentException(sprintf('The %s is required.', $name));
            }
        }

        $full = $this->fullReference($document, $target['kind'], $target['indexes']);
        $content = TaPageContent::forNode($target['kind'], $target['node'], ['reference' => $full, 'component' => $this->components?->resolve($target['node']['component'] ?? null)]);
        $title = trim($title) !== '' ? trim($title) : TaPageContent::defaultTitle($target['node'], $full);

        $referencePage = $this->client->templateOf($template, $space);
        $labels = array_values(array_unique(array_merge($referencePage['labels'], $content['labels'])));
        $body = (new StorageTemplate())->apply($referencePage['storage'], $content['cells'], $content['optional']).implode('', $content['panels']);
        $parentTitle = $this->client->pageTitle($parent);

        $lines = [
            sprintf('template %s, parent %s (%s), space %s', $template, $parentTitle, $parent, $space),
            sprintf('title: %s', $title),
            sprintf('cells: %s', implode(', ', array_keys($content['cells']))),
            sprintf('panels: %d', count($content['panels'])),
            sprintf('labels: %s', $labels === [] ? '(none)' : implode(' ', $labels)),
        ];
        if (!empty($target['node']['diagrams'])) {
            $lines[] = 'diagrams: not attached by create-page (the publication page attaches them)';
        }
        foreach ($content['skipped'] as $skipped) {
            $lines[] = 'skipped: '.$skipped;
        }

        if ($dryRun) {
            return new PublishResult('dry-run', array_merge($lines, ['nothing written']));
        }

        $id = $this->client->createChild($space, $parent, $parentTitle, $title, $body);
        $failed = $this->client->addLabels($id, $labels);
        $url = sprintf('%s/spaces/%s/pages/%s', rtrim($this->baseUrl, '/'), $space, $id);

        return new PublishResult('done', array_merge($lines, [sprintf('created page %s', $id)], $failed === [] ? [] : [sprintf('labels not added (add them by hand): %s', implode(' ', $failed))]), [$url]);
    }

    /**
     * The full reference of a node: project, epic, technical story, subtask (the reference the model uses for titles).
     *
     * @param array<string, mixed> $document
     * @param list<int>            $indexes
     */
    private function fullReference(array $document, string $kind, array $indexes): string
    {
        return match ($kind) {
            TaPageContent::KIND_EPIC => $this->references->epic($document, $indexes[0]),
            TaPageContent::KIND_TECHNICAL_STORY => $this->references->technicalStory($document, $indexes[0], $indexes[1]),
            default => $this->references->subtask($document, $indexes[0], $indexes[1], $indexes[2]),
        };
    }
}
