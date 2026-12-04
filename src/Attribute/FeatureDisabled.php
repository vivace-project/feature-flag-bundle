<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Attribute;

/**
 * The controller runs only if the feature is disabled (or unknown), otherwise the request ends with a 404. On a class
 * it applies to all its actions; all attributes of class and method must be met.
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class FeatureDisabled
{
    public function __construct(
        public readonly string $name,
    ) {
        if ('' === trim($name)) {
            throw new \InvalidArgumentException('The feature name of #[FeatureDisabled] must not be empty.');
        }
    }
}
