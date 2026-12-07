<?php

declare(strict_types=1);

namespace App\Component;

/**
 * One component of the list. A subtask names it (`component: <name>`); its other fields are used when the analysis is
 * published: the Confluence page it links to, the Jira component of the issue, and a label (Confluence page, Markdown).
 */
final class Component
{
    public function __construct(
        public readonly string $name,
        public readonly string $confluencePage = '',
        public readonly string $jiraComponent = '',
        public readonly string $label = '',
    ) {
    }

    /**
     * @return array{name: string, confluencePage?: string, jiraComponent?: string, label?: string}
     */
    public function toArray(): array
    {
        $out = ['name' => $this->name];
        foreach (['confluencePage' => $this->confluencePage, 'jiraComponent' => $this->jiraComponent, 'label' => $this->label] as $key => $value) {
            if ($value !== '') {
                $out[$key] = $value;
            }
        }

        return $out;
    }
}
