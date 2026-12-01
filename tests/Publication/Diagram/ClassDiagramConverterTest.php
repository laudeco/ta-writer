<?php

declare(strict_types=1);

namespace App\Tests\Publication\Diagram;

use App\Publication\Diagram\PlantUml\ClassDiagramConverter;
use App\Publication\Diagram\PlantUml\UnsupportedMermaidException;
use PHPUnit\Framework\TestCase;

final class ClassDiagramConverterTest extends TestCase
{
    public function testSupportsOnlyClassDiagrams(): void
    {
        $converter = new ClassDiagramConverter();

        self::assertTrue($converter->supports("classDiagram\n  class A"));
        self::assertTrue($converter->supports("---\ntitle: T\n---\nclassDiagram\n  class A"));
        self::assertFalse($converter->supports("sequenceDiagram\n  A->>B: x"));
    }

    public function testConvertsClassesStereotypesMembersAndRelations(): void
    {
        $mermaid = <<<'MERMAID'
        ---
        title: class CrossBrandValidator
        ---
        classDiagram
          class AbstractBusinessValidator
          class FeatureToggleInterface {
            <<interface>>
          }
          class CrossBrandValidator {
            <<final>>
            +__invoke(ServiceOrderRequest) void
            -weCare WeCareService
            +build()$
          }
          AbstractBusinessValidator <|-- CrossBrandValidator
          CrossBrandValidator "1" --> "*" FeatureToggleInterface : uses
          note for CrossBrandValidator "Rule 3 appointment (401)"
        MERMAID;

        $plantuml = (new ClassDiagramConverter())->convert($mermaid);

        self::assertStringStartsWith("@startuml\ntitle class CrossBrandValidator\n", $plantuml);
        self::assertStringContainsString("interface FeatureToggleInterface\n", $plantuml);
        self::assertStringContainsString("class CrossBrandValidator <<final>> {\n  +__invoke(ServiceOrderRequest) void\n  -weCare WeCareService\n  {static} +build()\n}", $plantuml);
        self::assertStringContainsString('AbstractBusinessValidator <|-- CrossBrandValidator', $plantuml);
        self::assertStringContainsString('CrossBrandValidator "1" --> "*" FeatureToggleInterface : uses', $plantuml);
        self::assertStringContainsString("note right of CrossBrandValidator\n  Rule 3 appointment (401)\nend note", $plantuml);
        self::assertStringEndsWith("@enduml\n", $plantuml);
    }

    public function testGenericsAndMemberLinesOutsideABody(): void
    {
        $plantuml = (new ClassDiagramConverter())->convert("classDiagram\n  class Box~T~\n  Box : +List~T~ items\n  <<abstract>> Box");

        self::assertStringContainsString("abstract class Box<T> {\n  +List<T> items\n}", $plantuml);
    }

    public function testFreeStereotypesStyleFillAndIgnoredStyling(): void
    {
        $mermaid = "classDiagram\n  class Repo {\n    <<interface, vendor League>>\n    +find() X\n  }\n  class Svc {\n    <<existing, changed: v2>>\n  }\n"
            ."  style Svc fill:#d4f7d4,stroke:#2e7d32,color:#1b5e20\n  classDef green fill:#0f0\n  click Svc href \"http://x\"";

        $plantuml = (new ClassDiagramConverter())->convert($mermaid);

        self::assertStringContainsString("interface Repo <<vendor League>> {\n  +find() X\n}", $plantuml);
        self::assertStringContainsString('class Svc <<existing, changed: v2>> #d4f7d4', $plantuml);
    }

    public function testALineWithNoEquivalentIsNotConverted(): void
    {
        $this->expectException(UnsupportedMermaidException::class);

        (new ClassDiagramConverter())->convert("classDiagram\n  class A\n  namespace Shop {");
    }
}
