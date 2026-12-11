<?php

declare(strict_types=1);

namespace App\Publication\Adapter;

use App\Jira\JiraClient;
use App\Jira\JiraSyncOptions;
use App\Jira\JiraTicketSynchronizer;
use App\Publication\Agir\DependenciesPage;
use App\Publication\Agir\EditorFormat;
use App\Publication\Agir\StorageTemplate;
use App\Publication\Agir\TaPageContent;
use App\Publication\Confluence\AgirActionClient;
use App\Publication\Diagram\Diagram;
use App\Publication\Diagram\DiagramExport;
use App\Publication\Diagram\DiagramExporterInterface;
use App\Publication\DocumentWriteBack;
use App\Publication\OptionDefinition;
use App\Publication\PublisherInterface;
use App\Publication\PublishRequest;
use App\Publication\PublishResult;
use App\Publication\Selection;
use App\Reference\DependencyRef;
use App\Reference\ReferenceResolver;
use App\Render\DocumentModelBuilder;
use App\Storage\StoredDocument;
use App\Storage\TaRepositoryInterface;

/**
 * AGIR publication from the publish page: the epic, technical-story and subtask pages are written with the AGIR access
 * token (CONFLUENCE_AGIR_PAT), through the page editor's forms: no browser, no export file, no script.
 *
 *  1. per node of the selection, in document order: its page is created under its parent's page, or updated when the
 *     analysis already holds its page link (cells filled from the reference page of its kind, panels added);
 *  2. with the "Create the Jira tickets" box ticked: the Jira epic, story and sub-task are created or adopted first,
 *     and Blocks links are made between the chosen stories;
 *  3. every key and page link is written back into the analysis in one new version, even when the run stopped halfway.
 *
 * The diagrams are written the way app.diagram_export says (an attached image, a PlantUML macro, ...).
 * Not written by this path yet, and said in the result: resources (attachments), the Technical Analyst
 * (a user link). The "<project> - Dependencies" page is written under the root page, as a table.
 * Dry run: reads the reference pages and the parent page, writes nothing, and reports what would be done.
 */
final class AgirPublisher implements PublisherInterface
{
    private const DEFAULT_EPIC = '1942192145';
    private const DEFAULT_TECHNICAL_STORY = '655556613';
    private const DEFAULT_SUBTASK = '3304849414';

    public function __construct(
        private readonly DocumentModelBuilder $builder,
        private readonly DocumentWriteBack $writeBack,
        private readonly TaRepositoryInterface $repository,
        private readonly AgirActionClient $client,
        private readonly DiagramExporterInterface $diagramExporter,
        private readonly ReferenceResolver $references,
        private readonly string $confluenceOrigin,
        private readonly string $jiraBaseUrl,
        private readonly ?string $jiraToken,
    ) {
    }

    public function getName(): string
    {
        return 'agir';
    }

    public function getLabel(): string
    {
        return 'AGIR (pages with the access token)';
    }

    public function getOptionDefinitions(): array
    {
        return [
            new OptionDefinition('space', 'Confluence space key', true, 'CFDITS'),
            new OptionDefinition('rootPage', 'Root page: URL or page id under which the epics are written', true),
            new OptionDefinition('fixVersion', 'Jira fix version (e.g. 2026-R12)', false),
            new OptionDefinition('epicProject', 'Jira project of the epics', false, 'CFPOPR'),
            new OptionDefinition('storyProject', 'Jira project of the stories and sub-tasks', false, 'CFPOBT'),
            new OptionDefinition('analystUserKey', 'Technical Analyst userkey (32 hex, from the AGIR user profile)', false),
            new OptionDefinition('refEpicPageId', 'Epic template (its body and cells are copied)', false, self::DEFAULT_EPIC),
            new OptionDefinition('refTsPageId', 'Technical story template (its body and cells are copied)', false, self::DEFAULT_TECHNICAL_STORY),
            new OptionDefinition('refSubtaskPageId', 'Subtask template (its body and cells are copied)', false, self::DEFAULT_SUBTASK),
            new OptionDefinition('createTickets', 'Create the Jira tickets too (unticked: pages only)', false, null, 'checkbox'),
            new OptionDefinition('select', 'Pages and tickets to write (empty = all)', false),
        ];
    }

