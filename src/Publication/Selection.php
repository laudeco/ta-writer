<?php

declare(strict_types=1);

namespace App\Publication;

/**
 * What a publication writes, by node: the nodes chosen, and their parents, which are always written with them (a sub-task
 * is written under its technical story, which is under its epic). An empty selection means the whole document.
 *
 * A node is named by its JSON path: /epics/0, /epics/0/technicalStories/1, /epics/0/technicalStories/1/subtasks/2.
 */
final class Selection
{
    /**
     * @param array<string, true> $chosen  the nodes chosen
     * @param array<string, true> $parents the parents of the chosen nodes
     */
    private function __construct(
        private readonly bool $all,
        private readonly array $chosen,
        private readonly array $parents,
    ) {
    }

    public static function all(): self
    {
        return new self(true, [], []);
    }

    /**
     * The option value: the paths separated by commas. An empty value is the whole document.
     *
     * @param array<string, mixed> $document
     *
     * @throws \InvalidArgumentException when a path is not a node of the document
     */
    public static function fromOption(string $value, array $document): self
    {
        $paths = array_values(array_filter(array_map('trim', explode(',', $value)), static fn (string $p): bool => $p !== ''));
        if ($paths === []) {
            return self::all();
        }

        $chosen = [];
        $parents = [];
        foreach ($paths as $path) {
            if (!self::exists($path, $document)) {
                throw new \InvalidArgumentException(sprintf('Unknown node: %s', $path));
            }
            $chosen[$path] = true;
            foreach (self::ancestorsOf($path) as $ancestor) {
                $parents[$ancestor] = true;
            }
        }
        foreach (array_keys($chosen) as $path) {
            unset($parents[$path]);
        }

        return new self(false, $chosen, $parents);
    }

    public function isAll(): bool
    {
        return $this->all;
    }

    /**
     * The paths chosen, as written by the user (the parents are not listed: they follow from them).
     *
     * @return list<string>
     */
    public function chosenPaths(): array
    {
        return array_map('strval', array_keys($this->chosen));
    }

    /**
     * Whether the node is written: chosen, or a parent of a chosen node.
     */
    public function includes(string $path): bool
    {
        return $this->all || isset($this->chosen[$path]) || isset($this->parents[$path]);
    }

    /**
     * 'selected', 'parent' (written because a node under it is chosen) or 'skipped'.
     */
    public function reason(string $path): string
    {
        if ($this->all || isset($this->chosen[$path])) {
            return 'selected';
        }

        return isset($this->parents[$path]) ? 'parent' : 'skipped';
    }

    /**
     * @return list<string> the path of the node, then of its parents (technical story, epic)
     */
    private static function ancestorsOf(string $path): array
    {
        $segments = explode('/', ltrim($path, '/'));
        $ancestors = [];
        for ($count = count($segments) - 2; $count >= 2; $count -= 2) {
            $ancestors[] = '/'.implode('/', array_slice($segments, 0, $count));
        }

        return $ancestors;
    }

    /**
     * @param array<string, mixed> $document
     */
    private static function exists(string $path, array $document): bool
    {
        $segments = explode('/', ltrim($path, '/'));
        $node = $document;
        for ($i = 0; $i < count($segments); $i += 2) {
            $kind = $segments[$i];
            $index = $segments[$i + 1] ?? null;
            $allowed = ['epics', 'technicalStories', 'subtasks'];
            if (!in_array($kind, $allowed, true) || $index === null || !ctype_digit($index)) {
                return false;
            }
            $items = $node[$kind] ?? null;
            if (!is_array($items) || !array_key_exists((int) $index, $items)) {
                return false;
            }
            $node = $items[(int) $index];
            if (!is_array($node)) {
                return false;
            }
        }

        return count($segments) >= 2 && count($segments) % 2 === 0;
    }

    /**
     * The lines of a dry run, without the nodes that are not selected: they are counted in one line instead.
     *
     * @param list<string> $lines
     *
     * @return list<string>
     */
    public static function writtenOnly(array $lines): array
    {
        $kept = array_values(array_filter($lines, static fn (string $line): bool => !str_contains($line, 'not selected, skipped')));
        $skipped = count($lines) - count($kept);
        if ($skipped > 0) {
            $kept[] = sprintf('%d not selected: not written', $skipped);
        }

        return $kept;
    }
}
