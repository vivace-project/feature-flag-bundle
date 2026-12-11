<?php

declare(strict_types=1);

namespace App\Command\Billing;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Without an attribute: App\Feature\ModuleCommandResolver gates it by its namespace.
 */
#[AsCommand(name: 'app:billing:invoice')]
final class InvoiceCommand extends Command
{
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln('Invoices sent.');

        return Command::SUCCESS;
    }
}
