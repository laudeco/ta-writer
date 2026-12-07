<?php

declare(strict_types=1);

namespace App\Tests\Component;

use App\Author\AuthorRepository;
use App\Render\ContentConverter;
use App\Schema\SchemaProvider;
use App\Storage\AtomicFileWriter;
use App\Ui\Form\FieldNode;
use App\Ui\Form\FormDataNormalizer;
use App\Ui\Form\SchemaFormBuilder;
use PHPUnit\Framework\TestCase;

final class ComponentFieldTest extends TestCase
{
    private function root(): FieldNode
    {
        return (new SchemaFormBuilder(new SchemaProvider(dirname(__DIR__, 2).'/config/schema/document.openapi.yaml')))->build();
    }

    private function find(FieldNode $node, string $name): ?FieldNode
    {
        if ($node->name === $name) {
            return $node;
        }
        foreach ([...$node->children, ...($node->item !== null ? [$node->item] : [])] as $child) {
            $found = $this->find($child, $name);
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    public function testTheComponentOfASubtaskIsAComponentDropdown(): void
    {
        self::assertSame('component', $this->find($this->root(), 'component')?->widget);
    }

    public function testTheChosenNameIsKeptAndAnEmptyOneIsLeftOut(): void
    {
        $normalizer = new FormDataNormalizer(new ContentConverter(), new AuthorRepository(sys_get_temp_dir().'/ta-no-authors.json', new AtomicFileWriter()));
        $subtask = $this->find($this->root(), 'subtasks')?->item;
        self::assertNotNull($subtask);

        $kept = $normalizer->normalize(['title' => 'S', 'component' => ' Billing '], $subtask, 'markdown');
        $left = $normalizer->normalize(['title' => 'S', 'component' => ''], $subtask, 'markdown');

        self::assertSame('Billing', $kept['component']);
        self::assertArrayNotHasKey('component', $left);
    }
}
