<?php

declare(strict_types=1);

namespace App\Component\Command;

use App\Component\ComponentRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:component:list', description: 'List the components')]
final class ComponentListCommand extends Command
{
    public function __construct(private readonly ComponentRepository $components)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $components = $this->components->all();
        if ($components === []) {
            $output->writeln('No component yet. Add one with: make console c="app:component:add \"Name\""');

            return Command::SUCCESS;
        }
        foreach ($components as $component) {
            $details = array_filter([
                $component->confluencePage !== '' ? 'page '.$component->confluencePage : '',
                $component->jiraComponent !== '' ? 'jira '.$component->jiraComponent : '',
                $component->label !== '' ? '#'.$component->label : '',
            ]);
            $output->writeln($component->name.($details !== [] ? ' ('.implode(', ', $details).')' : ''));
        }

        return Command::SUCCESS;
    }
}
