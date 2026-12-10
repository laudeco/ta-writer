<?php

declare(strict_types=1);

namespace App\Tests\Publication\Agir;

use App\Publication\Agir\DependenciesPage;
use PHPUnit\Framework\TestCase;

final class DependenciesPageTest extends TestCase
{
    public function testRowsAreAnEditorTableWithLinksWhenThePageIsWritten(): void
    {
        $html = DependenciesPage::html([
            ['fromTitle' => 'TS1 - Data', 'toTitle' => 'TS2 - <Core>', 'fromLink' => 'https://x.test/spaces/CFDITS/pages/123', 'toLink' => null],
        ], 'CFDITS');

        self::assertStringContainsString('<table class="wrapped confluenceTable">', $html);
        self::assertStringContainsString('<th class="confluenceTh">Blocker</th><th class="confluenceTh">Blocks</th>', $html);
        self::assertStringContainsString('data-linked-resource-id="123"', $html);
        self::assertStringContainsString('<td class="confluenceTd">TS2 - &lt;Core&gt;</td>', $html);
        self::assertStringNotContainsString('|', $html);
    }

    public function testNoDependencyIsAPlainParagraph(): void
    {
        self::assertSame('<p>No dependency.</p>', DependenciesPage::html([], 'CFDITS'));
    }
}
