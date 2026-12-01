<?php

declare(strict_types=1);

namespace App\Publication\Diagram\PlantUml;

/**
 * The Mermaid source uses something that has no PlantUML equivalent here: the diagram is not converted.
 */
final class UnsupportedMermaidException extends \RuntimeException
{
}
