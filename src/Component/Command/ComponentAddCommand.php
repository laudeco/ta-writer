<?php

declare(strict_types=1);

namespace App\Component\Command;

use App\Component\Component;
use App\Component\ComponentRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:component:add', description: 'Add a component to the list')]
final class ComponentAddCommand extends Command
{
    public function __construct(private readonly ComponentRepository $components)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('name', InputArgument::REQUIRED, 'Name, unique in the list')
            ->addOption('confluence-page', 'c', InputOption::VALUE_REQUIRED, 'Address of the Confluence page of the component (optional)', '')
            ->addOption('jira', 'j', InputOption::VALUE_REQUIRED, 'Name of the Jira component (optional)', '')
            ->addOption('label', 'l', InputOption::VALUE_REQUIRED, 'Label, without a space (optional)', '');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->components->add(new Component(
                trim((string) $input->getArgument('name')),
                trim((string) $input->getOption('confluence-page')),
                trim((string) $input->getOption('jira')),
                trim((string) $input->getOption('label')),
            ));
        } catch (\InvalidArgumentException $e) {
            $output->writeln('<error>'.$e->getMessage().'</error>');

            return Command::FAILURE;
        }
        $output->writeln(sprintf('Component added: %s', $input->getArgument('name')));

        return Command::SUCCESS;
    }
}