    public function publish(PublishRequest $request): PublishResult
    {
        $space = (string) ($request->options['space'] ?? 'CFDITS');
        $rootId = $this->pageId((string) ($request->options['rootPage'] ?? ''));
        if ($rootId === null) {
            return new PublishResult('failed', ['The root page (URL or id) is required.']);
        }
        $withTickets = ($request->options['createTickets'] ?? '') === '1';
        $options = new JiraSyncOptions(
            (string) ($request->options['epicProject'] ?? 'CFPOPR'),
            (string) ($request->options['storyProject'] ?? 'CFPOBT'),
            ($request->options['fixVersion'] ?? '') !== '' ? (string) $request->options['fixVersion'] : null,
        );
        $model = $this->builder->build($request->document);
        try {
            $selection = Selection::fromOption((string) ($request->options['select'] ?? ''), $request->document);
        } catch (\InvalidArgumentException $e) {
            return new PublishResult('failed', [$e->getMessage()]);
        }
        $templates = [
            TaPageContent::KIND_EPIC => $this->option($request, 'refEpicPageId', self::DEFAULT_EPIC),
            TaPageContent::KIND_TECHNICAL_STORY => $this->option($request, 'refTsPageId', self::DEFAULT_TECHNICAL_STORY),
            TaPageContent::KIND_SUBTASK => $this->option($request, 'refSubtaskPageId', self::DEFAULT_SUBTASK),
        ];

        if ($request->dryRun) {
            return new PublishResult('dry-run', Selection::writtenOnly($this->plan($model, $selection, $withTickets)));
        }
        if (!$this->client->configured()) {
            return new PublishResult('failed', ['CONFLUENCE_AGIR_PAT is empty: set it in .env.local, then publish again. Nothing was written.']);
        }
        $sync = null;
        if ($withTickets) {
            if ((string) $this->jiraToken === '') {
                return new PublishResult('failed', ['Jira token missing: add JIRA_PAT to .env.local, or untick "Create the Jira tickets". Nothing was written.']);
            }
            $jira = new JiraClient($this->jiraBaseUrl, (string) $this->jiraToken);
            if (!$jira->checkToken()) {
                return new PublishResult('failed', ['Jira refused the token: check JIRA_PAT in .env.local (it may have expired). Nothing was written.']);
            }
            $sync = new JiraTicketSynchronizer($jira);
        }

        /** @var list<string> $messages */
        $messages = [];
        $updates = [];
        $ticketByRef = [];
        $pathByRef = [];
        // the keys already in the document also name the nodes that are not written: the Blocks links need them
        foreach ($model['epics'] as $e => $epic) {
            $pathByRef[$epic['reference']] = "/epics/$e";
            $ticketByRef[$epic['reference']] = $epic['ticket'] ?: ($ticketByRef[$epic['reference']] ?? '');
            foreach ($epic['technicalStories'] as $t => $ts) {
                $pathByRef[$ts['reference']] = "/epics/$e/technicalStories/$t";
                $ticketByRef[$ts['reference']] = $ts['ticket'] ?: ($ticketByRef[$ts['reference']] ?? '');
                foreach ($ts['subtasks'] as $s => $sub) {
                    $key = DependencyRef::subtask($ts['reference'], $sub['reference']);
                    $pathByRef[$key] = "/epics/$e/technicalStories/$t/subtasks/$s";
                    $ticketByRef[$key] = $sub['ticket'] ?: ($ticketByRef[$key] ?? '');
                }
            }
        }

        $stored = $this->repository->get($request->documentId);
        // saves what is written so far, each time it is called: the keys and links of a run are kept even when it stops
        $checkpoint = function () use (&$stored, &$updates, $request): void {
            $stored = $this->checkpoint($request, $stored, $updates);
        };
        // the lines of the run so far go to the progress of the run, in order
        $flushed = 0;
        $flush = function () use (&$messages, &$flushed, $request): void {
            foreach (array_slice($messages, $flushed) as $line) {
                $request->report($line);
            }
            $flushed = count($messages);
        };

        $parentTitles = [];
        $pages = [];
        $bodies = [];
        $analyst = (string) ($request->options['analystUserKey'] ?? '');
        $raw = $request->document;

        try {
            foreach ($raw['epics'] ?? [] as $e => $epicRaw) {
                $checkpoint();
                $flush();
                $path = "/epics/$e";
                $epic = $model['epics'][$e];
                if (!$selection->includes($path)) {
                    $messages[] = sprintf('%s: not selected, skipped', $epic['displayTitle']);
                    continue;
                }
                $epicKey = $this->ensureTicket($sync, 'epic', $epic, $options, '', $path, $updates, $messages);
                $flush();
                $epicRef = $this->references->epic($raw, $e);
                $epicTitle = TaPageContent::defaultTitle($epicRaw, $epicRef);
                $epicFiles = $this->diagramFiles($epicRaw['diagrams'] ?? [], 'epic'.($e + 1), $messages);
                $epicPageId = $this->writeNode(
                    $space, $rootId, $epicTitle, TaPageContent::forNode(TaPageContent::KIND_EPIC, $epicRaw, ['issue' => $epicKey]),
                    $templates[TaPageContent::KIND_EPIC], $epicRaw, $path, $epicFiles, $updates, $messages, $parentTitles, $bodies,
                );
                $flush();
                if ($epicPageId === null) {
                    continue;
                }
                $pages[$path] = $epicPageId;

                foreach ($epicRaw['technicalStories'] ?? [] as $t => $tsRaw) {
                    $flush();
                    $tsPath = "$path/technicalStories/$t";
                    $ts = $epic['technicalStories'][$t];
                    if (!$selection->includes($tsPath)) {
                        $messages[] = sprintf('%s: not selected, skipped', $ts['displayTitle']);
                        continue;
                    }
                    $tsKey = $this->ensureTicket($sync, 'story', $ts, $options, $epicKey, $tsPath, $updates, $messages);
                    $ticketByRef[$tsRaw['reference']] = $tsKey;
                    $flush();
                    $tsRef = $this->references->technicalStory($raw, $e, $t);
                    $tsTitle = TaPageContent::defaultTitle($tsRaw, $tsRef);
                    $tsFiles = $this->diagramFiles($tsRaw['diagrams'] ?? [], sprintf('epic%d-ts%d', $e + 1, $t + 1), $messages);
                    if ($analyst !== '') {
                        $messages[] = sprintf('%s: Technical Analyst not written (the user link is not written by the token path yet)', $tsTitle);
                    }
                    $tsPageId = $this->writeNode(
                        $space, $pages[$path] ?? '', $tsTitle, TaPageContent::forNode(TaPageContent::KIND_TECHNICAL_STORY, $tsRaw, [
                            'issue' => $tsKey,
                            'epic' => $epicKey,
                            'label' => trim(((string) ($epicRaw['reference'] ?? '')).' '.((string) ($tsRaw['reference'] ?? ''))),
                            'toggle' => implode(', ', $ts['featureToggles'] ?? []),
                        ]),
                        $templates[TaPageContent::KIND_TECHNICAL_STORY], $tsRaw, $tsPath, $tsFiles, $updates, $messages, $parentTitles, $bodies,
                    );
                    $flush();
                    if ($tsPageId === null) {
                        continue;
                    }
                    $pages[$tsPath] = $tsPageId;

                    foreach ($tsRaw['subtasks'] ?? [] as $s => $subRaw) {
                        $flush();
                        $subPath = "$tsPath/subtasks/$s";
                        $sub = $ts['subtasks'][$s];
                        if (!$selection->includes($subPath)) {
                            $messages[] = sprintf('%s: not selected, skipped', $sub['displayTitle']);
                            continue;
                        }
                        $subKey = $this->ensureTicket($sync, 'sub', $sub, $options, $tsKey, $subPath, $updates, $messages);
                        $ticketByRef[DependencyRef::subtask($ts['reference'], $sub['reference'])] = $subKey;
                        $flush();
                        $subFiles = $this->diagramFiles($subRaw['diagrams'] ?? [], sprintf('epic%d-ts%d-st%d', $e + 1, $t + 1, $s + 1), $messages);
                        $subRef = $this->references->subtask($raw, $e, $t, $s);
                        $this->writeNode(
                            $space, $tsPageId, TaPageContent::defaultTitle($subRaw, $subRef),
                            TaPageContent::forNode(TaPageContent::KIND_SUBTASK, $subRaw, ['issue' => $subKey, 'story' => $tsKey, 'reference' => $subRef, 'component' => $sub['component']]),
                            $templates[TaPageContent::KIND_SUBTASK], $subRaw, $subPath, $subFiles, $updates, $messages, $parentTitles, $bodies,
                        );
                        $flush();
                    }
                }
            }

            // the Blocks links only between chosen stories, and only when the Jira tickets are written
            if ($sync !== null) {
                $pairs = [];
                foreach ($model['dependencies'] as $dep) {
                    if ($this->bothChosen($selection, $pathByRef, (string) $dep['from'], (string) $dep['to'])) {
                        $pairs[] = ['from' => $ticketByRef[$dep['from']] ?? '', 'to' => $ticketByRef[$dep['to']] ?? ''];
                    }
                }
                array_push($messages, ...$sync->linkBlocks($pairs, false));
            }

            if ($selection->isAll()) {
                // the links of the pages written in this run are in $updates, not yet in the document
                $linked = $this->builder->build($this->writeBack->apply($request->document, $updates));
                $this->writeDependenciesPage($space, $rootId, $linked, $updates, $messages);
            } else {
                $messages[] = 'Dependencies page: not selected, skipped';
            }
            $status = 'done';
        } catch (\RuntimeException $e) {
            $messages[] = 'STOP: '.$e->getMessage();
            $status = 'failed';
        } finally {
            $checkpoint();
            $flush();
        }

        return new PublishResult($status, $messages);
    }

