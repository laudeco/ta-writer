<?php

declare(strict_types=1);

namespace App\Publication\Agir;

/**
 * The body of the "<project> - Dependencies" page, in the editor format of AGIR (a table, never Markdown): one row per
 * dependency, the blocking item then the item it blocks. An item whose page is written is a link to that page, any other
 * is plain text.
 */
final class DependenciesPage
{
    /**
     * @param list<array<string, mixed>> $dependencies model rows (fromTitle, toTitle, fromLink, toLink)
     */
    public static function html(array $dependencies, string $space): string
    {
        if ($dependencies === []) {
            return EditorFormat::paragraph('No dependency.');
        }

        return EditorFormat::table(
            ['Blocker', 'Blocks'],
            array_map(
                static fn (array $dep): array => [
                    self::item((string) $dep['fromTitle'], $dep['fromLink'] ?? null, $space),
                    self::item((string) $dep['toTitle'], $dep['toLink'] ?? null, $space),
                ],
                $dependencies,
            ),
        );
    }

    private static function item(string $title, mixed $link, string $space): string
    {
        if (is_string($link) && preg_match('#/pages/(\d+)#', $link, $m) === 1) {
            return EditorFormat::pageLink($space, $m[1], $title);
        }

        return EditorFormat::plain($title);
    }
}
