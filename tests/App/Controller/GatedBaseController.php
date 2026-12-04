<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Tests\App\Controller;

use Vivace\FeatureFlagBundle\Attribute\FeatureEnabled;

/**
 * A base controller with a gate: it applies to the controllers that extend it, although PHP does not inherit attributes.
 */
#[FeatureEnabled(name: 'toggleA')]
abstract class GatedBaseController
{
}
