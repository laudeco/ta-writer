<?php

declare(strict_types=1);

namespace App\Tests\Publication\Agir;

use App\Publication\Agir\AgirChildPage;
use App\Publication\Agir\AgirTemplates;
use App\Publication\Agir\TaPageContent;
use App\Publication\Confluence\AgirActionClient;
use App\Reference\ReferenceResolver;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class AgirChildPageTest extends TestCase
{
    private const TEMPLATE_HTML = '<html><body><form id="editpageform"><textarea id="wysiwygTextarea">&lt;table&gt;&lt;tr&gt;&lt;th&gt;Status&lt;/th&gt;&lt;td&gt;x&lt;/td&gt;&lt;/tr&gt;&lt;tr&gt;&lt;th&gt;Name&lt;/th&gt;&lt;td&gt;x&lt;/td&gt;&lt;/tr&gt;&lt;/table&gt;</textarea></form></body></html>';
    private const PARENT_HTML = '<html><head><meta name="ajs-page-title" content="Parent page"></head><body></body></html>';

    /** @return array<string, mixed> */
    private function document(): array
    {
        return ['epics' => [['title' => 'E', 'technicalStories' => [[
            'title' => 'TS', 'reference' => 'TS1', 'subtasks' => [['title' => 'Sub', 'reference' => 'Subtask#1']],
        ]]]]];
    }

    /**
     * @param list<string> $requested every URL requested, in order
     */
    private function service(array &$requested): AgirChildPage
    {
        $requested = [];
        $http = new MockHttpClient(function (string $method, string $url) use (&$requested): MockResponse {
            $requested[] = $url;

            return str_contains($url, 'viewpage.action')
                ? new MockResponse(self::PARENT_HTML, ['http_code' => 200])
                : new MockResponse(self::TEMPLATE_HTML, ['http_code' => 200]);
        });

        return new AgirChildPage(new AgirActionClient($http, 'https://agir.example', 'secret'), 'https://agir.example', new ReferenceResolver());
    }

    public function testTheTemplateOfTheNodeKindIsRead(): void
    {
        $requested = [];
        $templates = ['epic' => '1', TaPageContent::KIND_TECHNICAL_STORY => '2', TaPageContent::KIND_SUBTASK => '3'];

        $result = $this->service($requested)->run($this->document(), '/epics/0/technicalStories/0', $templates, '9', 'CFDITS', '', true);

        self::assertSame('dry-run', $result->status);
        self::assertStringContainsString('entityId=2', $requested[0], 'a technical story is cloned from the technical story template');
    }

    public function testASubtaskUsesTheSubtaskTemplate(): void
    {
        $requested = [];
        $templates = ['epic' => '1', TaPageContent::KIND_TECHNICAL_STORY => '2', TaPageContent::KIND_SUBTASK => '3'];

        $this->service($requested)->run($this->document(), '/epics/0/technicalStories/0/subtasks/0', $templates, '9', 'CFDITS', '', true);

        self::assertStringContainsString('entityId=3', $requested[0]);
    }

    public function testMissingTemplateForTheKindIsRefused(): void
    {
        $requested = [];
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('template page id of a subtask is required');

        $this->service($requested)->run($this->document(), '/epics/0/technicalStories/0/subtasks/0', ['epic' => '1', 'technicalStory' => '2'], '9', 'CFDITS', '', true);
    }

    public function testAgirTemplatesGivesOneIdPerKind(): void
    {
        $templates = new AgirTemplates('1', '2', '3');

        self::assertSame(['epic' => '1', 'technicalStory' => '2', 'subtask' => '3'], $templates->toArray());
    }
}
