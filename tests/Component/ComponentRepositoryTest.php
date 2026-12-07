<?php

declare(strict_types=1);

namespace App\Tests\Component;

use App\Component\Component;
use App\Component\ComponentRepository;
use App\Storage\AtomicFileWriter;
use PHPUnit\Framework\TestCase;

final class ComponentRepositoryTest extends TestCase
{
    private string $dir;
    private string $file;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/ta-components-'.bin2hex(random_bytes(4));
        $this->file = $this->dir.'/components.json';
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->dir);
    }

    private function repository(): ComponentRepository
    {
        return new ComponentRepository($this->file, new AtomicFileWriter());
    }

    public function testAMissingFileIsAnEmptyList(): void
    {
        self::assertSame([], $this->repository()->all());
        self::assertNull($this->repository()->find('Billing'));
    }

    public function testAComponentIsStoredWithItsOptionalFieldsOnlyWhenFilled(): void
    {
        $repository = $this->repository();
        $repository->add(new Component('Billing', 'https://wiki.example/spaces/K/pages/12/Billing', 'billing-core', 'billing'));
        $repository->add(new Component('Plain'));

        $rows = json_decode((string) file_get_contents($this->file), true);
        self::assertSame(['name' => 'Billing', 'confluencePage' => 'https://wiki.example/spaces/K/pages/12/Billing', 'jiraComponent' => 'billing-core', 'label' => 'billing'], $rows[0]);
        self::assertSame(['name' => 'Plain'], $rows[1]);
        self::assertSame('billing-core', $this->repository()->find('BILLING')?->jiraComponent, 'the name is found whatever its case');
    }

    public function testTheNameIsRequiredAndUnique(): void
    {
        $repository = $this->repository();
        $repository->add(new Component('Billing'));

        try {
            $repository->add(new Component('  '));
            self::fail('an empty name must be refused');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('name of a component is required', $e->getMessage());
        }
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('already in the list');
        $repository->add(new Component('billing'));
    }

    public function testALabelWithASpaceIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('must not contain a space');
        $this->repository()->add(new Component('Billing', '', '', 'my label'));
    }

    public function testTheConfluencePageMustBeAnAddress(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('not the address');
        $this->repository()->add(new Component('Billing', 'the billing page'));
    }

    public function testUpdateMayRenameAndRemoveDeletes(): void
    {
        $repository = $this->repository();
        $repository->add(new Component('Billing', '', 'a', ''));
        $repository->add(new Component('Orders'));

        $repository->update('billing', new Component('Invoicing', '', 'b', 'inv'));
        self::assertNull($repository->find('Billing'));
        self::assertSame('inv', $repository->find('Invoicing')?->label);

        try {
            $repository->update('Orders', new Component('invoicing'));
            self::fail('a name taken by another component must be refused');
        } catch (\InvalidArgumentException) {
        }
        self::assertTrue($repository->remove('ORDERS'));
        self::assertFalse($repository->remove('Orders'));
        self::assertCount(1, $repository->all());
    }

    public function testABrokenFileIsAnEmptyList(): void
    {
        mkdir($this->dir, 0775, true);
        file_put_contents($this->file, '{not json');

        self::assertSame([], $this->repository()->all());
    }

    public function testResolveGivesTheNameAndWhatTheListKnowsOfIt(): void
    {
        $repository = $this->repository();
        $repository->add(new Component('Billing', 'https://wiki.example/spaces/K/pages/12/Billing', '', 'billing'));

        self::assertSame(
            ['name' => 'Billing', 'confluencePage' => 'https://wiki.example/spaces/K/pages/12/Billing', 'jiraComponent' => null, 'label' => 'billing'],
            $repository->resolve(' billing '),
        );
        self::assertSame(['name' => 'Gone', 'confluencePage' => null, 'jiraComponent' => null, 'label' => null], $repository->resolve('Gone'));
        self::assertNull($repository->resolve(''));
        self::assertNull($repository->resolve(null));
    }
}
