<?php

declare(strict_types=1);

namespace App\Publication\Agir;

/**
 * Maps one node of a TA document (epic, technical story or subtask) to what its AGIR page shows.
 *
 * Cells are filled in the template's details table by label; panels (What, Why, Where, How) are appended after the
 * table. Diagrams and resources are not written yet: they are listed in `skipped` so nothing is dropped silently.
 * The labels follow the layout of the AGIR pages of the CFDITS space (Sub-Task and TS templates).
 */
final class TaPageContent
{
    public const KIND_EPIC = 'epic';
    public const KIND_TECHNICAL_STORY = 'technicalStory';
    public const KIND_SUBTASK = 'subtask';

    /** Collection name in the TA document => node kind, to read a node from its JSON pointer. */
    private const COLLECTIONS = [
        'epics' => self::KIND_EPIC,
        'technicalStories' => self::KIND_TECHNICAL_STORY,
        'subtasks' => self::KIND_SUBTASK,
    ];

    /**
     * Reads the node a JSON pointer points to (e.g. /epics/0/technicalStories/1/subtasks/0).
     *
     * @param array<string, mixed> $document
     *
     * @return array{kind: string, node: array<string, mixed>, reference: string, indexes: list<int>}
     *
     * @throws \InvalidArgumentException when the pointer does not designate an epic, technical story or subtask
     */
    public static function nodeAt(array $document, string $pointer): array
    {
        $segments = array_values(array_filter(explode('/', $pointer), static fn (string $s): bool => $s !== ''));
        if (count($segments) < 2 || count($segments) % 2 !== 0) {
            throw new \InvalidArgumentException(sprintf('"%s" is not the pointer of an epic, technical story or subtask.', $pointer));
        }

        $node = $document;
        $kind = null;
        $indexes = [];
        for ($i = 0; $i < count($segments); $i += 2) {
            $collection = $segments[$i];
            $index = $segments[$i + 1];
            if (!isset(self::COLLECTIONS[$collection]) || !ctype_digit($index)) {
                throw new \InvalidArgumentException(sprintf('"%s" is not the pointer of an epic, technical story or subtask.', $pointer));
            }
            $list = $node[$collection] ?? null;
            if (!is_array($list) || !isset($list[(int) $index]) || !is_array($list[(int) $index])) {
                throw new \InvalidArgumentException(sprintf('Nothing at %s/%s/%s.', $pointer, $collection, $index));
            }
            $kind = self::COLLECTIONS[$collection];
            $indexes[] = (int) $index;
            $node = $list[(int) $index];
        }

        return ['kind' => (string) $kind, 'node' => $node, 'reference' => (string) ($node['reference'] ?? ''), 'indexes' => $indexes];
    }