    /**
     * Writes the "<project> - Dependencies" page under the root page, next to the epics: a blank page whose body is the
     * table of the dependencies. The page of this title under the root is updated, otherwise it is created.
     *
     * @param array<string, mixed>                $model   the model, with the page links of this run
     * @param array<string, array<string, mixed>> $updates
     * @param list<string>                        $messages
     */
    private function writeDependenciesPage(string $space, string $rootId, array $model, array &$updates, array &$messages): void
    {
        $title = self::dependenciesTitle($model);
        $body = DependenciesPage::html($model['dependencies'], $space);
        $id = $this->client->findChild($space, $rootId, $title);
        if ($id !== null) {
            $this->client->update($id, $body);
            $status = 'updated';
        } else {
            $elsewhere = $this->client->titledPages($space, $title);
            if ($elsewhere !== []) {
                $messages[] = sprintf('%s: a page of this title already exists in the space (%s) under another parent: not written. Handle it by hand.', $title, implode(', ', array_column($elsewhere, 'id')));

                return;
            }
            $id = $this->client->createChild($space, $rootId, $this->client->pageTitle($rootId), $title, $body);
            $status = 'created';
        }
        $messages[] = sprintf('%s: page %s', $title, $status);
        $updates[''] = ($updates[''] ?? []) + ['dependenciesPageLink' => sprintf('%s/spaces/%s/pages/%s', rtrim($this->confluenceOrigin, '/'), $space, $id)];
    }

