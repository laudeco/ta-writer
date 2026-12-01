<?php

declare(strict_types=1);

namespace App\Publication\Diagram\PlantUml;

/**
 * Mermaid classDiagram to PlantUML: classes with their members, stereotypes and generics, the relations with their
 * cardinalities and labels, notes, and the direction. Anything else (namespaces, styles, click) is not converted.
 */
final class ClassDiagramConverter implements MermaidToPlantUmlConverterInterface
{
    private const RELATION = '<\|\.\.|<\|--|\.\.\|>|--\|>|\*--|--\*|o--|--o|<--|-->|<\.\.|\.\.>|--|\.\.';
    private const KEYWORDS = ['interface' => 'interface', 'abstract' => 'abstract class', 'enumeration' => 'enum', 'enum' => 'enum'];

    public function supports(string $mermaid): bool
    {
        return preg_match('/\A\s*(?:---.*?---\s*)?classDiagram(?:-v2)?\b/s', $mermaid) === 1;
    }

    public function convert(string $mermaid): string
    {
        $title = null;
        if (preg_match('/\A\s*---\s*(.*?)\s*---/s', $mermaid, $front) === 1) {
            $title = preg_match('/^title:\s*(.+)$/m', $front[1], $t) === 1 ? trim($t[1], " \t\"'") : null;
            $mermaid = (string) preg_replace('/\A\s*---.*?---/s', '', $mermaid, 1);
        }

        /** @var array<string, array{generic: string, stereotype: string, members: list<string>, fill: string}> $classes */
        $classes = [];
        $relations = [];
        $notes = [];
        $direction = null;
        $open = null;

        foreach (preg_split('/\R/', $mermaid) ?: [] as $raw) {
            $line = trim($raw);
            if ($line === '' || str_starts_with($line, '%%') || preg_match('/^classDiagram(-v2)?$/', $line) === 1) {
                continue;
            }
            if ($open !== null) {
                if ($line === '}') {
                    $open = null;
                } elseif (preg_match('/^<<\s*(.+?)\s*>>$/', $line, $m) === 1) {
                    $classes[$open]['stereotype'] = $m[1];
                } else {
                    $classes[$open]['members'][] = $this->member($line);
                }
                continue;
            }
            if (preg_match('/^direction\s+(TB|LR)$/', $line, $m) === 1) {
                $direction = $m[1] === 'LR' ? 'left to right direction' : 'top to bottom direction';
            } elseif (preg_match('/^style\s+(\w+)\s+(.+)$/', $line, $m) === 1) {
                // only the fill is kept: PlantUML colours a class with `class X #fill`
                $this->declare($classes, $m[1]);
                $classes[$m[1]]['fill'] = preg_match('/fill:\s*(#[0-9a-fA-F]{3,8})/', $m[2], $f) === 1 ? $f[1] : '';
            } elseif (preg_match('/^(?:classDef|cssClass|click|link|callback)\b/', $line) === 1 || preg_match('/^class\s+[\w,]+\s+\w+$/', $line) === 1 && str_contains($line, ',')) {
                // styling and links have no meaning in the page: not converted, and not an error
                continue;
            } elseif (preg_match('/^class\s+([\w]+)(?:~([^~]*)~)?\s*(\{)?$/', $line, $m) === 1) {
                $this->declare($classes, $m[1], $m[2] ?? '');
                $open = ($m[3] ?? '') === '{' ? $m[1] : null;
            } elseif (preg_match('/^<<\s*(.+?)\s*>>\s+(\w+)$/', $line, $m) === 1) {
                $this->declare($classes, $m[2]);
                $classes[$m[2]]['stereotype'] = $m[1];
            } elseif (preg_match('/^note\s+for\s+(\w+)\s+"(.*)"$/', $line, $m) === 1) {
                $this->declare($classes, $m[1]);
                $notes[] = sprintf("note right of %s\n  %s\nend note", $m[1], str_replace('\n', "\n  ", $m[2]));
            } elseif (preg_match('/^note\s+"(.*)"$/', $line, $m) === 1) {
                $notes[] = sprintf("note as N%d\n  %s\nend note", count($notes) + 1, str_replace('\n', "\n  ", $m[1]));
            } elseif (preg_match('/^(\w+)\s*(?:"([^"]*)"\s*)?('.self::RELATION.')\s*(?:"([^"]*)"\s*)?(\w+)(?:\s*:\s*(.*))?$/', $line, $m) === 1) {
                $this->declare($classes, $m[1]);
                $this->declare($classes, $m[5]);
                $relations[] = trim(sprintf(
                    '%s %s%s %s%s%s',
                    $m[1],
                    $m[2] !== '' ? '"'.$m[2].'" ' : '',
                    $m[3],
                    $m[4] !== '' ? '"'.$m[4].'" ' : '',
                    $m[5],
                    isset($m[6]) && $m[6] !== '' ? ' : '.$m[6] : '',
                ));
            } elseif (preg_match('/^(\w+)\s*:\s*(.+)$/', $line, $m) === 1) {
                $this->declare($classes, $m[1]);
                $classes[$m[1]]['members'][] = $this->member($m[2]);
            } else {
                throw new UnsupportedMermaidException(sprintf('classDiagram line not converted: %s', $line));
            }
        }
        if ($open !== null) {
            throw new UnsupportedMermaidException(sprintf('classDiagram: the body of %s is not closed', $open));
        }

        $out = ['@startuml'];
        if ($title !== null && $title !== '') {
            $out[] = 'title '.$title;
        }
        if ($direction !== null) {
            $out[] = $direction;
        }
        foreach ($classes as $name => $class) {
            $out[] = $this->classBlock($name, $class);
        }
        array_push($out, ...$relations, ...$notes);
        $out[] = '@enduml';

        return implode("\n", $out)."\n";
    }

