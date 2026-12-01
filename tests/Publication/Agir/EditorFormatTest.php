<?php

declare(strict_types=1);

namespace App\Tests\Publication\Agir;

use App\Publication\Agir\EditorFormat;
use PHPUnit\Framework\TestCase;

final class EditorFormatTest extends TestCase
{
    public function testPanelCarriesTitleAndColourAsParameters(): void
    {
        $html = EditorFormat::panel('Check', 'darkgreen', '<p>What</p>');

        self::assertStringContainsString('data-macro-name="panel"', $html);
        self::assertStringContainsString('data-macro-parameters="borderColor=darkgreen|title=Check|titleBGColor=darkgreen|titleColor=white"', $html);
        self::assertStringContainsString('data-macro-body-type="RICH_TEXT"', $html);
        self::assertStringContainsString('<td class="wysiwyg-macro-body"><p>What</p></td>', $html);
    }

    public function testCodeEscapesTheBodyAndKeepsLanguage(): void
    {
        $html = EditorFormat::code('sql', 'Error 1', 'SELECT a < b FROM t');

        self::assertStringContainsString('data-macro-parameters="language=sql|title=Error 1"', $html);
        self::assertStringContainsString('data-macro-body-type="PLAIN_TEXT"', $html);
        self::assertStringContainsString('<pre>SELECT a &lt; b FROM t</pre>', $html);
    }

    public function testPlantumlEscapesTheSourceInAPlainTextMacro(): void
    {
        $html = EditorFormat::plantuml("@startuml\nclass A <<final>>\nA --> B\n@enduml");

        self::assertStringContainsString('data-macro-name="plantuml"', $html);
        self::assertStringContainsString('data-macro-body-type="PLAIN_TEXT"', $html);
        self::assertStringContainsString("<pre>@startuml\nclass A &lt;&lt;final&gt;&gt;\nA --&gt; B\n@enduml</pre>", $html);
    }

    public function testJiraMacroIsAPlaceholderWithItsDefinition(): void
    {
        $html = EditorFormat::jira('CFPOBT-18045');

        self::assertStringContainsString('data-macro-name="jira"', $html);
        self::assertStringContainsString('data-macro-parameters="key=CFPOBT-18045|server=JIRA for Orange|serverId=1f6f788c-506a-3245-bac9-e2fad46700b8"', $html);
        // the definition is the wiki markup, base64 encoded: {jira:key=CFPOBT-18045}
        self::assertStringContainsString('definition='.base64_encode('{jira:key=CFPOBT-18045}'), $html);
    }

    public function testPageStatusUsesItsOwnDefinitionAndNoParameters(): void
    {
        $html = EditorFormat::pageStatus();

        self::assertStringContainsString('definition='.base64_encode('{pagestatus}'), $html);
        self::assertStringNotContainsString('data-macro-parameters', $html);
    }

    public function testPageLinkUsesSpaceIdAndPlusSlug(): void
    {
        $html = EditorFormat::pageLink('CFDITS', '3399544715', 'ITC1615 D3 E1 - TS');

        self::assertStringContainsString('href="/spaces/CFDITS/pages/3399544715/ITC1615+D3+E1+-+TS"', $html);
        self::assertStringContainsString('data-linked-resource-id="3399544715"', $html);
        self::assertStringContainsString('data-linked-resource-type="page"', $html);
        self::assertStringContainsString('>ITC1615 D3 E1 - TS</a>', $html);
    }

    public function testAttachedImagePointsAtTheAttachmentOfThePage(): void
    {
        $html = EditorFormat::attachedImage('3536716608', 'ts1-st1-1.png');

        self::assertSame(
            '<img src="/download/attachments/3536716608/ts1-st1-1.png?version=1&amp;api=v2" alt="ts1-st1-1.png" />',
            $html,
        );
    }

    public function testTableWritesHeadersAndCells(): void
    {
        $html = EditorFormat::table(['IF', 'THEN'], [['<b>x</b>', 'y']]);

        self::assertStringContainsString('<th class="confluenceTh">IF</th><th class="confluenceTh">THEN</th>', $html);
        self::assertStringContainsString('<td class="confluenceTd"><b>x</b></td><td class="confluenceTd">y</td>', $html);
    }

    public function testRowAndParagraphEscapeTheirLabels(): void
    {
        self::assertSame(
            '<tr><th class="confluenceTh">Name &amp; co</th><td class="confluenceTd">v</td></tr>',
            EditorFormat::row('Name & co', 'v'),
        );
        self::assertSame('<p>a &lt;b&gt;</p>', EditorFormat::paragraph('a <b>'));
    }

    public function testWarningIsARichTextMacro(): void
    {
        $html = EditorFormat::warning('<p>careful</p>');

        self::assertStringContainsString('data-macro-name="warning"', $html);
        self::assertStringContainsString('<td class="wysiwyg-macro-body"><p>careful</p></td>', $html);
    }
}
