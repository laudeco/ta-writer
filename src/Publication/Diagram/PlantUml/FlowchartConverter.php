<?php

declare(strict_types=1);

namespace App\Publication\Diagram\PlantUml;

/**
 * Mermaid flowchart/graph to PlantUML (the deployment-diagram elements, which take arrows between any two of them):
 * rectangles for the boxes, diamonds for the decisions, databases for the cylinders, a rectangle with a body for a
 * subgraph. Edges keep their label and their style (solid, dotted, open). Styling lines (style, classDef, linkStyle,
 * click) are not converted. `&` between nodes and a node declared twice with two shapes are not converted.
 */
final class FlowchartConverter implements MermaidToPlantUmlConverterInterface
{
    private const NODE = '/\G\s*([A-Za-z_]\w*)(?:(\(\[|\[\(|\(\(|\[|\(|\{)\s*(?:"([^"]*)"|([^\]\)\}"]*?))\s*(\]\)|\)\]|\)\)|\]|\)|\}))?/';
    private const EDGE = '/\G\s*(?:--(?![->])\s*([^-\s][^>]*?)\s*-->|--(?![->])\s*([^-\s][^>]*?)\s*---|-\.\s*(.+?)\s*\.->|(-->|---|-\.->|-\.-|==>|~~~)(?:\s*\|\s*(?:"([^"]*)"|([^|]*?))\s*\|)?)/';
    private const ARROWS = ['-->' => '-->', '---' => '--', '-.->' => '..>', '-.-' => '..', '==>' => '-->', '~~~' => '-[hidden]->'];

    public function supports(string $mermaid): bool
    {
        return preg_match('/\A\s*(?:---.*?---\s*)?(?:flowchart|graph)\b/s', $mermaid) === 1;
    }

    public function convert(string $mermaid): string
    {
        $title = null;
        if (preg_match('/\A\s*---\s*(.*?)\s*---/s', $mermaid, $front) === 1) {
            $title = preg_match('/^title:\s*(.+)$/m', $front[1], $t) === 1 ? trim($t[1], " \t\"'") : null;
            $mermaid = (string) preg_replace('/\A\s*---.*?---/s', '', $mermaid, 1);
        }
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/', $mermaid) ?: []), static fn (string $l): bool => $l !== '' && !str_starts_with($l, '%%')));

        $direction = null;
        if (preg_match('/^(?:flowchart|graph)\s*(TB|TD|BT|LR|RL)?\s*;?$/', (string) array_shift($lines), $m) === 1) {
            $direction = ($m[1] ?? '') === 'LR' || ($m[1] ?? '') === 'RL' ? 'left to right direction' : null;
        }

        // a subgraph can be named by an edge before its own lines: its id is known first
        $subgraphs = [];
        foreach ($lines as $line) {
            if (preg_match('/^subgraph\s+(\w+)/', $line, $m) === 1) {
                $subgraphs[$m[1]] = true;
            }
        }

        $out = ['@startuml'];
        if ($title !== null && $title !== '') {
            $out[] = 'title '.$title;
        }
        if ($direction !== null) {
            $out[] = $direction;
        }
        $declared = [];
        $edges = [];
        $depth = 0;
        foreach ($lines as $line) {
            $line = rtrim($line, ';');
            if (preg_match('/^subgraph\s+(\w+)\s*(?:\[\s*"?([^\]"]*)"?\s*\])?$/', $line, $m) === 1) {
                $out[] = str_repeat('  ', $depth).sprintf('rectangle "%s" as %s {', $this->text(($m[2] ?? '') !== '' ? $m[2] : $m[1]), $m[1]);
                ++$depth;
            } elseif (preg_match('/^subgraph\s+(.+)$/', $line, $m) === 1) {
                $id = 'sg'.(count($subgraphs) + 1 + $depth);
                $subgraphs[$id] = true;
                $out[] = str_repeat('  ', $depth).sprintf('rectangle "%s" as %s {', $this->text(trim($m[1], '"')), $id);
                ++$depth;
            } elseif ($line === 'end') {
                if ($depth === 0) {
                    throw new UnsupportedMermaidException('flowchart: "end" without a subgraph');
                }
                --$depth;
                $out[] = str_repeat('  ', $depth).'}';
            } elseif (preg_match('/^(?:style|classDef|class|linkStyle|click|link|callback)\b/', $line) === 1 || preg_match('/^direction\b/', $line) === 1) {
                continue;
            } else {
                $this->statement($line, $subgraphs, $declared, $out, $edges, $depth);
            }
        }
        if ($depth !== 0) {
            throw new UnsupportedMermaidException('flowchart: a subgraph is not closed');
        }
        array_push($out, ...$edges);
        $out[] = '@enduml';

        return implode("\n", $out)."\n";
    }

