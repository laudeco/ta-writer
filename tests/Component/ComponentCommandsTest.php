<?php

declare(strict_types=1);

namespace App\Tests\Component;

use App\Component\Command\ComponentAddCommand;
use App\Component\Command\ComponentListCommand;
use App\Component\Command\ComponentRemoveCommand;
use App\Component\ComponentRepository;
use App\Storage\AtomicFileWriter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class ComponentCommandsTest extends TestCase
{
    private string $dir;
    private ComponentRepository $repository;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/ta-component-commands-'.bin2hex(random_bytes(4));
        $this->repository = new ComponentRepository($this->dir.'/components.json', new AtomicFileWriter());
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->dir);
    }

    public function testAddListAndRemove(): void
    {
        $add = new CommandTester(new ComponentAddCommand($this->repository));
        self::assertSame(0, $add->execute(['name' => 'Billing', '--jira' => 'billing-core', '--label' => 'billing', '--confluence-page' => 'https://wiki.example/spaces/K/pages/12/B']));

        $list = new CommandTester(new ComponentListCommand($this->repository));
        $list->execute([]);
        self::assertStringContainsString('Billing (page https://wiki.example/spaces/K/pages/12/B, jira billing-core, #billing)', $list->getDisplay());

        $remove = new CommandTester(new ComponentRemoveCommand($this->repository));
        self::assertSame(0, $remove->execute(['name' => 'billing']));
        self::assertSame([], $this->repository->all());
    }

    public function testAnInvalidComponentFailsAndWritesNothing(): void
    {
        $add = new CommandTester(new ComponentAddCommand($this->repository));

        self::assertSame(1, $add->execute(['name' => 'Billing', '--label' => 'two words']));
        self::assertStringContainsString('must not contain a space', $add->getDisplay());
        self::assertSame([], $this->repository->all());
    }

    public function testRemovingAnUnknownComponentFails(): void
    {
        $remove = new CommandTester(new ComponentRemoveCommand($this->repository));

        self::assertSame(1, $remove->execute(['name' => 'Nope']));
    }
}
