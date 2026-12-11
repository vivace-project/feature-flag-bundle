<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Tests\App\InvokableCommand;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Output\OutputInterface;
use Vivace\FeatureFlagBundle\Attribute\FeatureEnabled;

/**
 * An invokable command (Symfony 7.3 and later): not a Command, so the gate looks at this class and its __invoke();
 * registered only by config/commands_invokable.yaml.
 */
#[AsCommand(name: 'test:invokable')]
#[FeatureEnabled(name: 'toggleA')]
final class InvokableReportCommand
{
    #[FeatureEnabled(name: 'toggleB')]
    public function __invoke(OutputInterface $output): int
    {
        $output->writeln('ran');

        return 0;
    }
}
