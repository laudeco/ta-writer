<?php

declare(strict_types=1);

namespace App\Publication\Diagram;

/**
 * Asks the chosen exporter first, and the fallback one for a diagram the chosen one does not handle.
 */
final class FallbackDiagramExporter implements DiagramExporterInterface
{
    public function __construct(
        private readonly DiagramExporterInterface $primary,
        private readonly DiagramExporterInterface $fallback,
    ) {
    }

    public function name(): string
    {
        return $this->primary->name();
    }

    public function export(Diagram $diagram, string $basename): DiagramExport
    {
        $export = $this->primary->export($diagram, $basename);
        if ($export->isSupported()) {
            return $export;
        }

        return $this->fallback->export($diagram, $basename)->withWarning(sprintf(
            '%s: not handled as %s%s, written as %s',
            $basename,
            $this->primary->name(),
            $export->reason !== '' ? ' ('.$export->reason.')' : '',
            $this->fallback->name(),
        ));
    }
}
