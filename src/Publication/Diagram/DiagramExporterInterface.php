<?php

declare(strict_types=1);

namespace App\Publication\Diagram;

/**
 * A way to write a diagram in an AGIR page (an attached image, a PlantUML macro, ...). To add one: implement this
 * interface and tag the class with #[AutoconfigureTag('app.diagram_exporter')]; it is then chosen by its name() in
 * the app.diagram_export parameter of config/services.yaml. Nothing else changes.
 */
interface DiagramExporterInterface
{
    /** The value of app.diagram_export that selects this exporter. */
    public function name(): string;

    /**
     * @param string $basename the name of the diagram in its page, without extension (for the files it attaches)
     *
     * @return DiagramExport unsupported() when this exporter cannot write this diagram (another one may)
     */
    public function export(Diagram $diagram, string $basename): DiagramExport;
}
