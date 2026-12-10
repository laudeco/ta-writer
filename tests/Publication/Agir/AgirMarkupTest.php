<?php

declare(strict_types=1);

namespace App\Tests\Publication\Agir;

use App\Publication\Agir\AgirMarkup;
use PHPUnit\Framework\TestCase;

final class AgirMarkupTest extends TestCase
{
    public function testInlineFormattingBecomesEditorTags(): void
    {
        self::assertSame('Use <code>ITC1615</code> and <strong>bold</strong>', AgirMarkup::inline('Use `ITC1615` and **bold**'));
    }

    public function testLinksAndEscapingAreKept(): void
    {
        $html = AgirMarkup::inline('See [the doc](https://example.test/doc) & <script>x</script>');

        self::assertStringContainsString('<a href="https://example.test/doc">the doc</a>', $html);
        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
    }

    public function testBlocksKeepParagraphsListsAndPreformattedCode(): void
    {
        $html = AgirMarkup::html("First *point*.\n\n- one\n- two\n\n```sql\nSELECT 1\n```");

        self::assertStringContainsString('<p>First <em>point</em>.</p>', $html);
        self::assertStringContainsString('<ul>', $html);
        self::assertStringContainsString('<pre>', $html);
        self::assertStringNotContainsString('```', $html);
        self::assertStringNotContainsString('<code class', $html);
    }

    public function testHeadingsBecomeBoldParagraphsAndImagesAreDropped(): void
    {
        $html = AgirMarkup::html("## Title\n\n![pic](a.png)");

        self::assertStringContainsString('<p><strong>Title</strong></p>', $html);
        self::assertStringNotContainsString('<h2', $html);
        self::assertStringNotContainsString('<img', $html);
    }

    public function testTablesBecomeEditorTables(): void
    {
        $html = AgirMarkup::html("| Column | Insert 1 |\n|---|:-:|\n| `id` | 3076 |");

        self::assertStringContainsString('<table class="wrapped confluenceTable"><tbody>', $html);
        self::assertStringContainsString('<th class="confluenceTh">Column</th>', $html);
        self::assertStringContainsString('<td class="confluenceTd"><code>id</code></td>', $html);
        self::assertStringNotContainsString('<thead', $html);
        self::assertStringNotContainsString('align', $html);
        self::assertStringNotContainsString('|', $html);
    }

    public function testTaskListsBecomeBoxedBullets(): void
    {
        $html = AgirMarkup::html("- [ ] Add the column\n- [x] Add the index");

        self::assertStringContainsString("<li>\u{2610} Add the column</li>", $html);
        self::assertStringContainsString("<li>\u{2611} Add the index</li>", $html);
        self::assertStringNotContainsString('<input', $html);
    }
}
