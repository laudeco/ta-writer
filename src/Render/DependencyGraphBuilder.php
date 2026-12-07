<?php

declare(strict_types=1);

namespace App\Render;

/**
 * The dependencies of a document as a Mermaid flowchart: every item is a numbered square, and an arrow goes from each
 * blocking item to the item it blocks. The numbers refer to a legend (and to the dependency table) written under the
 * chart, in the order of the chart, from left to right.
 */
final class DependencyGraphBuilder
{
    /** Large numbers, dark blue squares: the chart is shrunk to the width of a page or of the preview. */
    private const INIT = "%%{init: {'theme': 'base', 'themeVariables': {'fontSize': '24px', 'primaryColor': '#1d4ed8', 'primaryTextColor': '#ffffff', "
        ."'primaryBorderColor': '#1e3a8a', 'lineColor': '#374151'}, 'flowchart': {'nodeSpacing': 60, 'rankSpacing': 70, 'curve': 'basis'}}}%%";

    /**
     * The items of the dependencies in the order of the chart, with their number (1, 2, ...) and what blocks them.
     *
     * @param list<array<string, mixed>> $dependencies model rows (from, to, fromTitle, toTitle, fromLink, toLink)
     *
     * @return list<array{ref: string, number: int, title: string, link: ?string, blockedBy: list<string>}>
     */
    public function items(array $dependencies): array
    {
        $titles = [];
        $links = [];
        $blockedBy = [];
        foreach ($dependencies as $dep) {
            $from = (string) $dep['from'];
            $to = (string) $dep['to'];
            $titles[$from] ??= (string) ($dep['fromTitle'] ?? $from);
            $titles[$to] ??= (string) ($dep['toTitle'] ?? $to);
            $links[$from] ??= $dep['fromLink'] ?? null;
            $links[$to] ??= $dep['toLink'] ?? null;
            $blockedBy[$from] ??= [];
            $blockedBy[$to][$from] = true;
        }

        // the wave of an item: 0 when nothing blocks it, else one after its latest blocker (bounded: a cycle stops there)
        $wave = array_fill_keys(array_keys($titles), 0);
        for ($pass = 0, $changed = true; $changed && $pass <= count($titles); ++$pass) {
            $changed = false;
            foreach ($blockedBy as $ref => $blockers) {
                foreach (array_keys($blockers) as $blocker) {
                    if ($wave[$ref] <= $wave[$blocker] && $pass < count($titles)) {
                        $wave[$ref] = $wave[$blocker] + 1;
                        $changed = true;
                    }
                }
            }
        }

        $order = array_flip(array_map('strval', array_keys($titles)));
        $refs = array_map('strval', array_keys($titles));
        usort($refs, static fn (string $a, string $b): int => [$wave[$a], $order[$a]] <=> [$wave[$b], $order[$b]]);

        $items = [];
        foreach ($refs as $i => $ref) {
            $items[] = [
                'ref' => $ref,
                'number' => $i + 1,
                'title' => $titles[$ref],
                'link' => $links[$ref],
                'blockedBy' => array_map('strval', array_keys($blockedBy[$ref] ?? [])),
            ];
        }

        return $items;
    }

    /**
     * @param list<array<string, mixed>> $dependencies model rows (from, to, fromTitle, toTitle)
     *
     * @return string the Mermaid source, or '' when there is no dependency
     */
    public function build(array $dependencies): string
    {
        $items = $this->items($dependencies);
        if ($items === []) {
            return '';
        }

        $numbers = [];
        foreach ($items as $item) {
            $numbers[$item['ref']] = $item['number'];
        }

        $lines = [self::INIT, 'flowchart LR'];
        foreach ($items as $item) {
            $lines[] = sprintf('    n%d["%d"]', $item['number'], $item['number']);
        }
        foreach ($items as $item) {
            foreach ($item['blockedBy'] as $blocker) {
                $lines[] = sprintf('    n%d --> n%d', $numbers[$blocker], $item['number']);
            }
        }

        return implode("\n", $lines)."\n";
    }
}
