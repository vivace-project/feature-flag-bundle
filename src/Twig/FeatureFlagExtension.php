<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;
use Vivace\FeatureFlagBundle\FeatureContext;
use Vivace\FeatureFlagBundle\FeatureFlagManagerInterface;

/**
 * feature_enabled('name') and feature_disabled('name') in templates, with the same manager and the same current
 * context as in PHP and for the controller gates. Registered only when Twig is installed.
 */
final class FeatureFlagExtension extends AbstractExtension
{
    /**
     * @param \Closure(): FeatureFlagManagerInterface $features the manager, created on the first call of a function:
     *                                                          Twig loads its extensions for every template, also
     *                                                          for the error page, which must not depend on the
     *                                                          feature configuration
     */
    public function __construct(
        private readonly \Closure $features,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('feature_enabled', fn (string $name, ?FeatureContext $context = null): bool => ($this->features)()->isEnabled($name, $context)),
            new TwigFunction('feature_disabled', fn (string $name, ?FeatureContext $context = null): bool => ($this->features)()->isDisabled($name, $context)),
        ];
    }
}
