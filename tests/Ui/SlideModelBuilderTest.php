<?php

declare(strict_types=1);

namespace App\Tests\Ui;

use App\Reference\ReferenceResolver;
use App\Render\DocumentModelBuilder;
use App\Ui\Slides\SlideModelBuilder;
use PHPUnit\Framework\TestCase;

final class SlideModelBuilderTest extends TestCase
{
    private function builder(): SlideModelBuilder
    {
        return new SlideModelBuilder(new DocumentModelBuilder(new ReferenceResolver()));
    }

    public function testAnAnalysisWithoutEpicIsEmpty(): void
    {
        $result = $this->builder()->build(['project' => ['name' => 'P', 'reference' => 'P1'], 'epics' => []]);

        $this->assertTrue($result['empty']);
        $this->assertSame(['epics' => 0, 'stories' => 0, 'subtasks' => 0, 'diagrams' => 0], $result['stats']);
    }

    public function testTheClosingFiguresCountEpicsStoriesSubtasksAndDiagrams(): void
    {
        $subtask = ['title' => 'S', 'reference' => 'S1', 'diagrams' => [['type' => 'mermaid', 'content' => 'flowchart TD']]];
        $story = ['title' => 'T', 'reference' => 'T1', 'diagrams' => [], 'subtasks' => [$subtask, $subtask]];
        $epic = ['title' => 'E', 'reference' => 'E1', 'diagrams' => [['type' => 'mermaid', 'content' => 'flowchart TD']], 'technicalStories' => [$story]];

        $result = $this->builder()->build(['project' => ['name' => 'P', 'reference' => 'P1'], 'epics' => [$epic]]);

        $this->assertFalse($result['empty']);
        $this->assertSame(['epics' => 1, 'stories' => 1, 'subtasks' => 2, 'diagrams' => 3], $result['stats']);
    }
}
