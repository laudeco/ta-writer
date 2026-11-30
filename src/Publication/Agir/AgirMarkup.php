<?php

declare(strict_types=1);

namespace App\Publication\Agir;

use League\CommonMark\CommonMarkConverter;

/**
 * Turns the Markdown of the analysis into what AGIR's editor accepts. AGIR does not read Markdown: a `code` or a **bold**
 * would show as typed. Only the editor's own tags come out: paragraphs, bold, italic, code, links, lists, preformatted
 * blocks. Headings become bold paragraphs, images are dropped (they are attached to the page instead), raw HTML is escaped.
 */
final class AgirMarkup
{
    private static ?CommonMarkConverter $converter = null;

    /**
     * A block of text: paragraphs, lists, code blocks.
     */
    public static function html(string $markdown): string
    {
        $html = self::convert($markdown);
        $html = (string) preg_replace('#<h[1-6][^>]*>(.*?)</h[1-6]>#s', '<p><strong>$1</strong></p>', $html);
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

    private static function convert(string $markdown): string
    {
        self::$converter ??= new CommonMarkConverter([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
        ]);
        $html = (string) self::$converter->convert(trim($markdown));

        return (string) preg_replace('#<img\b[^>]*>#i', '', $html);
    }
}
