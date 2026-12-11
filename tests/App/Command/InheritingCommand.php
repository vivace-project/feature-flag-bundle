<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Tests\App\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Vivace\FeatureFlagBundle\Attribute\FeatureDisabled;

/** Gated by its parent's #[FeatureEnabled] and its own #[FeatureDisabled]. */
#[AsCommand(name: 'test:inheriting')]
#[FeatureDisabled(name: 'legacyMode')]
final class InheritingCommand extends GatedBaseCommand
{
}
