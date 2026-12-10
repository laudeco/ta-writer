<?php

declare(strict_types=1);

namespace App\Publication\Agir;

use League\CommonMark\GithubFlavoredMarkdownConverter;

/**
 * Turns the Markdown of the analysis into what AGIR's editor accepts. AGIR does not read Markdown: a `code` or a **bold**
 * would show as typed. Only the editor's own tags come out: paragraphs, bold, italic, code, links, lists, preformatted
 * blocks. Headings become bold paragraphs, images are dropped (they are attached to the page instead), raw HTML is escaped.
 */
final class AgirMarkup
{
    private static ?GithubFlavoredMarkdownConverter $converter = null;

    /**
     * A block of text: paragraphs, lists, code blocks.
     */
    public static function html(string $markdown): string
    {
        $html = self::convert($markdown);
        $html = (string) preg_replace('#<h[1-6][^>]*>(.*?)</h[1-6]>#s', '<p><strong>$1</strong></p>', $html);
        $html = self::editorTables($html);
        $html = self::taskBoxes($html);
        $html = (string) preg_replace('#<pre[^>]*>\s*<code[^>]*>#', '<pre>', $html);
        $html = (string) preg_replace('#</code>\s*</pre>#', '</pre>', $html);

        return trim($html);
    }

    /**
     * A short text on one line (a cell, a title): its inline formatting, without the paragraph around it.
     */
    public static function inline(string $markdown): string
    {
        $html = trim(self::html($markdown));
        if (preg_match('#^<p>(.*)</p>$#s', $html, $m) === 1 && !str_contains($m[1], '</p>')) {
            return $m[1];
        }

        return $html;
    }

    /**
     * GFM tables become the editor's table layout (same classes as EditorFormat::table), without alignment attributes.
     */
    private static function editorTables(string $html): string
    {
        $html = (string) preg_replace('#</?(?:thead|tbody)>#', '', $html);
        $html = (string) preg_replace('#<table[^>]*>#', '<table class="wrapped confluenceTable"><tbody>', $html);
        $html = (string) preg_replace('#<th\b[^>]*>#', '<th class="confluenceTh">', $html);
        $html = (string) preg_replace('#<td\b[^>]*>#', '<td class="confluenceTd">', $html);

        return (string) preg_replace('#</table>#', '</tbody></table>', $html);
    }

    /**
     * AGIR has no checkbox in a list item: a task becomes a bullet starting with a box (unchecked or checked).
     */
    private static function taskBoxes(string $html): string
    {
        return (string) preg_replace_callback(
            '#<input\b([^>]*)type="checkbox"([^>]*)/?>\s*#',
            static fn (array $m): string => str_contains($m[1].$m[2], 'checked') ? "\u{2611} " : "\u{2610} ",
            $html,
        );
    }

    private static function convert(string $markdown): string
    {
        self::$converter ??= new GithubFlavoredMarkdownConverter([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
        ]);
        $html = (string) self::$converter->convert(trim($markdown));

        return (string) preg_replace('#<img\b[^>]*>#i', '', $html);
    }
}
