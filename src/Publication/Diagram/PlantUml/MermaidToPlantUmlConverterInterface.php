<?php

declare(strict_types=1);

namespace App\Publication\Diagram\PlantUml;

/**
 * Converts one type of Mermaid diagram to PlantUML. To handle a new type: implement this interface (it is tagged
 * app.mermaid_to_plantuml by autoconfiguration); PlantUmlDiagramExporter picks the first converter that supports it.
 */
interface MermaidToPlantUmlConverterInterface
{
    public function supports(string $mermaid): bool;

    /**
     * @return string the whole PlantUML source, from @startuml to @enduml
     *
     * @throws UnsupportedMermaidException when a line of the source cannot be converted
     */
    public function convert(string $mermaid): string;
}
