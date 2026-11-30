<?php

declare(strict_types=1);

namespace App\Publication;

final class OptionDefinition
{
    /**
     * @param 'text'|'checkbox' $type a checkbox is sent as "1" when ticked, and is absent otherwise
     */
    public function __construct(
        public readonly string $name,
        public readonly string $label,
        public readonly bool $required = false,
        public readonly ?string $default = null,
        public readonly string $type = 'text',
    ) {
    }
}
