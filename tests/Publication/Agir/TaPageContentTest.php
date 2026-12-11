<?php

declare(strict_types=1);

namespace App\Tests\Publication\Agir;

use App\Publication\Agir\TaPageContent;
use PHPUnit\Framework\TestCase;

final class TaPageContentTest extends TestCase
{
    /** @return array<string, mixed> */
    private function document(): array
    {
        return [
            'epics' => [[
                'title' => 'Epic one',
                'what' => 'Epic what',
                'technicalStories' => [[
                    'title' => 'TS one',
                    'reference' => 'TS1',
                    'context' => "First context line\nsecond line",
                    'acceptanceCriteriaCovered' => ['AC1', 'AC2'],
                    'what' => "TS what",
                    'why' => 'TS why',
                    'subtasks' => [[
                        'title' => 'Create the skeleton',
                        'reference' => 'Subtask#1',
                        'what' => "Create it.\n\nThen check it.",
                        'why' => "Because we need it.\nMore detail.",
                        'where' => 'src/',
                        'how' => 'With Symfony & care',
                        'ticket' => 'CFPOBT-1',
                        'diagrams' => [['type' => 'mermaid', 'content' => 'graph TD']],
                        'sqlImpact' => ['rows' => 1],
                    ]],
                ]],
            ]],
        ];
    }

    public function testNodeAtReadsEpicTechnicalStoryAndSubtask(): void
    {
        $doc = $this->document();

        self::assertSame(TaPageContent::KIND_EPIC, TaPageContent::nodeAt($doc, '/epics/0')['kind']);
        self::assertSame(TaPageContent::KIND_TECHNICAL_STORY, TaPageContent::nodeAt($doc, '/epics/0/technicalStories/0')['kind']);

        $sub = TaPageContent::nodeAt($doc, '/epics/0/technicalStories/0/subtasks/0');
        self::assertSame(TaPageContent::KIND_SUBTASK, $sub['kind']);
        self::assertSame('Subtask#1', $sub['reference']);
    }

    public function testNodeAtRejectsAPointerThatIsNotANode(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        TaPageContent::nodeAt($this->document(), '/epics/0/technicalStories');
    }

    public function testNodeAtRejectsAMissingNode(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Nothing at');
        TaPageContent::nodeAt($this->document(), '/epics/0/technicalStories/5');
    }

    public function testSubtaskFillsSubTaskLabelsAndAppendsOnePanelPerSection(): void
    {
        $sub = TaPageContent::nodeAt($this->document(), '/epics/0/technicalStories/0/subtasks/0');
        $content = TaPageContent::forNode($sub['kind'], $sub['node']);

        self::assertSame(['ID', 'Status', 'Name', 'TA Component', 'Context', 'Jira parent', 'Jira issue'], array_keys($content['cells']));
        self::assertSame(['ID', 'TA Component', 'Context', 'Jira parent', 'Jira issue'], $content['optional']);
        self::assertStringContainsString('Because we need it.', $content['cells']['Context']);
        self::assertStringNotContainsString('More detail.', $content['cells']['Context'], 'the context is the first line of the Why');
        self::assertStringContainsString('data-macro-name="jira"', $content['cells']['Jira issue']);

        self::assertCount(4, $content['panels']);
        self::assertStringContainsString('title=Check', $content['panels'][0]);
        self::assertStringContainsString('title=Why', $content['panels'][1]);
        self::assertStringContainsString('title=Where', $content['panels'][2]);
        self::assertStringContainsString('title=How', $content['panels'][3]);
    }

    public function testSubtaskComponentFillsTheTaComponentCell(): void
    {
        $sub = TaPageContent::nodeAt($this->document(), '/epics/0/technicalStories/0/subtasks/0');

        $without = TaPageContent::forNode($sub['kind'], $sub['node']);
        self::assertStringContainsString('-', $without['cells']['TA Component']);

        $sub['node']['component'] = 'WeCare API';
        $with = TaPageContent::forNode($sub['kind'], $sub['node']);
        self::assertStringContainsString('WeCare API', $with['cells']['TA Component']);
    }

    public function testTheComponentIsLinkedToItsPageAndGivesItsLabel(): void
    {
        $sub = TaPageContent::nodeAt($this->document(), '/epics/0/technicalStories/0/subtasks/0');
        $component = ['name' => 'Billing', 'confluencePage' => 'https://espace.agir.orange.com/spaces/CFDITS/pages/12345/Billing+page', 'jiraComponent' => null, 'label' => 'billing'];

        $content = TaPageContent::forNode($sub['kind'], $sub['node'], ['component' => $component]);

        self::assertStringContainsString('data-linked-resource-id="12345"', $content['cells']['TA Component']);
        self::assertStringContainsString('>Billing</a>', $content['cells']['TA Component']);
        self::assertSame(['billing'], $content['labels']);
    }

