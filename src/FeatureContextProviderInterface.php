<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle;

/**
 * Supplies the context of the current request or process. The manager asks for it on every check that needs it, so an
 * implementation must read the current state (e.g. the security token) each time and must not keep it.
 *
 * A project replaces the bundle's implementation by pointing the alias of this interface to its own service.
 */
interface FeatureContextProviderInterface
{
    public function getContext(): FeatureContext;
}