    /**
     * @param array<string, mixed> $model
     */
    private static function dependenciesTitle(array $model): string
    {
        return sprintf('%s - Dependencies', (string) (($model['project']['reference'] ?? '') !== '' ? $model['project']['reference'] : 'Analysis'));
    }

    /**
     * Writes one node's page under its expected parent: the page of this title there is updated, or a new one is created.
     * The cells come from the content of the node, the body from the reference page of its kind.
     *
     * @param array<string, mixed>                                                                                                    $raw     the node in the analysis
     * @param list<DiagramExport>                                                                                                     $files   the diagrams of the node, exported
     * @param array{cells: array<string, string>, optional: list<string>, panels: list<string>, skipped: list<string>, labels: list<string>} $content
     * @param array<string, array<string, mixed>>                                                                                     $updates
     * @param list<string>                                                                                                            $messages
     * @param array<string, string>                                                                                                   $parentTitles
     * @param array<string, array{storage: string, labels: list<string>}>                                                           $bodies  the reference pages (storage and labels), by id
     *
     * @return string|null the id of the page, or null when it is not written (see the messages)
     */
    private function writeNode(string $space, string $parentId, string $title, array $content, string $templateId, array $raw, string $path, array $files, array &$updates, array &$messages, array &$parentTitles, array &$bodies): ?string
    {
        $template = $bodies[$templateId] ??= $this->client->templateOf($templateId, $space);
        $storage = $template['storage'];
        $body = (new StorageTemplate())->apply($storage, $content['cells'], $content['optional']).implode('', $content['panels']);
        foreach ($content['skipped'] as $line) {
            $messages[] = sprintf('%s: %s', $title, $line);
        }
        // diagrams that stand alone (a macro) go in the body at once; the ones that point to attachments wait for the page
        $pending = array_filter($files, static fn (DiagramExport $export): bool => $export->needsPage()) !== [];
        if (!$pending) {
            $body .= $this->diagramPanel($files, '');
        }
        if ($parentId === '') {
            throw new \RuntimeException(sprintf('%s: its parent page is not written, so it has nowhere to go.', $title));
        }
        // the page of this title under the expected parent (the root page for an epic) is updated; otherwise it is created
        // there. A page of the same title elsewhere is not taken: the root page decides. The link in the analysis is ignored.
        $id = $this->client->findChild($space, $parentId, $title);
        if ($id !== null) {
            $this->client->update($id, $body);
            $status = 'updated';
        } else {
            // AGIR refuses two pages of one title in a space: a page of this title elsewhere is reported, not recreated
            $elsewhere = $this->client->titledPages($space, $title);
            if ($elsewhere !== []) {
                $messages[] = sprintf('%s: a page of this title already exists in the space (%s) under another parent: not written. Handle it by hand.', $title, implode(', ', array_column($elsewhere, 'id')));

                return null;
            }
            $parentTitle = $parentTitles[$parentId] ??= $this->client->pageTitle($parentId);
            $id = $this->client->createChild($space, $parentId, $parentTitle, $title, $body);
            $status = 'created';
        }
        // the labels of the template and of the component, on the page whether it is new or already there
        $failed = $this->client->addLabels($id, array_merge($template['labels'], $content['labels']));
        if ($failed !== []) {
            $messages[] = sprintf('%s: the labels (%s) were not added. Add them by hand.', $title, implode(' ', $failed));
        }
        $messages[] = sprintf('%s: page %s', $title, $status);
        if ($files !== [] && $pending) {
            $attached = array_merge(...array_map(static fn (DiagramExport $export): array => $export->attachments, $files));
            foreach ($attached as $attachment) {
                $this->client->attach($id, $attachment['filename'], $attachment['bytes']);
                $messages[] = sprintf('%s: %s attached', $title, $attachment['filename']);
            }
            // the images are added once the page exists and its attachments are there
            $this->client->update($id, $body.$this->diagramPanel($files, $id));
        }
        $updates[$path] = ($updates[$path] ?? []) + ['pageLink' => sprintf('%s/spaces/%s/pages/%s', rtrim($this->confluenceOrigin, '/'), $space, $id)];

        return $id;
    }

