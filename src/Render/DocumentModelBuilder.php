<?php

declare(strict_types=1);

namespace App\Render;

use App\Component\ComponentRepository;
use App\Reference\DependencyRef;
use App\Reference\ReferenceResolver;

/**
 * Turns a validated document into the one model every renderer (Markdown, PDF, Confluence) consumes.
 *
 * Every node keeps its JSON `path` (for write-back of ticket / pageLink) and its display title (reference first).
 * The calculated sections (dependencies, criteria coverage, SQL impact) are computed here, once.
 */
final class DocumentModelBuilder
{
    public function __construct(
        private readonly ReferenceResolver $references,
        private readonly ?ComponentRepository $components = null,
    ) {
    }

    /**
     * @param array<string, mixed> $doc
     *
     * @return array<string, mixed>
     */
    public function build(array $doc): array
    {
        $epics = [];
        $nodes = [];
        foreach ($doc['epics'] ?? [] as $e => $epic) {
            $epicModel = $this->node($epic, "/epics/$e", $this->references->title($this->references->epic($doc, $e), (string) $epic['title']));
            $epicModel += ['context' => (string) ($epic['context'] ?? ''), 'what' => (string) ($epic['what'] ?? ''), 'resources' => $epic['resources'] ?? [], 'diagrams' => $epic['diagrams'] ?? [], 'userStories' => [], 'technicalStories' => []];
            $nodes[] = $epicModel;

            foreach ($epic['userStories'] ?? [] as $u => $us) {
                $usModel = $this->node($us, "/epics/$e/userStories/$u", $this->references->title($this->references->userStory($doc, $e, $u), (string) $us['title']));
                $usModel += ['acceptanceCriteria' => array_values($us['acceptanceCriteria'] ?? []), 'resources' => $us['resources'] ?? [], 'diagrams' => $us['diagrams'] ?? []];
                $epicModel['userStories'][] = $usModel;
                $nodes[] = $usModel;
            }

            foreach ($epic['technicalStories'] ?? [] as $t => $ts) {
                $tsModel = $this->node($ts, "/epics/$e/technicalStories/$t", $this->references->title($this->references->technicalStory($doc, $e, $t), (string) $ts['title']));
                $tsModel += [
                    'context' => (string) ($ts['context'] ?? ''), 'what' => (string) ($ts['what'] ?? ''), 'why' => (string) ($ts['why'] ?? ''),
                    'resources' => $ts['resources'] ?? [], 'diagrams' => $ts['diagrams'] ?? [],
                    'acceptanceCriteriaCovered' => array_values($ts['acceptanceCriteriaCovered'] ?? []),
                    'subtasks' => [], 'featureToggles' => [], 'sqlImpact' => null,
                ];
                $sqlColumns = 0;
                $sqlRows = 0;
                $hasSql = false;
                foreach ($ts['subtasks'] ?? [] as $s => $sub) {
                    $subModel = $this->node($sub, "/epics/$e/technicalStories/$t/subtasks/$s", $this->references->title($this->references->subtask($doc, $e, $t, $s), (string) $sub['title']));
                    $subModel += [
                        'dependencyRef' => ($ts['reference'] ?? '') !== '' && ($sub['reference'] ?? '') !== '' ? DependencyRef::subtask((string) $ts['reference'], (string) $sub['reference']) : null,
                        'context' => (string) ($sub['context'] ?? ''), 'what' => (string) ($sub['what'] ?? ''), 'why' => (string) ($sub['why'] ?? ''),
                        'where' => (string) ($sub['where'] ?? ''), 'how' => (string) ($sub['how'] ?? ''),
                        'component' => $this->component($sub['component'] ?? null),
                        'criterion' => $sub['criterion'] ?? null, 'featureToggle' => $sub['featureToggle'] ?? null,
                        'sqlImpact' => $sub['sqlImpact'] ?? null, 'diagrams' => $sub['diagrams'] ?? [], 'resources' => $sub['resources'] ?? [],
                    ];
                    if ($subModel['sqlImpact'] !== null) {
                        $hasSql = true;
                        $sqlColumns += (int) $subModel['sqlImpact']['nbColumns'];
                        $sqlRows += (int) $subModel['sqlImpact']['nbRows'];
                    }
                    if ($subModel['featureToggle'] !== null && !\in_array($subModel['featureToggle'], $tsModel['featureToggles'], true)) {
                        $tsModel['featureToggles'][] = $subModel['featureToggle'];
                    }
                    $tsModel['subtasks'][] = $subModel;
                    $nodes[] = $subModel;
                }
                $tsModel['sqlImpact'] = $hasSql ? ['nbColumns' => $sqlColumns, 'nbRows' => $sqlRows] : null;
                $epicModel['technicalStories'][] = $tsModel;
                $nodes[] = $tsModel;
            }
            $epics[] = $epicModel;
        }

        // a sub-task is found by its TS/Subtask name; the other items by their reference
        $index = [];
        foreach ($nodes as $node) {
            $key = array_key_exists('dependencyRef', $node) ? $node['dependencyRef'] : ($node['reference'] ?? '');
            if (is_string($key) && $key !== '' && !isset($index[$key])) {
                $index[$key] = $node;
            }
        }

        $dependencies = $this->dependencies($doc['dependencies'] ?? [], $index);
        $graph = new DependencyGraphBuilder();
        $legend = $graph->items($dependencies);
        $numbers = [];
        foreach ($legend as $item) {
            $numbers[$item['ref']] = $item['number'];
        }
        foreach ($dependencies as $i => $dep) {
            $dependencies[$i]['fromNumber'] = $numbers[$dep['from']] ?? null;
            $dependencies[$i]['toNumber'] = $numbers[$dep['to']] ?? null;
        }

        return [
            'project' => $doc['project'] ?? [],
            'author' => $doc['author'] ?? [],
            'version' => (string) ($doc['version'] ?? ''),
            'structureVersion' => (string) ($doc['structureVersion'] ?? ''),
            'format' => (string) ($doc['format'] ?? 'markdown'),
            'dependenciesPageLink' => $doc['dependenciesPageLink'] ?? null,
            'epics' => $epics,
            'dependencies' => $dependencies,
            'dependenciesGraph' => $graph->build($dependencies),
            'dependenciesLegend' => $legend,
            'componentsIndex' => $this->componentsIndex($epics),
            'acCoverage' => $this->acCoverage($epics),
            'sqlImpact' => $this->sqlImpact($epics),
        ];
    }

