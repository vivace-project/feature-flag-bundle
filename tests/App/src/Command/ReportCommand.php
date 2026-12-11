<?php

declare(strict_types=1);

namespace App\Command;

use Vivace\FeatureFlagBundle\Attribute\FeatureEnabled;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:report')]
#[FeatureEnabled(name: 'missionTypeContext')]
final class ReportCommand extends Command
{
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln('Report written.');

        return Command::SUCCESS;
    }
}
