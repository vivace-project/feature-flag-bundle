<?php

declare(strict_types=1);

namespace App\Feature;

use Vivace\FeatureFlagBundle\FeatureContext;
use Vivace\FeatureFlagBundle\FeatureFlagManagerInterface;

/**
 * Decorates the bundle's manager: features switched on elsewhere (later e.g. in a database) in addition to the
 * configuration. A fixed list stands in for that source here.
 */
final class OverridingFeatureFlagManager implements FeatureFlagManagerInterface
{
    /**
     * @param list<string> $switchedOn
     */
    public function __construct(
        private readonly FeatureFlagManagerInterface $inner,
        private readonly array $switchedOn = ['switchedOnElsewhere'],
    ) {
    }

    public function isEnabled(string $name, ?FeatureContext $context = null): bool
    {
        return \in_array($name, $this->switchedOn, true) || $this->inner->isEnabled($name, $context);
    }

    public function isDisabled(string $name, ?FeatureContext $context = null): bool
    {
        return !$this->isEnabled($name, $context);
    }
}
