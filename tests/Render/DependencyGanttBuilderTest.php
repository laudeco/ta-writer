<?php

declare(strict_types=1);

namespace App\Tests\Render;

use App\Render\DependencyGanttBuilder;
use PHPUnit\Framework\TestCase;

final class DependencyGanttBuilderTest extends TestCase
{
    public function testNoDependencyGivesNoChart(): void
    {
        self::assertSame('', (new DependencyGanttBuilder())->build([]));
    }

    public function testBlockedItemsStartAfterTheirBlockersInLaterSteps(): void
    {
        $gantt = (new DependencyGanttBuilder())->build([
            ['from' => 'E1', 'to' => 'E2', 'fromTitle' => 'E1 - Base: core', 'toTitle' => 'E2 - Next'],
            ['from' => 'E1', 'to' => 'E3', 'fromTitle' => 'E1 - Base: core', 'toTitle' => 'E3 - Other'],
            ['from' => 'E2', 'to' => 'E3', 'fromTitle' => 'E2 - Next', 'toTitle' => 'E3 - Other'],
        ]);

        self::assertStringStartsWith("gantt\n", $gantt);
        self::assertStringContainsString("section Step 1\n    E1 - Base- core :t1, 2000-01-01, 1d", $gantt);
        self::assertStringContainsString("section Step 2\n    E2 - Next :t2, after t1, 1d", $gantt);
        self::assertStringContainsString("section Step 3\n    E3 - Other :t3, after t1 t2, 1d", $gantt);
    }

    public function testACycleDoesNotLoop(): void
    {
        $gantt = (new DependencyGanttBuilder())->build([
            ['from' => 'A', 'to' => 'B', 'fromTitle' => 'A', 'toTitle' => 'B'],
            ['from' => 'B', 'to' => 'A', 'fromTitle' => 'B', 'toTitle' => 'A'],
        ]);

        self::assertStringContainsString('gantt', $gantt);
    }
}
