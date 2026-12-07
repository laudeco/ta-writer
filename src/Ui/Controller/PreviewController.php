<?php

declare(strict_types=1);

namespace App\Ui\Controller;

use App\Render\ContentConverter;
use App\Render\DocumentModelBuilder;
use App\Render\MarkdownRenderer;
use App\Render\Mermaid\MermaidRenderException;
use App\Render\Mermaid\MermaidRenderer;
use App\Ui\Form\FormDataNormalizer;
use App\Ui\Form\SchemaFormBuilder;
use App\Ui\Preview\PreviewDiagrams;
use App\Ui\Preview\SectionScope;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Live preview of the editor: the section being written (or the whole document), rendered by the same Markdown renderer
 * as the Markdown export, then turned into HTML. Nothing is validated, nothing is saved.
 */
final class PreviewController extends AbstractController
{
    public function __construct(
        private readonly SchemaFormBuilder $formBuilder,
        private readonly FormDataNormalizer $normalizer,
        private readonly DocumentModelBuilder $builder,
        private readonly MarkdownRenderer $renderer,
        private readonly ContentConverter $converter,
        private readonly MermaidRenderer $mermaid,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Form field `path`: `document`, `header` (project, author), `dependencies`, or the section as `epics.0`,
     * `epics.0.technicalStories.2`, `epics.0.technicalStories.2.subtasks.1` (kind and position, top to bottom).
     */
    #[Route('/editor/preview', name: 'ui_preview', methods: ['POST'])]
    public function preview(Request $request): Response
    {
        $raw = $request->request->all('data');
        $originalFormat = (string) $request->request->get('_format_original', 'markdown');
        $path = (string) $request->request->get('path', 'document');

        try {
            $scoped = SectionScope::for($raw, $path);
            if ($scoped === null) {
                return new Response('<p class="muted">This section is not in the document any more.</p>', Response::HTTP_OK, ['Content-Type' => 'text/html; charset=UTF-8']);
            }

            $document = $this->normalizer->normalize($scoped, $this->formBuilder->build(), $originalFormat);
            $markdown = $this->renderer->render($this->builder->build($document));
            if ($path === 'dependencies') {
                $markdown = $this->dependenciesOnly($markdown);
            } elseif (!in_array($path, ['document', 'header'], true)) {
                $markdown = $this->withoutHeader($markdown);
            }
            $html = PreviewDiagrams::placeholders($this->converter->toHtml($markdown, 'markdown'));
        } catch (\Throwable $e) {
            // the editor shows a warning and keeps the last preview: the trace goes to the log, not to the page
            $this->logger->error('Preview could not be generated', ['path' => $path, 'exception' => $e]);

            return new Response('Preview could not be generated: '.$this->firstLine($e->getMessage()), Response::HTTP_INTERNAL_SERVER_ERROR, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'no-store']);
        }

        return new Response($html, Response::HTTP_OK, ['Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    private function firstLine(string $message): string
    {
        return mb_substr(trim((string) strtok(trim($message), "\n")), 0, 200) ?: 'unknown error';
    }

    /**
     * One diagram of the preview, as a PNG rendered by mmdc (cached by the hash of its source). Called by the browser for
     * each placeholder, in the background: a slow rendering delays that one image only.
     */
    #[Route('/editor/preview/diagram', name: 'ui_preview_diagram', methods: ['POST'])]
    public function diagram(Request $request): Response
    {
        $source = (string) $request->request->get('source', '');
        if (trim($source) === '') {
            return new Response('The diagram is empty.', Response::HTTP_UNPROCESSABLE_ENTITY, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        try {
            $png = $this->mermaid->render($source);
        } catch (MermaidRenderException $e) {
            return new Response($e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        return new BinaryFileResponse($png, Response::HTTP_OK, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, max-age=3600']);
    }

    /**
     * The dependencies section (its table, its chart and its legend): from its heading up to the next section, the
     * components one that closes the document.
     */
    private function dependenciesOnly(string $markdown): string
    {
        $position = strrpos($markdown, "\n## Dependencies\n");
        if ($position === false) {
            return $markdown;
        }
        $section = substr($markdown, $position + 1);
        $next = strpos($section, "\n## ", 1);

        return $next === false ? $section : substr($section, 0, $next + 1);
    }

    /**
     * A section is shown without the title, the metadata and the table of contents of the document: from its first
     * section heading (the epic of the section comes first, for its context).
     */
    private function withoutHeader(string $markdown): string
    {
        if (preg_match('/^## (?!Contents$)/m', $markdown, $match, PREG_OFFSET_CAPTURE) === 1) {
            return substr($markdown, $match[0][1]);
        }

        return $markdown;
    }
}
