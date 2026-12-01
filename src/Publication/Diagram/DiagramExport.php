<?php

declare(strict_types=1);

namespace App\Publication\Diagram;

/**
 * What an exporter makes of one diagram: the editor HTML to put in the page, and the files to attach to the page first.
 * The HTML is asked once the page exists (an attached image points to the id of its page); an export with no
 * attachment does not need the page, so it can go in the body before the page is written.
 */
final class DiagramExport
{
    /**
     * @param \Closure(string): string                          $html        the editor HTML, from the id of the page
     * @param list<array{filename: string, bytes: string}>      $attachments
     * @param list<string>                                      $warnings
     */
    private function __construct(
        private readonly bool $supported,
        private readonly \Closure $html,
        public readonly array $attachments,
        public readonly array $warnings,
        public readonly string $reason = '',
    ) {
    }

    /** HTML that stands alone in the page (a macro): nothing to attach. */
    public static function inline(string $html): self
    {
        return new self(true, static fn (): string => $html, [], []);
    }

    /**
     * HTML that points to files attached to the page.
     *
     * @param \Closure(string): string                     $html
     * @param list<array{filename: string, bytes: string}> $attachments
     */
    public static function attached(\Closure $html, array $attachments): self
    {
        return new self(true, $html, $attachments, []);
    }

    /** The exporter does not handle this diagram: another exporter may. */
    public static function unsupported(string $reason = ''): self
    {
        return new self(false, static fn (): string => '', [], [], $reason);
    }

    /** The exporter handles this diagram but could not write it: nothing goes in the page, and the reason is reported. */
    public static function failed(string $warning): self
    {
        return new self(true, static fn (): string => '', [], [$warning]);
    }

    public function withWarning(string $warning): self
    {
        return new self($this->supported, $this->html, $this->attachments, [...$this->warnings, $warning], $this->reason);
    }

    public function isSupported(): bool
    {
        return $this->supported;
    }

    public function needsPage(): bool
    {
        return $this->attachments !== [];
    }

    public function html(string $pageId): string
    {
        return ($this->html)($pageId);
    }
}