    /**
     * The component a subtask names, with what the list of components knows of it (the name alone when it is not in the
     * list, or when there is no list).
     *
     * @return array{name: string, confluencePage: ?string, jiraComponent: ?string, label: ?string}|null
     */
    private function component(mixed $name): ?array
    {
        if ($this->components !== null) {
            return $this->components->resolve($name);
        }
        $name = is_string($name) ? trim($name) : '';

        return $name === '' ? null : ['name' => $name, 'confluencePage' => null, 'jiraComponent' => null, 'label' => null];
    }

    /**
     * Fields every node shares, keeping the JSON path and the display title.
     *
     * @param array<string, mixed> $source
     *
     * @return array<string, mixed>
     */
    private function node(array $source, string $path, string $displayTitle): array
    {
        return [
            'path' => $path,
            'displayTitle' => $displayTitle,
            'reference' => (string) ($source['reference'] ?? ''),
            'title' => (string) ($source['title'] ?? ''),
            'ticket' => $source['ticket'] ?? null,
            'pageLink' => $source['pageLink'] ?? null,
        ];
    }

    /**
     * @param list<array<string, mixed>>        $dependencies
     * @param array<string, array<string, mixed>> $index
     *
     * @return list<array<string, mixed>>
     */
    private function dependencies(array $dependencies, array $index): array
    {
        $rows = [];
        foreach ($dependencies as $dep) {
            $from = $index[$dep['from']] ?? null;
            $to = $index[$dep['to']] ?? null;
            $rows[] = [
                'from' => (string) $dep['from'],
                'to' => (string) $dep['to'],
                'fromTitle' => $from['displayTitle'] ?? (string) $dep['from'],
                'toTitle' => $to['displayTitle'] ?? (string) $dep['to'],
                'fromLink' => $from['pageLink'] ?? null,
                'toLink' => $to['pageLink'] ?? null,
            ];
        }

        return $rows;
    }

