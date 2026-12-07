<?php

declare(strict_types=1);

namespace App\Validation\Rule;

use App\Component\ComponentRepository;
use App\Validation\RuleInterface;
use App\Validation\Violation;

/**
 * A subtask that names a component the list of components does not know (any more) is reported. It is a warning: the
 * name is still written as it is, without link, label or Jira component.
 */
final class ComponentKnownRule implements RuleInterface
{
    public function __construct(private readonly ComponentRepository $components)
    {
    }

    public function check(array $document): array
    {
        $violations = [];
        foreach ($document['epics'] ?? [] as $e => $epic) {
            foreach ($epic['technicalStories'] ?? [] as $t => $ts) {
                foreach ($ts['subtasks'] ?? [] as $s => $sub) {
                    $name = is_string($sub['component'] ?? null) ? trim($sub['component']) : '';
                    if ($name !== '' && $this->components->find($name) === null) {
                        $violations[] = new Violation(
                            'component-known',
                            "/epics/$e/technicalStories/$t/subtasks/$s/component",
                            sprintf('The component "%s" is not in the list of components: it is written as it is, without link, label or Jira component.', $name),
                            'warning',
                        );
                    }
                }
            }
        }

        return $violations;
    }
}
