<?php

declare(strict_types=1);

namespace App\Ui\Slides;

use App\Render\DocumentModelBuilder;

/**
 * What the slides page needs: the document model every renderer shares, and the figures of the closing slide.
 */
final class SlideModelBuilder
{
    public function __construct(private readonly DocumentModelBuilder $builder)
    {
    }

    /**
     * @param array<string, mixed> $data a stored document
     *
     * @return array{doc: array<string, mixed>, stats: array{epics: int, stories: int, subtasks: int, diagrams: int}, empty: bool}
     */
    public function build(array $data): array
    {
        $doc = $this->builder->build($data);

        $stats = ['epics' => 0, 'stories' => 0, 'subtasks' => 0, 'diagrams' => 0];
        foreach ($doc['epics'] as $epic) {
            ++$stats['epics'];
            $stats['diagrams'] += \count($epic['diagrams']);
            foreach ($epic['technicalStories'] as $ts) {
                ++$stats['stories'];
                $stats['diagrams'] += \count($ts['diagrams']);
                foreach ($ts['subtasks'] as $sub) {
                    ++$stats['subtasks'];
                    $stats['diagrams'] += \count($sub['diagrams']);
                }
            }
        }

        return ['doc' => $doc, 'stats' => $stats, 'empty' => $stats['epics'] === 0];
    }
}