    /**
     * The components that subtasks name, each with those subtasks: sorted by component name (the case does not count), the
     * subtasks in the order of the document. A subtask without component is not listed.
     *
     * @param list<array<string, mixed>> $epics
     *
     * @return list<array{name: string, label: ?string, subtasks: list<array{displayTitle: string, pageLink: ?string, path: string}>}>
     */
    private function componentsIndex(array $epics): array
    {
        $byName = [];
        foreach ($epics as $epic) {
            foreach ($epic['technicalStories'] as $ts) {
                foreach ($ts['subtasks'] as $sub) {
                    if ($sub['component'] === null) {
                        continue;
                    }
                    $key = mb_strtolower($sub['component']['name']);
                    $byName[$key] ??= ['name' => $sub['component']['name'], 'label' => $sub['component']['label'], 'subtasks' => []];
                    $byName[$key]['subtasks'][] = ['displayTitle' => $sub['displayTitle'], 'pageLink' => $sub['pageLink'], 'path' => $sub['path']];
                }
            }
        }
        ksort($byName, SORT_STRING);

        return array_values($byName);
    }

    /**
     * One row per criterion of each user story, with the technical stories covering it.
     *
     * @param list<array<string, mixed>> $epics
     *
     * @return list<array{criterion: string, declared: bool, coveredBy: list<string>}>
     */
    private function acCoverage(array $epics): array
    {
        $declared = [];
        $covered = [];
        foreach ($epics as $epic) {
            foreach ($epic['userStories'] as $us) {
                foreach ($us['acceptanceCriteria'] as $ac) {
                    $declared[$ac] = true;
                }
            }
            foreach ($epic['technicalStories'] as $ts) {
                foreach ($ts['acceptanceCriteriaCovered'] as $ac) {
                    $covered[$ac][] = $ts['displayTitle'];
                }
            }
        }

        $rows = [];
        foreach (array_keys($declared) as $ac) {
            $rows[] = ['criterion' => (string) $ac, 'declared' => true, 'coveredBy' => $covered[$ac] ?? []];
        }
        foreach ($covered as $ac => $by) {
            if (!isset($declared[$ac])) {
                $rows[] = ['criterion' => (string) $ac, 'declared' => false, 'coveredBy' => $by];
            }
        }

        return $rows;
    }

    /**
     * @param list<array<string, mixed>> $epics
     *
     * @return array{rows: list<array{title: string, sqlImpact: ?array{nbColumns: int, nbRows: int}}>, total: array{nbColumns: int, nbRows: int}}
     */
    private function sqlImpact(array $epics): array
    {
        $rows = [];
        $total = ['nbColumns' => 0, 'nbRows' => 0];
        foreach ($epics as $epic) {
            foreach ($epic['technicalStories'] as $ts) {
                $rows[] = ['title' => $ts['displayTitle'], 'sqlImpact' => $ts['sqlImpact']];
                if ($ts['sqlImpact'] !== null) {
                    $total['nbColumns'] += $ts['sqlImpact']['nbColumns'];
                    $total['nbRows'] += $ts['sqlImpact']['nbRows'];
                }
            }
        }

        return ['rows' => $rows, 'total' => $total];
    }
}
