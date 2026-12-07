<?php

declare(strict_types=1);

namespace App\Component;

use App\Storage\AtomicFileWriter;

/**
 * The list of components, kept in one local JSON file. A component is identified by its name, which is unique in the
 * list (the case does not count). A missing or unreadable file is an empty list: the first component creates the file.
 */
final class ComponentRepository
{
    public function __construct(
        private readonly string $path,
        private readonly AtomicFileWriter $writer,
    ) {
    }

    /**
     * @return list<Component>
     */
    public function all(): array
    {
        if (!is_file($this->path)) {
            return [];
        }
        $rows = json_decode((string) file_get_contents($this->path), true);
        if (!is_array($rows)) {
            return [];
        }

        $components = [];
        foreach ($rows as $row) {
            if (is_array($row) && is_string($row['name'] ?? null)) {
                $components[] = new Component(
                    $row['name'],
                    is_string($row['confluencePage'] ?? null) ? $row['confluencePage'] : '',
                    is_string($row['jiraComponent'] ?? null) ? $row['jiraComponent'] : '',
                    is_string($row['label'] ?? null) ? $row['label'] : '',
                );
            }
        }

        return $components;
    }

    public function find(string $name): ?Component
    {
        foreach ($this->all() as $component) {
            if (strcasecmp($component->name, trim($name)) === 0) {
                return $component;
            }
        }

        return null;
    }

    /**
     * The component a subtask names, as the exports use it: the name (as the list writes it) and what the list knows of
     * it, empty values being null. A name that is not in the list gives the name alone.
     *
     * @return array{name: string, confluencePage: ?string, jiraComponent: ?string, label: ?string}|null null when there is no name
     */
    public function resolve(mixed $name): ?array
    {
        $name = is_string($name) ? trim($name) : '';
        if ($name === '') {
            return null;
        }
        $known = $this->find($name);

        return [
            'name' => $known->name ?? $name,
            'confluencePage' => ($known->confluencePage ?? '') !== '' ? $known->confluencePage : null,
            'jiraComponent' => ($known->jiraComponent ?? '') !== '' ? $known->jiraComponent : null,
            'label' => ($known->label ?? '') !== '' ? $known->label : null,
        ];
    }

    /**
     * @throws \InvalidArgumentException when the component is invalid or its name is already in the list
     */
    public function add(Component $component): void
    {
        $components = $this->all();
        $this->assertValid($component, $components, null);
        $components[] = $component;
        $this->save($components);
    }

    /**
     * Replaces the component of this name. The name itself may change, if the new one is free.
     *
     * @throws \InvalidArgumentException when the new values are invalid or the name is taken by another component
     */
    public function update(string $name, Component $component): void
    {
        $components = $this->all();
        $index = $this->indexOf($components, $name);
        if ($index === null) {
            throw new \InvalidArgumentException(sprintf('No component named %s.', $name));
        }
        $this->assertValid($component, $components, $index);
        $components[$index] = $component;
        $this->save($components);
    }

    public function remove(string $name): bool
    {
        $components = $this->all();
        $index = $this->indexOf($components, $name);
        if ($index === null) {
            return false;
        }
        array_splice($components, $index, 1);
        $this->save($components);

        return true;
    }

    /**
     * @param list<Component> $components
     */
    private function indexOf(array $components, string $name): ?int
    {
        foreach ($components as $i => $component) {
            if (strcasecmp($component->name, trim($name)) === 0) {
                return $i;
            }
        }

        return null;
    }

    /**
     * @param list<Component> $components the list as it is, without the component being checked when $ignore is its position
     */
    private function assertValid(Component $component, array $components, ?int $ignore): void
    {
        if (trim($component->name) === '') {
            throw new \InvalidArgumentException('The name of a component is required.');
        }
        if ($component->label !== '' && preg_match('/\s/u', $component->label) === 1) {
            throw new \InvalidArgumentException(sprintf('The label "%s" must not contain a space.', $component->label));
        }
        if ($component->confluencePage !== '' && preg_match('#^https?://\S+$#i', $component->confluencePage) !== 1) {
            throw new \InvalidArgumentException(sprintf('"%s" is not the address (http or https) of a Confluence page.', $component->confluencePage));
        }
        foreach ($components as $i => $existing) {
            if ($i !== $ignore && strcasecmp($existing->name, $component->name) === 0) {
                throw new \InvalidArgumentException(sprintf('A component named %s is already in the list.', $component->name));
            }
        }
    }

    /**
     * @param list<Component> $components
     */
    private function save(array $components): void
    {
        $rows = array_map(static fn (Component $component): array => $component->toArray(), $components);
        $this->writer->write($this->path, (string) json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
    }
}
