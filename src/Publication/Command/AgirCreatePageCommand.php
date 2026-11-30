<?php

declare(strict_types=1);

namespace App\Publication\Command;

use App\Publication\Agir\AgirChildPage;
use App\Publication\Agir\AgirTemplates;
use App\Publication\Agir\TaPageContent;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Creates an AGIR child page from a template page and fills it with one node of a TA document (see AgirChildPage).
 * --dry-run reads the template and the parent, and writes nothing.
 */
#[AsCommand(
    name: 'app:agir:create-page',
    description: 'Create an AGIR child page from a template page and fill it from a TA node (no Jira, no browser)',
)]
final class AgirCreatePageCommand extends Command
{
    public function __construct(private readonly AgirChildPage $childPage, private readonly AgirTemplates $templates)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('file', InputArgument::REQUIRED, 'TA document, JSON (the format of docs/ta-writer.document.json)')
            ->addArgument('pointer', InputArgument::REQUIRED, 'JSON pointer of the node, e.g. /epics/0/technicalStories/1/subtasks/0')
            ->addOption('template-epic', null, InputOption::VALUE_REQUIRED, 'Template page of an epic (default: the configured one)', '')
            ->addOption('template-technical-story', null, InputOption::VALUE_REQUIRED, 'Template page of a technical story (default: the configured one)', '')
            ->addOption('template-subtask', null, InputOption::VALUE_REQUIRED, 'Template page of a subtask (default: the configured one)', '')
            ->addOption('parent', null, InputOption::VALUE_REQUIRED, 'Id of the parent page the new page goes under', '')
            ->addOption('space', null, InputOption::VALUE_REQUIRED, 'Space key of the parent page, e.g. CFDITS', '')
            ->addOption('title', null, InputOption::VALUE_REQUIRED, 'Title of the new page (default: "<reference> - <title>")', '')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Read the template and show what would be written, write nothing');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');
        $io->section(sprintf('agir create-page%s', $dryRun ? ': dry run' : ''));

        try {
            $document = $this->readDocument((string) $input->getArgument('file'));
            $result = $this->childPage->run(
                $document,
                (string) $input->getArgument('pointer'),
                $this->templates($input),
                (string) $input->getOption('parent'),
                (string) $input->getOption('space'),
                (string) $input->getOption('title'),
                $dryRun,
            );
        } catch (\Throwable $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        foreach ($result->messages as $line) {
            $io->writeln('  '.$line);
        }
        $io->success($result->status === 'done' ? sprintf('created: %s', $result->artifacts[0] ?? '') : 'dry run: nothing written');

        return Command::SUCCESS;
    }

    /**
     * The template page of each kind: the command line overrides the configured defaults.
     *
     * @return array<string, string>
     */
    private function templates(InputInterface $input): array
    {
        return array_merge($this->templates->toArray(), array_filter([
            TaPageContent::KIND_EPIC => (string) $input->getOption('template-epic'),
            TaPageContent::KIND_TECHNICAL_STORY => (string) $input->getOption('template-technical-story'),
            TaPageContent::KIND_SUBTASK => (string) $input->getOption('template-subtask'),
        ], static fn (string $id): bool => $id !== ''));
    }

    /**
     * @return array<string, mixed>
     *
     * @throws \InvalidArgumentException when the file is not a TA document
     */
    private function readDocument(string $file): array
    {
        if (!is_file($file)) {
            throw new \InvalidArgumentException(sprintf('No file at %s.', $file));
        }
        $data = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($data) || !isset($data['epics']) || !is_array($data['epics'])) {
            throw new \InvalidArgumentException(sprintf('%s is not a TA document (no "epics" list).', $file));
        }

        return $data;
    }
}
