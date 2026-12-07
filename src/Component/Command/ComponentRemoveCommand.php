<?php

declare(strict_types=1);

namespace App\Component\Command;

use App\Component\ComponentRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Removes a component from the list. A subtask that names it keeps the name, shown as it is.
 */
#[AsCommand(name: 'app:component:remove', description: 'Remove a component from the list (subtasks keep the name)')]
final class ComponentRemoveCommand extends Command
{
    public function __construct(private readonly ComponentRepository $components)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('name', InputArgument::REQUIRED, 'Name of the component to remove');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $name = (string) $input->getArgument('name');
        if (!$this->components->remove($name)) {
            $output->writeln(sprintf('<error>No component named %s.</error>', $name));

            return Command::FAILURE;
        }
        $output->writeln(sprintf('Component removed: %s', $name));

        return Command::SUCCESS;
    }
}
