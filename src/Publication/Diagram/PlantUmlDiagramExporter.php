<?php

declare(strict_types=1);

namespace App\Publication\Diagram;

use App\Publication\Agir\EditorFormat;
use App\Publication\Diagram\PlantUml\MermaidToPlantUmlConverterInterface;
use App\Publication\Diagram\PlantUml\UnsupportedMermaidException;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * The diagram is converted to PlantUML and written in the PlantUML macro of the page: nothing to attach, and the
 * diagram stays editable in Confluence. A diagram no converter handles is unsupported (see FallbackDiagramExporter).
 */
#[AutoconfigureTag('app.diagram_exporter')]
final class PlantUmlDiagramExporter implements DiagramExporterInterface
{
    /**
     * @param iterable<MermaidToPlantUmlConverterInterface> $converters
     */
    public function __construct(private readonly iterable $converters)
    {
    }

    public function name(): string
    {
        return 'plantuml';
    }

    public function export(Diagram $diagram, string $basename): DiagramExport
    {
        foreach ($this->converters as $converter) {
            if (!$converter->supports($diagram->content)) {
                continue;
            }
            try {
                return DiagramExport::inline('<p>'.EditorFormat::plantuml($converter->convert($diagram->content)).'</p>');
            } catch (UnsupportedMermaidException $e) {
                return DiagramExport::unsupported($e->getMessage());
            }
        }

        $type = strtok(trim($diagram->content), " \t\r\n");

        return DiagramExport::unsupported(sprintf('no PlantUML converter for a %s', $type !== false ? $type : 'diagram'));
    }
}