    /**
     * @param array<string, array{generic: string, stereotype: string, members: list<string>, fill: string}> $classes
     *
     * @return array{generic: string, stereotype: string, members: list<string>, fill: string}
     */
    private function declare(array &$classes, string $name, string $generic = ''): array
    {
        $classes[$name] ??= ['generic' => $generic, 'stereotype' => '', 'members' => [], 'fill' => ''];
        if ($generic !== '') {
            $classes[$name]['generic'] = $generic;
        }

        return $classes[$name];
    }

    /**
     * @param array{generic: string, stereotype: string, members: list<string>, fill: string} $class
     */
    private function classBlock(string $name, array $class): string
    {
        // the first word of a stereotype can name the kind (<<interface, vendor>>); the rest stays a stereotype
        $words = preg_split('/\s*,\s*|\s+/', $class['stereotype'], 2) ?: [''];
        $kind = self::KEYWORDS[strtolower($words[0])] ?? null;
        $keyword = $kind ?? 'class';
        $stereotype = $kind !== null ? trim($words[1] ?? '') : $class['stereotype'];
        $header = $keyword.' '.$name.($class['generic'] !== '' ? '<'.$class['generic'].'>' : '');
        if ($stereotype !== '') {
            $header .= ' <<'.$stereotype.'>>';
        }
        if ($class['fill'] !== '') {
            $header .= ' '.$class['fill'];
        }
        if ($class['members'] === []) {
            return $header;
        }

        return $header." {\n".implode("\n", array_map(static fn (string $m): string => '  '.$m, $class['members']))."\n}";
    }

    /** A member line: the `$` (static) and `*` (abstract) classifiers of Mermaid become PlantUML modifiers. */
    private function member(string $line): string
    {
        $line = (string) preg_replace('/~([^~]*)~/', '<$1>', $line);
        if (preg_match('/^(.*?)([$*])$/', $line, $m) === 1) {
            return ($m[2] === '$' ? '{static} ' : '{abstract} ').rtrim($m[1]);
        }

        return $line;
    }
}
