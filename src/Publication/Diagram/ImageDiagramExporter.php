<?php

declare(strict_types=1);

namespace App\Publication\Diagram;

use App\Publication\Agir\EditorFormat;
use App\Render\Mermaid\MermaidRenderer;
use App\Render\Mermaid\MermaidRenderException;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * The diagram is rendered to a PNG (mermaid-cli), attached to the page and shown as an image.
 */
#[AutoconfigureTag('app.diagram_exporter')]
final class ImageDiagramExporter implements DiagramExporterInterface
{
    public function __construct(private readonly MermaidRenderer $mermaid)
    {
    }

    public function name(): string
    {
        return 'image';
    }

    public function export(Diagram $diagram, string $basename): DiagramExport
    {
        $filename = $basename.'.png';
        try {
            $png = $this->mermaid->render($diagram->content);
        } catch (MermaidRenderException $e) {
            return DiagramExport::failed(sprintf('%s: %s', $filename, $e->getMessage()));
        }

        return DiagramExport::attached(
            static fn (string $pageId): string => '<p>'.EditorFormat::attachedImage($pageId, $filename).'</p>',
            [['filename' => $filename, 'bytes' => (string) file_get_contents($png)]],
        );
    }
}
