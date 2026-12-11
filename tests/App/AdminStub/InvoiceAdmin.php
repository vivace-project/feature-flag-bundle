<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Tests\App\AdminStub;

use Vivace\AdminBundle\Admin\AbstractAdmin;

/**
 * Without an attribute: ModuleAdminResolver gates it by its model class.
 *
 * @extends AbstractAdmin<Entity\Billing\Invoice>
 */
final class InvoiceAdmin extends AbstractAdmin
{
}
