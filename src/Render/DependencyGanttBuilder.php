<?php

declare(strict_types=1);

namespace App\Render;

/**
 * The dependencies of a document as a Mermaid Gantt: every item takes one step, and starts after the items that block it.
 *
 * The document carries no estimate, so the chart shows the order (what can start together, what waits) and not dates:
 * the calendar is a fixed, arbitrary one and its axis counts steps.
 */
final class DependencyGanttBuilder
{
    /**
     * @param list<array<string, mixed>> $dependencies model rows (from, to, fromTitle, toTitle)
     *
     * @return string the Mermaid source, or '' when there is no dependency
     */
    public function build(array $dependencies): string
    {
        $titles = [];
        $blockedBy = [];
        foreach ($dependencies as $dep) {
            $from = (string) $dep['from'];
            $to = (string) $dep['to'];
            $titles[$from] ??= (string) ($dep['fromTitle'] ?? $from);
            $titles[$to] ??= (string) ($dep['toTitle'] ?? $to);
            $blockedBy[$from] ??= [];
            $blockedBy[$to][$from] = true;
        }
        if ($titles === []) {
            return '';
        }

        $ids = [];
        foreach (array_keys($titles) as $i => $ref) {
            $ids[$ref] = 't'.($i + 1);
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

        $lines = [
            'gantt',
            '    title Dependency order (one step per item, no estimate)',
            '    dateFormat YYYY-MM-DD',
            '    axisFormat %e',
            '    tickInterval 1day',
            '    todayMarker off',
        ];
        $byWave = [];
        foreach ($wave as $ref => $w) {
            $byWave[$w][] = $ref;
        }
        ksort($byWave);
        foreach ($byWave as $w => $refs) {
            $lines[] = sprintf('    section Step %d', $w + 1);
            foreach ($refs as $ref) {
                $after = array_map(static fn (string $b): string => $ids[$b], array_keys($blockedBy[$ref] ?? []));
                $start = $after === [] ? '2000-01-01' : 'after '.implode(' ', $after);
                $lines[] = sprintf('    %s :%s, %s, 1d', $this->label($titles[$ref]), $ids[$ref], $start);
            }
        }

        return implode("\n", $lines)."\n";
    }

    /** Mermaid reads ":" and ";" of a task name as separators, and "#" as the start of a comment. */
    private function label(string $title): string
    {
        $label = trim((string) preg_replace('/\s+/', ' ', str_replace([':', ';', '#', '`'], ['-', ',', 'n°', ''], $title)));

        return $label !== '' ? $label : 'item';
    }
}
