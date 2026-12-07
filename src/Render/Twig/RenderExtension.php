<?php

declare(strict_types=1);

namespace App\Render\Twig;

use App\Author\AuthorRepository;
use App\Component\ComponentRepository;
use App\Render\ContentConverter;
use App\Render\Mermaid\MermaidRenderer;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * Helpers used by the PDF and UI templates: text in the document format as HTML, mermaid as an image.
 */
final class RenderExtension extends AbstractExtension
{
    public function __construct(
        private readonly ContentConverter $converter,
        private readonly MermaidRenderer $mermaid,
        private readonly AuthorRepository $authors,
        private readonly ComponentRepository $components,
    ) {
    }

    public function getFilters(): array
    {
        return [new TwigFilter('content_html', fn (?string $content, string $format): string => $this->converter->toHtml((string) $content, $format), ['is_safe' => ['html']])];
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('mermaid_img', [$this, 'mermaidImage'], ['is_safe' => ['html']]),
            new TwigFunction('mermaid_inline', [$this, 'mermaidInline'], ['is_safe' => ['html']]),
            // the HTML a Quill editor starts from: checklists and tables in the form Quill reads
            // not marked safe: it goes into an attribute (data-html), so Twig escapes its quotes
            // the list of authors offered by the author dropdown: name and email, in order (the first one is the default)
            new TwigFunction('author_options', fn (): array => array_map(static fn ($a): array => ['name' => $a->name, 'email' => $a->email], $this->authors->all())),
            // the names of the components offered by the component dropdown of a subtask (Components page)
            new TwigFunction('component_options', fn (): array => array_map(static fn ($c): string => $c->name, $this->components->all())),
            new TwigFunction('rich_html', fn (?string $content, string $format): string => $this->converter->toEditorHtml((string) $content, $format)),
        ];
    }

    /**
     * An <img> of the rendered diagram, or the source in a block when mermaid is not available.
     */
    public function mermaidImage(string $source): string
    {
        try {
            $png = $this->mermaid->render($source);

            return sprintf('<img class="diagram" src="%s" alt="diagram">', htmlspecialchars($png, ENT_QUOTES));
        } catch (\Throwable $e) {
            return sprintf('<p class="warning">Diagram not rendered: %s</p><pre>%s</pre>', htmlspecialchars($e->getMessage()), htmlspecialchars($source));
        }
    }

    /**
     * Like mermaidImage(), for a browser: the PNG is embedded as a data URI, since the file path of the PDF image means nothing to it.
     */
    public function mermaidInline(string $source): string
    {
        try {
            $png = $this->mermaid->render($source);
            $bytes = file_get_contents($png);
            if ($bytes === false) {
                throw new \RuntimeException(sprintf('Cannot read %s', $png));
            }

            return sprintf('<img class="diagram" src="data:image/png;base64,%s" alt="diagram">', base64_encode($bytes));
        } catch (\Throwable $e) {
            return sprintf('<p class="warning">Diagram not rendered: %s</p><pre>%s</pre>', htmlspecialchars($e->getMessage()), htmlspecialchars($source));
        }
    }
}
