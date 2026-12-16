<?php

declare(strict_types=1);

namespace App\Tests\Publication\Confluence;

use App\Publication\Confluence\AgirActionClient;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class AgirActionClientTest extends TestCase
{
    private const EDIT_HTML = <<<'HTML'
        <html><head><title>Edit</title></head><body>
        <form id="editpageform" name="editpageform" method="post" action="doeditpage.action?pageId=42">
          <input type="hidden" name="atl_token" value="tok-edit">
          <input type="hidden" name="pageId" value="42">
          <input type="checkbox" name="minorEdit" value="true">
          <input type="text" name="title" value="My page">
          <textarea id="wysiwygTextarea" name="wysiwygContent">&lt;p&gt;old&lt;/p&gt;</textarea>
        </form></body></html>
        HTML;

    private const CREATE_HTML = <<<'HTML'
        <html><body>
        <form id="createpageform" name="createpageform" method="post" action="docreatepage.action">
          <input type="hidden" name="atl_token" value="tok-create">
          <input type="hidden" name="draftId" value="d-1">
          <input type="text" name="title" value="">
          <textarea name="wysiwygContent"></textarea>
        </form></body></html>
        HTML;

    public function testEditorPageReadsStorageAndFormFields(): void
    {
        $client = $this->client([new MockResponse(self::EDIT_HTML, ['http_code' => 200])]);

        $page = $client->editorPage('42');

        self::assertSame('<p>old</p>', $page['storage']);
        self::assertSame('tok-edit', $page['fields']['atl_token']);
        self::assertSame('My page', $page['fields']['title']);
        self::assertArrayNotHasKey('minorEdit', $page['fields'], 'checkboxes are not sent unless ticked');
    }

    public function testCreateChildPostsTheFormWithParentAndStorage(): void
    {
        $sent = [];
        $client = $this->client([
            new MockResponse(self::CREATE_HTML, ['http_code' => 200]),
            new MockResponse('', ['http_code' => 302, 'response_headers' => ['Location: /spaces/CFDITS/pages/777/Title']]),
        ], $sent);

        $id = $client->createChild('CFDITS', '3533407796', 'Parent', 'Child', '<p>body &amp; more</p>');

        self::assertSame('777', $id);
        self::assertSame('GET', $sent[0]['method']);
        self::assertStringContainsString('/pages/createpage.action?spaceKey=CFDITS&fromPageId=3533407796', $sent[0]['url']);
        self::assertSame('POST', $sent[1]['method']);
        self::assertStringEndsWith('/pages/docreatepage.action', $sent[1]['url']);
        self::assertSame('tok-create', $sent[1]['body']['atl_token']);
        self::assertSame('d-1', $sent[1]['body']['draftId']);
        self::assertSame('Child', $sent[1]['body']['title']);
        self::assertSame('3533407796', $sent[1]['body']['parentPageId']);
        self::assertSame('Parent', $sent[1]['body']['parentPageString']);
        self::assertSame('<p>body &amp; more</p>', $sent[1]['body']['wysiwygContent']);
        self::assertSame('Authorization: Bearer secret', $sent[1]['auth']);
        self::assertSame('X-Atlassian-Token: no-check', $sent[1]['xsrf']);
    }

    public function testCreateChildSendsTheLabelsOfTheTemplate(): void
    {
        $sent = [];
        $client = $this->client([
            new MockResponse(self::CREATE_HTML, ['http_code' => 200]),
            new MockResponse('', ['http_code' => 302, 'response_headers' => ['Location: /spaces/CFDITS/pages/777/Title']]),
        ], $sent);

        $client->createChild('CFDITS', '1', 'Parent', 'Child', '<p>b</p>', ['andocpbl', 'an_tbl_ts']);

        self::assertSame('andocpbl an_tbl_ts', $sent[1]['body']['labelsString']);
    }

    public function testCreateChildWithoutLabelsLeavesTheFormLabelsAlone(): void
    {
        $sent = [];
        $client = $this->client([
            new MockResponse(self::CREATE_HTML, ['http_code' => 200]),
            new MockResponse('', ['http_code' => 302, 'response_headers' => ['Location: /spaces/CFDITS/pages/777/Title']]),
        ], $sent);

        $client->createChild('CFDITS', '1', 'Parent', 'Child', '<p>b</p>');

        self::assertArrayNotHasKey('labelsString', $sent[1]['body']);
    }

    public function testCreateChildFailsWhenNoPageIdComesBack(): void
    {
        $client = $this->client([
            new MockResponse(self::CREATE_HTML, ['http_code' => 200]),
            new MockResponse('', ['http_code' => 200]),
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('AGIR refused POST');
        $client->createChild('CFDITS', '3533407796', 'Parent', 'Child', '<p>x</p>');
    }

    public function testUpdateReusesEditFieldsAndChecksTheSamePage(): void
    {
        $sent = [];
        $client = $this->client([
            new MockResponse(self::EDIT_HTML, ['http_code' => 200]),
            new MockResponse('', ['http_code' => 302, 'response_headers' => ['Location: /spaces/CFDITS/pages/42/My+page']]),
        ], $sent);

        $client->update('42', '<p>new</p>');

        self::assertStringEndsWith('/pages/doeditpage.action?pageId=42', $sent[1]['url']);
        self::assertSame('tok-edit', $sent[1]['body']['atl_token']);
        self::assertSame('<p>new</p>', $sent[1]['body']['wysiwygContent']);
        self::assertSame('My page', $sent[1]['body']['title']);
    }

    public function testTemplateRefusedByAgirIsReportedAsNotPermitted(): void
    {
        $client = $this->client([new MockResponse('<html><head><title>Not Permitted - AGIR Space</title></head><body></body></html>', ['http_code' => 200])]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('refused access to the page template 1942192145 (Not Permitted)');
        $client->templateOf('1942192145', 'CFDITS');
    }

    public function testAddLabelsPostsOnlyTheMissingOnesToTheEditorEndpoint(): void
    {
        $calls = [];
        $responses = [
            new MockResponse('{"labels":[{"name":"andocpbl","prefix":"global","id":1}]}', ['http_code' => 200]),
            new MockResponse('{}', ['http_code' => 200]),
        ];
        $http = new MockHttpClient(function (string $method, string $url, array $options) use (&$calls, &$responses): MockResponse {
            $calls[] = [$method, $url, $options['body'] ?? ''];

            return array_shift($responses) ?? new MockResponse('', ['http_code' => 500]);
        });
        $client = new AgirActionClient($http, 'https://agir.test', 'secret');

        self::assertSame([], $client->addLabels('42', ['andocpbl', 'an_tbl_subtask']));
        self::assertCount(2, $calls);
        self::assertSame('GET', $calls[0][0]);
        self::assertStringEndsWith('/rest/ui/1.0/content/42/labels', $calls[0][1]);
        self::assertSame('POST', $calls[1][0]);
        self::assertSame([['name' => 'an_tbl_subtask', 'prefix' => 'global', 'id' => 1]], json_decode($calls[1][2], true));
    }

    public function testAddLabelsReportsTheOnesThatFailed(): void
    {
        $responses = [new MockResponse('{"labels":[]}', ['http_code' => 200]), new MockResponse('no', ['http_code' => 403])];
        $client = new AgirActionClient(new MockHttpClient(function () use (&$responses): MockResponse {
            return array_shift($responses) ?? new MockResponse('', ['http_code' => 500]);
        }), 'https://agir.test', 'secret');

        self::assertSame(['billing'], $client->addLabels('42', ['billing']));
    }

    public function testUpdateAddsTheLabelsToTheOnesOfThePage(): void
    {
        $sent = [];
        $html = str_replace('<textarea', '<input type="hidden" name="labelsString" value="an_ts andocpbl">'."\n".'<textarea', self::EDIT_HTML);
        $client = $this->client([
            new MockResponse($html, ['http_code' => 200]),
            new MockResponse('', ['http_code' => 302, 'response_headers' => ['Location: /spaces/CFDITS/pages/42/My+page']]),
        ], $sent);

        self::assertTrue($client->update('42', '<p>new</p>', null, ['billing', 'andocpbl']));
        self::assertSame('an_ts andocpbl billing', $sent[1]['body']['labelsString']);
    }

    public function testUpdateLeavesTheLabelsAloneWhenTheFormHasNoLabelField(): void
    {
        $sent = [];
        $client = $this->client([
            new MockResponse(self::EDIT_HTML, ['http_code' => 200]),
            new MockResponse('', ['http_code' => 302, 'response_headers' => ['Location: /spaces/CFDITS/pages/42/My+page']]),
        ], $sent);

        self::assertFalse($client->update('42', '<p>new</p>', null, ['billing']));
        self::assertArrayNotHasKey('labelsString', $sent[1]['body']);
    }

    public function testRejectedTokenIsReported(): void
    {
        $client = $this->client([new MockResponse('', ['http_code' => 401])]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('rejected the token');
        $client->editorPage('42');
    }

    public function testPageWithoutEditorIsReported(): void
    {
        $client = $this->client([new MockResponse('<html><body>no editor</body></html>', ['http_code' => 200])]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('has no editor content');
        $client->editorPage('42');
    }

    /**
     * @param list<MockResponse>                                                               $responses
     * @param list<array{method: string, url: string, body: array<string, string>, auth: string, xsrf: string}> $sent
     */
    private function client(array $responses, array &$sent = []): AgirActionClient
    {
        $sent = [];
        $http = new MockHttpClient(function (string $method, string $url, array $options) use (&$responses, &$sent): MockResponse {
            $body = [];
            if (isset($options['body']) && is_string($options['body'])) {
                parse_str($options['body'], $body);
            }
            $headers = [];
            foreach ($options['normalized_headers'] ?? [] as $name => $values) {
                $headers[strtolower((string) $name)] = $values[0] ?? '';
            }
            $sent[] = [
                'method' => $method,
                'url' => $url,
                'body' => $body,
                'auth' => $headers['authorization'] ?? '',
                'xsrf' => $headers['x-atlassian-token'] ?? '',
            ];

            return array_shift($responses) ?? new MockResponse('', ['http_code' => 500]);
        });

        return new AgirActionClient($http, 'https://agir.example', 'secret');
    }
    public function testStorageOfReadsAPageTemplateFromItsOwnEditor(): void
    {
        $sent = [];
        $client = $this->client([new MockResponse(self::EDIT_HTML, ['http_code' => 200])], $sent);

        $storage = $client->storageOf('https://agir.example/pages/templates2/viewpagetemplate.action?entityId=3304849414&key=CFDITS', 'CFDITS');

        self::assertSame('<p>old</p>', $storage);
        self::assertStringContainsString('/pages/templates2/editpagetemplate.action?entityId=3304849414&key=CFDITS', $sent[0]['url']);
    }

    public function testTemplateOfReadsTheLabelsOfTheTemplate(): void
    {
        $html = '<html><body><form id="editpagetemplate"><input type="hidden" name="labelsString" id="createPageLabelsString" '
            .'value="andocpbl alphasprintbacklog  andoctbl an_tbl_ts"><textarea id="wysiwygTextarea" name="wysiwygContent">&lt;p&gt;t&lt;/p&gt;</textarea></form></body></html>';
        $client = $this->client([new MockResponse($html, ['http_code' => 200])]);

        $template = $client->templateOf('655556613', 'CFDITS');

        self::assertSame('<p>t</p>', $template['storage']);
        self::assertSame(['andocpbl', 'alphasprintbacklog', 'andoctbl', 'an_tbl_ts'], $template['labels']);
    }

    public function testATemplateWithoutLabelsHasNone(): void
    {
        $client = $this->client([new MockResponse(self::EDIT_HTML, ['http_code' => 200])]);

        self::assertSame([], $client->templateOf('1942192145', 'CFDITS')['labels']);
    }

    public function testStorageOfReadsATemplateIdOfTheSpace(): void
    {
        $sent = [];
        $client = $this->client([new MockResponse(self::EDIT_HTML, ['http_code' => 200])], $sent);

        self::assertSame('<p>old</p>', $client->storageOf('1942192145', 'CFDITS'));
        self::assertStringContainsString('/pages/templates2/editpagetemplate.action?entityId=1942192145&key=CFDITS', $sent[0]['url']);
    }

    public function testARefusedFormSaysWhyAGIRRefusedIt(): void
    {
        $refused = '<html><body><div class="aui-message error">A page with this title already exists in this space.</div>'
            .'<form id="createpageform"><input type="hidden" name="atl_token" value="t"></form></body></html>';
        $client = $this->client([
            new MockResponse(self::CREATE_HTML, ['http_code' => 200]),
            new MockResponse($refused, ['http_code' => 200]),
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('already exists in this space');
        $client->createChild('CFDITS', '3533407796', 'Parent', 'Dup', '<p>x</p>');
    }

    public function testFindChildSkipsASameTitlePageOfAnotherParent(): void
    {
        $search = '<html><body><a href="/spaces/CFDITS/pages/111/Mine">Mine</a><a href="/spaces/CFDITS/pages/222/Mine">Mine</a></body></html>';
        $view = static fn (string $parent, string $title): string => '<html><head><meta name="ajs-parent-page-id" content="'.$parent.'">'
            .'<meta name="ajs-page-title" content="'.$title.'"></head><body></body></html>';
        $client = $this->client([
            new MockResponse($search, ['http_code' => 200]),
            new MockResponse($view('999', 'Mine'), ['http_code' => 200]),
            new MockResponse($view('777', 'Mine'), ['http_code' => 200]),
        ]);

        // 111 sits under 999: not taken. 222 sits under 777 with the same title: found.
        self::assertSame('222', $client->findChild('CFDITS', '777', 'Mine'));
    }

    public function testFindChildMatchesTheTitleWhateverItsSpacingAndCodeMarks(): void
    {
        $search = '<html><body><a href="/spaces/CFDITS/pages/333/Old">Old</a></body></html>';
        $client = $this->client([
            new MockResponse($search, ['http_code' => 200]),
            new MockResponse('<html><head><meta name="ajs-parent-page-id" content="777"><meta name="ajs-page-title" content="Subtask #1 - Add the ITC1615_CSI_DROP4 toggle"></head></html>', ['http_code' => 200]),
        ]);

        self::assertSame('333', $client->findChild('CFDITS', '777', 'Subtask#1 - Add the `ITC1615_CSI_DROP4` toggle'));
    }

    public function testAttachPostsTheFileAndChecksItIsListed(): void
    {
        $sent = [];
        $client = $this->client([
            new MockResponse('', ['http_code' => 302, 'response_headers' => ['Location: /pages/viewpage.action?pageId=42']]),
            new MockResponse('<html><body><a>diagram-1.png</a></body></html>', ['http_code' => 200]),
        ], $sent);

        $client->attach('42', 'diagram-1.png', "\x89PNGdata");

        self::assertStringEndsWith('/pages/doattachfile.action?pageId=42', $sent[0]['url']);
        self::assertSame('POST', $sent[0]['method']);
        self::assertStringEndsWith('/pages/viewpageattachments.action?pageId=42', $sent[1]['url']);
    }

    public function testAttachFailsWhenTheFileIsNotListed(): void
    {
        $client = $this->client([
            new MockResponse('', ['http_code' => 302]),
            new MockResponse('<html><body>nothing</body></html>', ['http_code' => 200]),
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('did not attach');
        $client->attach('42', 'diagram-1.png', "\x89PNGdata");
    }

    public function testTitledPagesIgnoresAPageTheIndexStillLists(): void
    {
        $search = '<html><body><a href="/spaces/CFDITS/pages/111/Gone">Gone</a><a href="/spaces/CFDITS/pages/222/Mine">Mine</a></body></html>';
        $client = $this->client([
            new MockResponse($search, ['http_code' => 200]),
            new MockResponse('', ['http_code' => 404]),
            new MockResponse('<html><head><meta name="ajs-page-title" content="Mine"><meta name="ajs-parent-page-id" content="777"></head></html>', ['http_code' => 200]),
        ]);

        self::assertSame([['id' => '222', 'parent' => '777']], $client->titledPages('CFDITS', 'Mine'));
    }

}
