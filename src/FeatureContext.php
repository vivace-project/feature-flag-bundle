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
 * Who a feature is evaluated for: the user's identifier, their roles and their groups, all compared as exact strings
 * with the lists of a feature. The empty context is the anonymous one: no user, no roles, no groups.
 */
final readonly class FeatureContext
{
    /**
     * @param list<string> $roles
     * @param list<string> $groups
     */
    public function __construct(
        public ?string $userId = null,
        public array $roles = [],
        public array $groups = [],
    ) {
    }
}
