<?php

declare(strict_types=1);

namespace App\Tests\Ui;

use App\Kernel;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * The "dependencies" preview shows the dependencies section alone: the components section that closes the document is
 * not part of it, the "document" preview shows both.
 */
final class DependenciesPreviewTest extends TestCase
{
    private Kernel $kernel;

    protected function setUp(): void
    {
        $this->kernel = new Kernel('test', false);
        $this->kernel->boot();
    }

    protected function tearDown(): void
    {
        $this->kernel->shutdown();
    }

    private function preview(string $path): string
    {
        $data = [
            'format' => 'markdown',
            'epics' => [['title' => 'Epic', 'reference' => 'E1', 'technicalStories' => [
                ['title' => 'First', 'reference' => 'TS1', 'subtasks' => [['title' => 'Do it', 'reference' => 'Subtask#1', 'component' => 'Billing']]],
                ['title' => 'Second', 'reference' => 'TS2'],
            ]]],
            'dependencies' => [['from' => 'TS1', 'to' => 'TS2']],
        ];
        $request = Request::create('/editor/preview', 'POST', ['path' => $path, '_format_original' => 'markdown', 'data' => $data]);

        return (string) $this->kernel->handle($request)->getContent();
    }

    public function testTheDependenciesPreviewStopsBeforeTheComponentsSection(): void
    {
        $html = $this->preview('dependencies');

        self::assertStringContainsString('<h2>Dependencies</h2>', $html);
        self::assertStringNotContainsString('Components', $html);
    }

    public function testTheDocumentPreviewEndsWithTheComponentsSection(): void
    {
        $html = $this->preview('document');

        self::assertStringContainsString('<h2>Components</h2>', $html);
        self::assertLessThan(strpos($html, '<h2>Components</h2>'), strpos($html, '<h2>Dependencies</h2>'));
    }
}
