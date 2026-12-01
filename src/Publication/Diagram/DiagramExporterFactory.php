<?php

declare(strict_types=1);

namespace App\Publication\Diagram;

/**
 * Builds the exporter the configuration names: app.diagram_export, with app.diagram_export_fallback for what it does
 * not handle. The exporters are every service tagged app.diagram_exporter, found by their name().
 */
final class DiagramExporterFactory
{
    /**
     * @param iterable<DiagramExporterInterface> $exporters
     */
    public function __construct(
        private readonly iterable $exporters,
        private readonly string $selected,
        private readonly string $fallback,
    ) {
    }

    public function create(): DiagramExporterInterface
    {
        $byName = [];
        foreach ($this->exporters as $exporter) {
            $byName[$exporter->name()] = $exporter;
        }
        $primary = $this->named($byName, 'app.diagram_export', $this->selected);
        if ($this->fallback === '' || $this->fallback === $this->selected) {
            return $primary;
        }

        return new FallbackDiagramExporter($primary, $this->named($byName, 'app.diagram_export_fallback', $this->fallback));
    }

    /**
     * @param array<string, DiagramExporterInterface> $byName
     */
    private function named(array $byName, string $parameter, string $name): DiagramExporterInterface
    {
        return $byName[$name] ?? throw new \InvalidArgumentException(sprintf(
            '%s "%s" is not a diagram exporter. Available: %s.',
            $parameter,
            $name,
            implode(', ', array_keys($byName)),
        ));
    }
}
