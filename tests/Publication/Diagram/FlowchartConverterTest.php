<?php

declare(strict_types=1);

namespace App\Tests\Publication\Diagram;

use App\Publication\Diagram\PlantUml\FlowchartConverter;
use App\Publication\Diagram\PlantUml\UnsupportedMermaidException;
use PHPUnit\Framework\TestCase;

final class FlowchartConverterTest extends TestCase
{
    public function testConvertsShapesEdgeLabelsAndSubgraphs(): void
    {
        $mermaid = <<<'MERMAID'
        flowchart LR
            A(["start"]) --> B["read it"]
            B --> L1
            subgraph L1 [for each line]
                C{"set?"} -- no --> K["kept"]
                C -- yes --> D[("db")]
                K -->|done| Z(["end"])
            end
            L1 --> Z
            style A fill:#fff
        MERMAID;

        self::assertSame(
            "@startuml\nleft to right direction\nrectangle \"start\" as A\nrectangle \"read it\" as B\n"
            ."rectangle \"for each line\" as L1 {\n  diamond \"set?\" as C\n  rectangle \"kept\" as K\n  database \"db\" as D\n  rectangle \"end\" as Z\n}\n"
            ."A --> B\nB --> L1\nC --> K : no\nC --> D : yes\nK --> Z : done\nL1 --> Z\n@enduml\n",
            (new FlowchartConverter())->convert($mermaid),
        );
    }

    public function testALabelWithoutSpaceAfterTheDashesIsRead(): void
    {
        $plantuml = (new FlowchartConverter())->convert("flowchart TD\n  J --Yes --> OK");

        self::assertStringContainsString('J --> OK : Yes', $plantuml);
    }

    public function testAChainAndTheLineBreakOfALabel(): void
    {
        $plantuml = (new FlowchartConverter())->convert("graph TD\n  A[\"one<br/>two\"] --> B --> C");

        self::assertStringContainsString('rectangle "one\ntwo" as A', $plantuml);
        self::assertStringContainsString("A --> B\nB --> C", $plantuml);
    }

    public function testAmpersandBetweenNodesIsNotConverted(): void
    {
        $this->expectException(UnsupportedMermaidException::class);

        (new FlowchartConverter())->convert("flowchart TD\n  A & B --> C");
    }
}
