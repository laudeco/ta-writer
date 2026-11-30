<?php

declare(strict_types=1);

namespace App\Publication\Agir;

/**
 * The template page of each kind of node: an epic, a technical story and a subtask have their own layout, so their
 * pages are cloned from their own template. The defaults come from the parameters of the application.
 */
final class AgirTemplates
{
    public function __construct(
        private readonly string $epic,
        private readonly string $technicalStory,
        private readonly string $subtask,
    ) {
    }

    /**
     * @return array<string, string> template page id by node kind (TaPageContent::KIND_*)
     */
    public function toArray(): array
    {
        return [
            TaPageContent::KIND_EPIC => $this->epic,
            TaPageContent::KIND_TECHNICAL_STORY => $this->technicalStory,
            TaPageContent::KIND_SUBTASK => $this->subtask,
        ];
    }
}
