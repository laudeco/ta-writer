<?php

declare(strict_types=1);

namespace App\Tests\Publication;

use App\Publication\Selection;
use PHPUnit\Framework\TestCase;

final class SelectionTest extends TestCase
{
    /** @return array<string, mixed> */
    private function document(): array
    {
        return [
            'epics' => [
                ['technicalStories' => [
                    ['subtasks' => [[], []]],
                    ['subtasks' => [[]]],
                ]],
                ['technicalStories' => [['subtasks' => []]]],
            ],
        ];
    }

    public function testAnEmptyOptionIsTheWholeDocument(): void
    {
        $selection = Selection::fromOption('', $this->document());

        self::assertTrue($selection->isAll());
        self::assertTrue($selection->includes('/epics/1/technicalStories/0'));
        self::assertSame('selected', $selection->reason('/epics/0'));
    }

    public function testASubtaskBringsItsTechnicalStoryAndItsEpic(): void
    {
        $selection = Selection::fromOption('/epics/0/technicalStories/0/subtasks/1', $this->document());

        self::assertFalse($selection->isAll());
        self::assertSame('selected', $selection->reason('/epics/0/technicalStories/0/subtasks/1'));
        self::assertSame('parent', $selection->reason('/epics/0/technicalStories/0'));
        self::assertSame('parent', $selection->reason('/epics/0'));
        self::assertSame('skipped', $selection->reason('/epics/0/technicalStories/0/subtasks/0'));
        self::assertSame('skipped', $selection->reason('/epics/1'));
    }

    public function testChosenNodesAndTheirParentsAreNotDuplicated(): void
    {
        $selection = Selection::fromOption('/epics/0/technicalStories/0, /epics/0/technicalStories/0/subtasks/0,/epics/0', $this->document());

        self::assertSame('selected', $selection->reason('/epics/0/technicalStories/0'));
        self::assertSame('selected', $selection->reason('/epics/0'));
        self::assertTrue($selection->includes('/epics/0/technicalStories/0/subtasks/0'));
        self::assertFalse($selection->includes('/epics/0/technicalStories/0/subtasks/1'));
    }

    public function testAnUnknownNodeIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown node: /epics/9');

        Selection::fromOption('/epics/9', $this->document());
    }

    public function testAMalformedPathIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Selection::fromOption('/epics/0/title', $this->document());
    }
}