    public function testTheComponentWithAnotherAddressIsAnExternalLinkAndWithoutPageIsItsName(): void
    {
        $sub = TaPageContent::nodeAt($this->document(), '/epics/0/technicalStories/0/subtasks/0');

        $external = TaPageContent::forNode($sub['kind'], $sub['node'], ['component' => ['name' => 'Billing', 'confluencePage' => 'https://wiki.example/billing', 'label' => null]]);
        self::assertStringContainsString('href="https://wiki.example/billing"', $external['cells']['TA Component']);
        self::assertSame([], $external['labels']);

        $plain = TaPageContent::forNode($sub['kind'], $sub['node'], ['component' => ['name' => 'Billing', 'confluencePage' => null, 'label' => null]]);
        self::assertStringNotContainsString('<a ', $plain['cells']['TA Component']);
        self::assertStringContainsString('Billing', $plain['cells']['TA Component']);
    }

    public function testNoComponentLeavesTheDash(): void
    {
        $sub = TaPageContent::nodeAt($this->document(), '/epics/0/technicalStories/0/subtasks/0');
        $content = TaPageContent::forNode($sub['kind'], $sub['node']);

        self::assertStringContainsString('-', $content['cells']['TA Component']);
        self::assertSame([], $content['labels']);
    }

    public function testProseKeepsParagraphsAndEscapesText(): void
    {
        $sub = TaPageContent::nodeAt($this->document(), '/epics/0/technicalStories/0/subtasks/0');
        $content = TaPageContent::forNode($sub['kind'], $sub['node']);

        self::assertStringContainsString('<p>Create it.</p>', $content['panels'][0]);
        self::assertStringContainsString('<p>Then check it.</p>', $content['panels'][0]);
        self::assertStringContainsString('With Symfony &amp; care', $content['panels'][3]);
    }

    public function testDiagramsAreAttachedByThePublicationNotWrittenAsText(): void
    {
        $sub = TaPageContent::nodeAt($this->document(), '/epics/0/technicalStories/0/subtasks/0');
        $content = TaPageContent::forNode($sub['kind'], $sub['node']);

        self::assertStringNotContainsString('graph TD', implode('', $content['panels']));
        self::assertContains('sqlImpact (SQL rows and records are not mapped yet)', $content['skipped']);
    }

    public function testEachResourceIsPublishedInItsOwnPanel(): void
    {
        $node = ['title' => 'Epic', 'reference' => 'E1', 'resources' => [
            ['type' => 'Lucid', 'content' => 'https://lucid.example/doc'],
            ['type' => 'Note', 'content' => 'see the wiki'],
        ]];
        $content = TaPageContent::forNode(TaPageContent::KIND_EPIC, $node);

        $panels = array_slice($content['panels'], -2);
        self::assertCount(2, $panels);
        self::assertStringContainsString('title=Resource - Lucid', $panels[0]);
        self::assertStringContainsString('<a href="https://lucid.example/doc">https://lucid.example/doc</a>', $panels[0]);
        self::assertStringContainsString('title=Resource - Note', $panels[1]);
        self::assertStringContainsString('see the wiki', $panels[1]);
    }

    public function testTechnicalStoryHasNoNameRowAndListsItsCriteria(): void
    {
        $ts = TaPageContent::nodeAt($this->document(), '/epics/0/technicalStories/0');
        $content = TaPageContent::forNode($ts['kind'], $ts['node']);

        self::assertSame(['Status', 'Context', 'E US / AC', 'Epic Jira', 'Story Jira', 'Feature Toggle', 'Technical Analyst'], array_keys($content['cells']));
        self::assertSame('AC1, AC2', strip_tags($content['cells']['E US / AC']));
        self::assertSame('-', strip_tags($content['cells']['Technical Analyst']), 'the template analyst is cleared');
        self::assertSame('First context line', strip_tags($content['cells']['Context']));
        self::assertCount(2, $content['panels']);
    }

    public function testDefaultTitleUsesReference(): void
    {
        $sub = TaPageContent::nodeAt($this->document(), '/epics/0/technicalStories/0/subtasks/0');

        self::assertSame('Subtask #1 - Create the skeleton', TaPageContent::defaultTitle($sub['node'], $sub['reference']));
        self::assertSame('Create the skeleton', TaPageContent::defaultTitle($sub['node'], ''));
    }
}
