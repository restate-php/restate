<?php

declare(strict_types=1);

namespace Restate\SymfonyBundle\Internal;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/** @internal */
final class DebugCommand extends Command
{
    /** @param array<string, list<list<string>>> $workers */
    public function __construct(private readonly array $workers)
    {
        parent::__construct('debug:restate');
    }

    #[\Override]
    protected function configure(): void
    {
        $this->setDescription('List Restate handlers and their workers.')
            ->addOption('worker', null, InputOption::VALUE_REQUIRED, 'Show one worker');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $worker = $input->getOption('worker');
        if ($worker !== null && !isset($this->workers[$worker])) {
            $io->error("Unknown Restate worker '{$worker}'. Available workers: " . implode(', ', array_keys($this->workers)));

            return self::INVALID;
        }
        $rows = [];
        foreach ($this->workers as $name => $services) {
            if ($worker !== null && $worker !== $name) {
                continue;
            }
            if ($services === []) {
                $io->note("Worker '{$name}' has no services.");
            }
            foreach ($services as $service) {
                $rows[] = [$name, ...$service];
            }
        }
        $io->table(['Worker', 'Service', 'Kind', 'Handler', 'Input', 'Output'], $rows);

        return self::SUCCESS;
    }
}