    /**
     * The cells and panels of one node. Every cell the node owns is written, with "-" when the node has no value:
     * a template keeps its own value otherwise (another analyst, another ticket).
     *
     * @param array<string, mixed>  $node
     * @param array<string, mixed>  $keys component (the resolved component of a subtask: name, confluencePage, label), issue (its own Jira key), epic, story (Jira keys of the parents), label (E US / AC),
     *                                    toggle (feature toggle line), reference (the full reference of the node, from the epic)
     *
     * @return array{
     *     cells: array<string, string>,
     *     optional: list<string>,
     *     panels: list<string>,
     *     skipped: list<string>,
     *     labels: list<string>
     * }
     */
    public static function forNode(string $kind, array $node, array $keys = []): array
    {
        $cells = [];
        $labels = [];
        $panels = [];
        $skipped = [];
        $issue = (string) ($keys['issue'] ?? $node['ticket'] ?? '');

        if ($kind === self::KIND_SUBTASK) {
            $cells['ID'] = self::cell((string) ($keys['reference'] ?? $node['reference'] ?? ''));
            $cells['Status'] = EditorFormat::pageStatus();
            $cells['Name'] = self::cell((string) ($node['title'] ?? ''));
            $component = is_array($keys['component'] ?? null) ? $keys['component'] : null;
            $cells['TA Component'] = self::componentCell($component ?? ['name' => (string) ($node['component'] ?? '')]);
            if (is_string($component['label'] ?? null) && $component['label'] !== '') {
                $labels[] = $component['label'];
            }
            $why = self::firstLine((string) ($node['why'] ?? ''));
            $cells['Context'] = self::cell($why !== '' ? $why : self::firstLine((string) ($node['context'] ?? '')));
            $story = (string) ($keys['story'] ?? '');
            $cells['Jira parent'] = $story !== '' ? EditorFormat::jira($story) : self::dash();
            $cells['Jira issue'] = $issue !== '' ? EditorFormat::jira($issue) : self::dash();
            self::panel($panels, 'Check', 'darkgreen', $node['what'] ?? '');
            self::panel($panels, 'Why', 'darkorange', $node['why'] ?? '');
            self::panel($panels, 'Where', 'darkblue', $node['where'] ?? '');
            self::panel($panels, 'How', 'darkblue', $node['how'] ?? '');
            if (isset($node['sqlImpact'])) {
                $skipped[] = 'sqlImpact (SQL rows and records are not mapped yet)';
            }
            $optional = ['ID', 'TA Component', 'Context', 'Jira parent', 'Jira issue'];
        } elseif ($kind === self::KIND_TECHNICAL_STORY) {
            // the TS template has no Name row: its title is the page title
            $cells['Status'] = EditorFormat::pageStatus();
            $cells['Context'] = self::cell(self::firstLine((string) ($node['context'] ?? '')));
            $covered = $node['acceptanceCriteriaCovered'] ?? [];
            $label = (string) ($keys['label'] ?? (is_array($covered) && $covered !== [] ? implode(', ', array_map('strval', $covered)) : ''));
            $cells['E US / AC'] = self::cell($label);
            $cells['Epic Jira'] = ($keys['epic'] ?? '') !== '' ? EditorFormat::jira((string) $keys['epic']) : self::dash();
            $cells['Story Jira'] = $issue !== '' ? EditorFormat::jira($issue) : self::dash();
            $cells['Feature Toggle'] = self::cell((string) ($keys['toggle'] ?? ''));
            // the analyst is a user link: not written by the token path yet, so the template's own analyst is cleared
            $cells['Technical Analyst'] = self::dash();
            self::panel($panels, 'What', 'darkgreen', $node['what'] ?? '');
            self::panel($panels, 'Why', 'darkorange', $node['why'] ?? '');
            $optional = array_keys($cells);
        } else {
            // the epic template has no Context row: the context of an epic is not written
            $cells['Status'] = EditorFormat::pageStatus();
            $cells['E US / AC'] = self::cell((string) ($node['reference'] ?? ''));
            $cells['Epic Jira'] = $issue !== '' ? EditorFormat::jira($issue) : self::dash();
            self::panel($panels, 'What', 'darkgreen', $node['what'] ?? '');
            $optional = array_keys($cells);
        }

        $resources = array_values(array_filter((array) ($node['resources'] ?? []), 'is_array'));
        // one panel per resource, so each of them is a block of its own on the page
        foreach ($resources as $resource) {
            $type = trim(str_replace('|', '/', (string) ($resource['type'] ?? '')));
            $content = trim((string) ($resource['content'] ?? ''));
            if ($content === '') {
                continue;
            }
            $link = preg_match('#^https?://#i', $content) === 1
                ? EditorFormat::externalLink($content, $content)
                : AgirMarkup::inline($content);
            $panels[] = EditorFormat::panel($type !== '' ? 'Resource - '.$type : 'Resource', 'darkblue', sprintf('<p>%s</p>', $link));
        }

        return ['cells' => $cells, 'optional' => $optional, 'panels' => $panels, 'skipped' => $skipped, 'labels' => $labels];
    }

    /**
     * The title of the new page: "<full reference> - <title>" ("Subtask #n" in the AGIR convention).
     *
     * @param array<string, mixed> $node
     */
    public static function defaultTitle(array $node, string $reference): string
    {
        // the AGIR convention: "Subtask #n - name", and no code marks in a title
        $title = trim(str_replace('`', '', (string) ($node['title'] ?? '')));
        $reference = (string) preg_replace('/Subtask\s*#/', 'Subtask #', $reference);

        return $reference !== '' ? sprintf('%s - %s', $reference, $title) : $title;
    }

    /**
     * The "TA Component" cell: the name, linked to the Confluence page of the component when there is one (a page link
     * when the address is the one of a page of the space, an external link otherwise), or the dash of no component.
     *
     * @param array{name?: mixed, confluencePage?: mixed} $component
     */
    private static function componentCell(array $component): string
    {
        $name = trim((string) ($component['name'] ?? ''));
        if ($name === '') {
            return self::dash();
        }
        $page = trim((string) ($component['confluencePage'] ?? ''));
        if ($page === '') {
            return self::cell($name);
        }
        if (preg_match('#/spaces/([^/]+)/pages/(\d+)#', $page, $match) === 1) {
            return EditorFormat::pageLink(rawurldecode($match[1]), $match[2], $name);
        }

        return EditorFormat::externalLink($page, $name);
    }

    /** A plain cell, or the dash of an empty one. */
    private static function cell(string $text): string
    {
        return $text === '' ? self::dash() : AgirMarkup::inline($text);
    }

    private static function dash(): string
    {
        return EditorFormat::plain('-');
    }

    /**
     * @param list<string> $panels
     */
    private static function panel(array &$panels, string $title, string $color, mixed $text): void
    {
        $text = is_string($text) ? trim($text) : '';
        if ($text === '') {
            return;
        }
        $panels[] = EditorFormat::panel($title, $color, self::prose($text));
    }

    /** The Markdown of a section, as AGIR's editor shows it. */
    private static function prose(string $text): string
    {
        return AgirMarkup::html($text);
    }

    private static function firstLine(string $text): string
    {
        foreach (preg_split('/\R/', trim($text)) ?: [] as $line) {
            if (trim($line) !== '') {
                return trim($line);
            }
        }

        return '';
    }
}