    /**
     * The diagrams of a node, exported the way the configuration says; their warnings go in the messages.
     *
     * @param list<array{type: string, content: string}> $diagrams
     * @param list<string>                               $messages
     *
     * @return list<DiagramExport>
     */
    private function diagramFiles(array $diagrams, string $prefix, array &$messages): array
    {
        $exports = [];
        foreach ($diagrams as $i => $raw) {
            $export = $this->diagramExporter->export(Diagram::fromArray($raw), sprintf('%s-%d', $prefix, $i + 1));
            foreach ($export->warnings as $warning) {
                $messages[] = 'warning: '.$warning;
            }
            $exports[] = $export;
        }

        return $exports;
    }

    /**
     * The "Diagrams" panel of a page, or nothing when no diagram was written.
     *
     * @param list<DiagramExport> $exports
     */
    private function diagramPanel(array $exports, string $pageId): string
    {
        $html = implode('', array_map(static fn (DiagramExport $export): string => $export->html($pageId), $exports));

        return $html === '' ? '' : EditorFormat::panel('Diagrams', EditorFormat::PANEL_COLORS[2], $html);
    }

    /**
     * Whether a Blocks link is written: the whole document is chosen, or both of its stories are chosen themselves.
     *
     * @param array<string, string> $pathByRef
     */
    private function bothChosen(Selection $selection, array $pathByRef, string $from, string $to): bool
    {
        if ($selection->isAll()) {
            return true;
        }
        foreach ([$from, $to] as $ref) {
            $path = $pathByRef[$ref] ?? null;
            if ($path === null || $selection->reason($path) !== 'selected') {
                return false;
            }
        }

        return true;
    }

