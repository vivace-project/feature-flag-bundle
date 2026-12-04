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

#[FeatureEnabled(name: 'toggleC')]
abstract class GatedMiddleController extends GatedBaseController
{
}
