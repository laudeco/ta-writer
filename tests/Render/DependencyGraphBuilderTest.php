<?php

declare(strict_types=1);

namespace App\Tests\Render;

use App\Render\DependencyGraphBuilder;
use PHPUnit\Framework\TestCase;

final class DependencyGraphBuilderTest extends TestCase
{
    public function testNoDependencyGivesNoChart(): void
    {
        self::assertSame('', (new DependencyGraphBuilder())->build([]));
    }

    public function testEveryBlockerPointsToTheItemItBlocks(): void
    {
        $graph = (new DependencyGraphBuilder())->build([
            ['from' => 'E1', 'to' => 'E2', 'fromTitle' => 'E1 - Base: core', 'toTitle' => 'E2 - Next'],
            ['from' => 'E1', 'to' => 'E3', 'fromTitle' => 'E1 - Base: core', 'toTitle' => 'E3 - Other'],
            ['from' => 'E2', 'to' => 'E3', 'fromTitle' => 'E2 - Next', 'toTitle' => 'E3 - Other'],
        ]);

        self::assertStringStartsWith('%%{init:', $graph);
        self::assertStringContainsString("\nflowchart LR\n", $graph);
        self::assertStringContainsString('    n1["1"]', $graph);
        self::assertStringContainsString('    n3["3"]', $graph);
        self::assertStringContainsString("    n1 --> n2\n", $graph);
        self::assertStringContainsString("    n1 --> n3\n", $graph);
        self::assertStringContainsString("    n2 --> n3\n", $graph);
    }

    public function testItemsAreNumberedInTheOrderOfTheChart(): void
    {
        $items = (new DependencyGraphBuilder())->items([
            ['from' => 'B', 'to' => 'C', 'fromTitle' => 'Bee', 'toTitle' => 'Cee', 'fromLink' => null, 'toLink' => 'https://x/c'],
            ['from' => 'A', 'to' => 'B', 'fromTitle' => 'Ay', 'toTitle' => 'Bee', 'fromLink' => null, 'toLink' => null],
        ]);

        self::assertSame(['A', 'B', 'C'], array_column($items, 'ref'));
        self::assertSame([1, 2, 3], array_column($items, 'number'));
        self::assertSame('https://x/c', $items[2]['link']);
        self::assertSame(['B'], $items[2]['blockedBy']);
    }

    public function testACycleDoesNotLoop(): void
    {
        $graph = (new DependencyGraphBuilder())->build([
            ['from' => 'A', 'to' => 'B', 'fromTitle' => 'A', 'toTitle' => 'B'],
            ['from' => 'B', 'to' => 'A', 'fromTitle' => 'B', 'toTitle' => 'A'],
        ]);

        self::assertStringContainsString('flowchart', $graph);
    }
}