    /**
     * One statement: a node, or a chain of nodes and edges (A --> B -- text --> C).
     *
     * @param array<string, true>   $subgraphs
     * @param array<string, string> $declared  id => shape
     * @param list<string>          $out
     * @param list<string>          $edges
     */
    private function statement(string $line, array $subgraphs, array &$declared, array &$out, array &$edges, int $depth): void
    {
        $offset = 0;
        $previous = null;
        $length = strlen($line);
        while ($offset < $length) {
            if (preg_match(self::NODE, $line, $n, PREG_OFFSET_CAPTURE, $offset) !== 1 || $n[0][1] !== $offset) {
                throw new UnsupportedMermaidException(sprintf('flowchart line not converted: %s', $line));
            }
            $offset += strlen($n[0][0]);
            $id = $n[1][0];
            if (!isset($subgraphs[$id])) {
                $this->declare($declared, $out, $id, $n[2][0] ?? '', ($n[3][0] ?? '') !== '' ? $n[3][0] : ($n[4][0] ?? ''), $depth);
            }
            if ($previous !== null) {
                $edges[] = $this->edge($previous['id'], $previous['op'], $id);
            }
            if (preg_match('/\G\s*/', $line, $sp, 0, $offset) === 1) {
                $offset += strlen($sp[0]);
            }
            if ($offset >= $length) {
                return;
            }
            if (str_starts_with(substr($line, $offset), '&')) {
                throw new UnsupportedMermaidException(sprintf('flowchart line not converted (&): %s', $line));
            }
            if (preg_match(self::EDGE, $line, $e, PREG_OFFSET_CAPTURE, $offset) !== 1 || $e[0][1] !== $offset) {
                throw new UnsupportedMermaidException(sprintf('flowchart line not converted: %s', $line));
            }
            $offset += strlen($e[0][0]);
            $label = ($e[1][0] ?? '') !== '' ? $e[1][0] : (($e[2][0] ?? '') !== '' ? $e[2][0] : (($e[3][0] ?? '') !== '' ? $e[3][0] : (($e[5][0] ?? '') !== '' ? $e[5][0] : ($e[6][0] ?? ''))));
            $arrow = ($e[4][0] ?? '') !== '' ? $e[4][0] : (($e[3][0] ?? '') !== '' ? '-.->' : (($e[2][0] ?? '') !== '' ? '---' : '-->'));
            $previous = ['id' => $id, 'op' => ['arrow' => $arrow, 'label' => trim($label)]];
        }
    }

    /**
     * @param array<string, string> $declared
     * @param list<string>          $out
     */
    private function declare(array &$declared, array &$out, string $id, string $open, string $label, int $depth): void
    {
        if (isset($declared[$id]) && $open === '') {
            return;
        }
        if (isset($declared[$id])) {
            // the first shape given wins: a node written again with a shape is the same node
            return;
        }
        $declared[$id] = $open;
        $keyword = match ($open) {
            '{' => 'diamond',
            '[(' => 'database',
            '((' => 'circle',
            default => 'rectangle',
        };
        $text = $this->text($label !== '' ? $label : $id);
        $out[] = str_repeat('  ', $depth).sprintf('%s "%s" as %s', $keyword, $text, $id);
    }

    /**
     * @param array{arrow: string, label: string} $op
     */
    private function edge(string $from, array $op, string $to): string
    {
        return sprintf('%s %s %s%s', $from, self::ARROWS[$op['arrow']] ?? '-->', $to, $op['label'] !== '' ? ' : '.$this->text($op['label']) : '');
    }

    /** A label in double quotes: Mermaid's `<br/>` is a line break, a quote becomes an apostrophe. */
    private function text(string $value): string
    {
        return trim(str_replace('"', "'", (string) preg_replace('#<br\s*/?>#i', '\n', $value)));
    }
}
