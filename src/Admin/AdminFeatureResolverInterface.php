<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Admin;

use Vivace\AdminBundle\Admin\AdminInterface;
use Vivace\FeatureFlagBundle\Attribute\FeatureDisabled;
use Vivace\FeatureFlagBundle\Attribute\FeatureEnabled;

/**
 * Adds conditions to admins by a rule of the project instead of an attribute on each admin class, e.g. "every
 * admin of an entity in App\Module\Billing\ needs the feature module.billing", or by admin code for admins of other
 * packages. Autoconfigured: a service that implements it is used by the integration of the admin.
 *
 * The result is kept per admin code for the lifetime of the container, so it must depend on the admin only (its
 * class, code, model class), never on the request or the user; the features themselves are checked on every access.
 */
interface AdminFeatureResolverInterface
{
    /**
     * @param AdminInterface<object> $admin
     *
     * @return iterable<FeatureEnabled|FeatureDisabled> the conditions that must all be met for the admin to be usable
     */
    public function conditionsFor(AdminInterface $admin): iterable;
}
