<?php

declare(strict_types=1);

namespace App\Tests\Publication\Diagram;

use App\Publication\Diagram\PlantUml\SequenceDiagramConverter;
use App\Publication\Diagram\PlantUml\UnsupportedMermaidException;
use PHPUnit\Framework\TestCase;

final class SequenceDiagramConverterTest extends TestCase
{
    public function testConvertsParticipantsMessagesActivationsNotesAndBlocks(): void
    {
        $mermaid = <<<'MERMAID'
        sequenceDiagram
          participant C as Client
          actor U as User
          C->>+API: GET /orders
          API-->>-C: 200<br/>orders
          alt found
            API->>DB: select
          else missing
            API-)C: async
          end
          Note over C,API: done
        MERMAID;

        $plantuml = (new SequenceDiagramConverter())->convert($mermaid);

        self::assertSame(
            "@startuml\nparticipant \"Client\" as C\nactor \"User\" as U\nC -> API : GET /orders\nactivate API\n"
            ."API --> C : 200\\norders\ndeactivate API\nalt found\nAPI -> DB : select\nelse missing\nAPI ->> C : async\nend\n"
            ."note over C, API : done\n@enduml\n",
            $plantuml,
        );
    }

    public function testARectBlockIsNotConverted(): void
    {
        $this->expectException(UnsupportedMermaidException::class);

        (new SequenceDiagramConverter())->convert("sequenceDiagram\n  rect rgb(0,0,0)\n  A->>B: x\n  end");
    }
}