    /**
     * Creates the Jira issue of a node when it has none, or adopts the one already there, and returns its key. Without
     * a synchronizer (the tickets are not written), it returns the key the analysis already holds, or "".
     *
     * @param array<string, mixed>                $node
     * @param array<string, array<string, mixed>> $updates
     * @param list<string>                        $messages
     */
    private function ensureTicket(?JiraTicketSynchronizer $sync, string $kind, array $node, JiraSyncOptions $options, string $parentKey, string $path, array &$updates, array &$messages): string
    {
        if ($sync === null) {
            return (string) ($node['ticket'] ?? '');
        }
        $result = match ($kind) {
            'epic' => $sync->epic($node, $options, false),
            'story' => $sync->technicalStory($node, $parentKey, $options, false),
            default => $sync->subtask($node, $parentKey, $options, false),
        };
        if ($result['created']) {
            $messages[] = sprintf('Jira %s created for %s', $result['key'], $node['displayTitle']);
        }
        if ($result['key'] !== '' && empty($node['ticket'])) {
            $updates[$path] = ($updates[$path] ?? []) + ['ticket' => $result['key']];
        }

        return $result['key'];
    }

    /**
     * Writes what the run has produced so far (the keys and links in $updates) into the analysis, as a new version.
     * Nothing is written in a dry run, or when there is nothing new. Returns the stored document to write on next.
     *
     * @param array<string, array<string, mixed>> $updates
     */
    private function checkpoint(PublishRequest $request, StoredDocument $stored, array $updates): StoredDocument
    {
        if ($request->dryRun || $updates === []) {
            return $stored;
        }

        return $this->repository->save($request->documentId, $this->writeBack->apply($stored->data, $updates), 'agir', $stored->version);
    }

    /**
     * @param array<string, mixed> $model
     *
     * @return list<string>
     */
    private function plan(array $model, Selection $selection, bool $withTickets): array
    {
        $lines = [];
        foreach ($model['epics'] as $e => $epic) {
            $lines[] = $this->planLine($selection, "/epics/$e", $epic['displayTitle'], $epic, $withTickets, 0);
            foreach ($epic['technicalStories'] as $t => $ts) {
                $lines[] = $this->planLine($selection, "/epics/$e/technicalStories/$t", $ts['displayTitle'], $ts, $withTickets, 1);
                foreach ($ts['subtasks'] as $s => $sub) {
                    $lines[] = $this->planLine($selection, "/epics/$e/technicalStories/$t/subtasks/$s", $sub['displayTitle'], $sub, $withTickets, 2);
                }
            }
        }
        $lines[] = $withTickets
            ? 'Jira tickets: created when missing (CFPOPR epics, CFPOBT stories and sub-tasks)'
            : 'Jira tickets: not written (the box is unticked)';
        if ($withTickets && $selection->isAll()) {
            $lines[] = sprintf('Blocks links: %d dependency(ies) to check', count($model['dependencies']));
        } elseif ($withTickets) {
            $lines[] = 'Blocks links: only between the chosen stories';
        }
        $lines[] = $selection->isAll()
            ? sprintf('%s: page written under the root page (created or updated)', self::dependenciesTitle($model))
            : 'Dependencies page: not selected, skipped';

        return $lines;
    }

    /**
     * One line of the dry run: what is written for the node, or that it is skipped.
     *
     * @param array<string, mixed> $node
     */
    private function planLine(Selection $selection, string $path, string $title, array $node, bool $withTickets, int $depth): string
    {
        $indent = str_repeat('  ', $depth);
        if (!$selection->includes($path)) {
            return sprintf('%s%s: not selected, skipped', $indent, $title);
        }
        $page = 'would create or update the page';
        $ticket = $withTickets && ($node['ticket'] ?? '') === '' ? ', would create the Jira ticket' : '';

        return sprintf('%s%s: %s%s', $indent, $title, $page, $ticket);
    }

    /** A template as typed: its id or its URL. Empty means the default. */
    private function option(PublishRequest $request, string $name, string $default): string
    {
        $value = trim((string) ($request->options[$name] ?? ''));

        return $value !== '' ? $value : $default;
    }

    private function pageId(string $value): ?string
    {
        if (preg_match('/pageId=(\d+)|\/pages\/(\d+)/', $value, $m)) {
            return $m[1] !== '' ? $m[1] : $m[2];
        }

        return preg_match('/^\s*(\d+)\s*$/', $value, $m) ? $m[1] : null;
    }
}
