<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Console;

use Symfony\Component\Console\Command\Command;
use Vivace\FeatureFlagBundle\Attribute\FeatureDisabled;
use Vivace\FeatureFlagBundle\Attribute\FeatureEnabled;

/**
 * Adds conditions to console commands by a rule of the project instead of an attribute on each command, e.g. "every
 * command in the namespace App\Module\Billing\ needs the feature module.billing". Autoconfigured: a service that
 * implements it is used by the command gate.
 *
 * Called for every command that runs; return nothing for the commands the rule does not cover.
 */
interface CommandFeatureResolverInterface
{
    /**
     * @param Command      $command the command that is about to run
     * @param class-string $class   the class that implements it: the command's own class, or for an invokable command
     *                              (#[AsCommand] on a class that does not extend Command) the class of that object
     *
     * @return iterable<FeatureEnabled|FeatureDisabled> the conditions that must all be met for the command to run
     */
    public function conditionsFor(Command $command, string $class): iterable;
}
