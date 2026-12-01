<?php

declare(strict_types=1);

namespace App\Publication\Diagram\PlantUml;

/**
 * Mermaid sequenceDiagram to PlantUML: participants and actors, messages and their arrows, activations, notes, and
 * the loop/alt/opt/par/critical/break blocks. Anything else (rect, box, create, destroy, links) is not converted.
 */
final class SequenceDiagramConverter implements MermaidToPlantUmlConverterInterface
{
    private const ARROWS = ['-->>' => '-->', '->>' => '->', '--x' => '-->x', '-x' => '->x', '--)' => '-->>', '-)' => '->>', '-->' => '-->', '->' => '->'];
    private const BLOCKS = ['loop' => 'loop', 'alt' => 'alt', 'opt' => 'opt', 'par' => 'par', 'critical' => 'critical', 'break' => 'break'];

    public function supports(string $mermaid): bool
    {
        return preg_match('/\A\s*(?:---.*?---\s*)?sequenceDiagram\b/s', $mermaid) === 1;
    }

    public function convert(string $mermaid): string
    {
        $out = ['@startuml'];
        if (preg_match('/\A\s*---\s*(.*?)\s*---/s', $mermaid, $front) === 1) {
            if (preg_match('/^title:\s*(.+)$/m', $front[1], $t) === 1) {
                $out[] = 'title '.trim($t[1], " \t\"'");
            }
            $mermaid = (string) preg_replace('/\A\s*---.*?---/s', '', $mermaid, 1);
        }

        $arrows = implode('|', array_map('preg_quote', array_keys(self::ARROWS)));
        foreach (preg_split('/\R/', $mermaid) ?: [] as $raw) {
            $line = trim($raw);
            if ($line === '' || str_starts_with($line, '%%') || $line === 'sequenceDiagram') {
                continue;
            }
            if ($line === 'autonumber' || $line === 'end') {
                $out[] = $line;
            } elseif (preg_match('/^(participant|actor)\s+(\w+)(?:\s+as\s+(.+))?$/', $line, $m) === 1) {
                $out[] = isset($m[3]) ? sprintf('%s "%s" as %s', $m[1], $this->text($m[3]), $m[2]) : $m[1].' '.$m[2];
            } elseif (preg_match('/^(activate|deactivate)\s+(\w+)$/', $line, $m) === 1) {
                $out[] = $m[1].' '.$m[2];
            } elseif (preg_match('/^title\s+(.+)$/', $line, $m) === 1) {
                $out[] = 'title '.$this->text($m[1]);
            } elseif (preg_match('/^Note\s+(over|left of|right of)\s+([\w, ]+?)\s*:\s*(.*)$/i', $line, $m) === 1) {
                $out[] = sprintf('note %s %s : %s', strtolower($m[1]), preg_replace('/\s*,\s*/', ', ', $m[2]), $this->text($m[3]));
            } elseif (preg_match('/^(loop|alt|opt|par|critical|break)\b\s*(.*)$/', $line, $m) === 1) {
                $out[] = trim(self::BLOCKS[$m[1]].' '.$this->text($m[2]));
            } elseif (preg_match('/^(else|and|option)\b\s*(.*)$/', $line, $m) === 1) {
                $out[] = trim('else '.$this->text($m[2]));
            } elseif (preg_match('/^(\w+)\s*('.$arrows.')\s*([+-]?)(\w+)\s*:\s*(.*)$/', $line, $m) === 1) {
                $out[] = sprintf('%s %s %s : %s', $m[1], self::ARROWS[$m[2]], $m[4], $this->text($m[5]));
                if ($m[3] === '+') {
                    $out[] = 'activate '.$m[4];
                } elseif ($m[3] === '-') {
                    $out[] = 'deactivate '.$m[1];
                }
            } else {
                throw new UnsupportedMermaidException(sprintf('sequenceDiagram line not converted: %s', $line));
            }
        }
        $out[] = '@enduml';

        return implode("\n", $out)."\n";
    }

    /** Text of a message or a label: Mermaid's `<br/>` is a line break. */
    private function text(string $value): string
    {
        return trim((string) preg_replace('#<br\s*/?>#i', '\n', $value));
    }
}
