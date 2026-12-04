<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle;

interface FeatureFlagManagerInterface
{
    /**
     * Whether the feature is enabled for the given context, or for the current one (from the context provider) when
     * none is given. An unknown feature is disabled.
     */
    public function isEnabled(string $name, ?FeatureContext $context = null): bool;

    /**
     * Exactly the negation of isEnabled().
     */
    public function isDisabled(string $name, ?FeatureContext $context = null): bool;
}
