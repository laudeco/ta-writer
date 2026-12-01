<?php

declare(strict_types=1);

namespace App\Tests\Publication\Diagram;

use App\Publication\Diagram\Diagram;
use App\Publication\Diagram\DiagramExport;
use App\Publication\Diagram\DiagramExporterFactory;
use App\Publication\Diagram\DiagramExporterInterface;
use App\Publication\Diagram\FallbackDiagramExporter;
use App\Publication\Diagram\PlantUml\ClassDiagramConverter;
use App\Publication\Diagram\PlantUml\FlowchartConverter;
use App\Publication\Diagram\PlantUml\SequenceDiagramConverter;
use App\Publication\Diagram\PlantUmlDiagramExporter;
use PHPUnit\Framework\TestCase;

final class DiagramExportersTest extends TestCase
{
    public function testPlantUmlExporterWritesTheMacroWithNothingToAttach(): void
    {
        $export = $this->plantUml()->export(new Diagram('mermaid', "classDiagram\n  class A"), 'epic1-1');

        self::assertTrue($export->isSupported());
        self::assertFalse($export->needsPage());
        self::assertStringContainsString('data-macro-name="plantuml"', $export->html(''));
        self::assertStringContainsString('@startuml', $export->html(''));
    }

    public function testPlantUmlExporterDoesNotHandleAnotherTypeOrAnUnconvertibleLine(): void
    {
        $other = $this->plantUml()->export(new Diagram('mermaid', "erDiagram\n  A ||--o{ B : has"), 'd');
        $line = $this->plantUml()->export(new Diagram('mermaid', "classDiagram\n  namespace Shop {"), 'd');

        self::assertFalse($other->isSupported());
        self::assertSame('no PlantUML converter for a erDiagram', $other->reason);
        self::assertFalse($line->isSupported());
        self::assertStringContainsString('namespace Shop', $line->reason);
    }

    public function testFallbackWritesWhatTheChosenExporterDoesNotHandle(): void
    {
        $image = $this->exporter('image', DiagramExport::attached(static fn (string $id): string => "<img $id>", [['filename' => 'd.png', 'bytes' => 'x']]));
        $exporter = new FallbackDiagramExporter($this->plantUml(), $image);

        $handled = $exporter->export(new Diagram('mermaid', "classDiagram\n  class A"), 'd');
        $fallen = $exporter->export(new Diagram('mermaid', "erDiagram\n  A ||--o{ B : has"), 'd');

        self::assertFalse($handled->needsPage());
        self::assertTrue($fallen->needsPage());
        self::assertSame('<img 42>', $fallen->html('42'));
        self::assertSame(['d: not handled as plantuml (no PlantUML converter for a erDiagram), written as image'], $fallen->warnings);
    }

    public function testFactoryBuildsTheExporterTheConfigurationNames(): void
    {
        $image = $this->exporter('image', DiagramExport::inline('image'));
        $plantUml = $this->plantUml();

        self::assertSame($image, (new DiagramExporterFactory([$image, $plantUml], 'image', 'image'))->create());
        $chosen = (new DiagramExporterFactory([$image, $plantUml], 'plantuml', 'image'))->create();
        self::assertInstanceOf(FallbackDiagramExporter::class, $chosen);
        self::assertSame('plantuml', $chosen->name());
    }

    public function testFactoryNamesTheAvailableExportersWhenTheConfigurationIsWrong(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('app.diagram_export "svg" is not a diagram exporter. Available: image, plantuml.');

        (new DiagramExporterFactory([$this->exporter('image', DiagramExport::inline('')), $this->plantUml()], 'svg', 'image'))->create();
    }

    private function plantUml(): PlantUmlDiagramExporter
    {
        return new PlantUmlDiagramExporter([new ClassDiagramConverter(), new SequenceDiagramConverter(), new FlowchartConverter()]);
    }

    private function exporter(string $name, DiagramExport $export): DiagramExporterInterface
    {
        return new class($name, $export) implements DiagramExporterInterface {
            public function __construct(private readonly string $name, private readonly DiagramExport $export)
            {
            }

            public function name(): string
            {
                return $this->name;
            }

            public function export(Diagram $diagram, string $basename): DiagramExport
            {
                return $this->export;
            }
        };
    }
}
