<?php

declare(strict_types=1);

namespace App\Tests\Publication;

use App\Publication\PublishProgress;
use App\Publication\Selection;
use PHPUnit\Framework\TestCase;

final class PublishProgressTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/ta-writer-progress-'.bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->directory.'/*') ?: []);
        @rmdir($this->directory);
    }

    public function testTheLinesOfARunAreReadWhileItGoesOnAndAfterIt(): void
    {
        $progress = new PublishProgress($this->directory);

        $progress->start('20261127_demo');
        $progress->append('20261127_demo', ['Epic one: page created']);
        $progress->append('20261127_demo', ['Storage: page updated', 'Jira CFPOBT-2 created']);

        self::assertSame(
            ['running' => true, 'lines' => ['Epic one: page created', 'Storage: page updated', 'Jira CFPOBT-2 created']],
            $progress->snapshot('20261127_demo'),
        );

        $progress->finish('20261127_demo');
        self::assertFalse($progress->snapshot('20261127_demo')['running']);
        self::assertCount(3, $progress->snapshot('20261127_demo')['lines'], 'finishing keeps the lines');
    }

    public function testADocumentWithoutARunHasNoProgress(): void
    {
        self::assertSame(['running' => false, 'lines' => []], (new PublishProgress($this->directory))->snapshot('unknown'));
    }

    public function testADryRunListsOnlyWhatWillBeWritten(): void
    {
        $lines = [
            'Epic one: page would create',
            '  Storage: not selected, skipped',
            '    Subtask#1: not selected, skipped',
            '    Subtask#2: Jira known, page would update',
        ];

        self::assertSame(
            ['Epic one: page would create', '    Subtask#2: Jira known, page would update', '2 not selected: not written'],
            Selection::writtenOnly($lines),
        );
    }

    public function testNothingSkippedMeansNoCountLine(): void
    {
        self::assertSame(['Epic one: page would create'], Selection::writtenOnly(['Epic one: page would create']));
    }
}
