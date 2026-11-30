<?php

declare(strict_types=1);

namespace App\Tests\Publication\Agir;

use App\Publication\Agir\StorageTemplate;
use PHPUnit\Framework\TestCase;

final class StorageTemplateTest extends TestCase
{
    private function fixture(string $name): string
    {
        return (string) file_get_contents(__DIR__.'/../../fixtures/'.$name);
    }

    private function cloner(): StorageTemplate
    {
        return new StorageTemplate();
    }

    private function cell(string $storage, string $label): string
    {
        $dom = new \DOMDocument();
        $dom->loadXML('<root xmlns:ac="urn:ac" xmlns:ri="urn:ri">'.$storage.'</root>');
        foreach ($dom->getElementsByTagName('tr') as $row) {
            $th = $row->getElementsByTagName('th')->item(0);
            if ($th !== null && trim($th->textContent) === $label) {
                return trim($row->getElementsByTagName('td')->item(0)->textContent);
            }
        }

        return '<missing>';
    }

    public function testCellsAreReplacedByLabelAndTheRestIsKept(): void
    {
        $out = $this->cloner()->apply($this->fixture('agir-reference-ts.xhtml'), ['E US / AC' => 'E1 TS9', 'Feature Toggle' => 'demo_toggle']);

        self::assertSame('E1 TS9', $this->cell($out, 'E US / AC'));
        self::assertSame('demo_toggle', $this->cell($out, 'Feature Toggle'));
        self::assertStringContainsString('ac:structured-macro', $out, 'the jira macros of the reference stay');
        self::assertStringContainsString('Story Jira', $out);
    }

    public function testMissingRequiredLabelStopsTheRun(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Label "Nope" not found');
        $this->cloner()->apply($this->fixture('agir-reference-ts.xhtml'), ['Nope' => 'x']);
    }

    public function testOptionalLabelIsAddedAsARow(): void
    {
        $out = $this->cloner()->apply($this->fixture('agir-reference-epic.xhtml'), ['Context' => 'Added.'], ['Context']);

        self::assertSame('Added.', $this->cell($out, 'Context'));
    }

    public function testEditorStorageThatIsNotWellFormedXmlIsAccepted(): void
    {
        // the editor writes void tags unclosed (<img>, <br>): the body is read as HTML, not as XML
        $out = $this->cloner()->apply('<table><tr><th>Context</th><td>old<br></td></tr></table><p><img src="a.png"></p>', ['Context' => 'new']);

        self::assertStringContainsString('<td>new</td>', $out);
        self::assertStringContainsString('<img src="a.png"', $out);
    }

    public function testRowsTheNodeDoesNotFillAreClearedExceptKeptOnes(): void
    {
        $storage = '<table><tr><th>Context</th><td>old</td></tr><tr><th>Analyst</th><td>someone else</td></tr>'
            .'<tr><th>Sub-Tasks</th><td>macro</td></tr></table>';

        $out = $this->cloner()->apply($storage, ['Context' => 'new']);

        self::assertStringContainsString('<td>new</td>', $out);
        self::assertStringContainsString('<td>-</td>', $out, 'the analyst of the template is cleared');
        self::assertStringNotContainsString('someone else', $out);
        self::assertStringContainsString('<td>macro</td>', $out, 'Sub-Tasks is kept');
    }

}
