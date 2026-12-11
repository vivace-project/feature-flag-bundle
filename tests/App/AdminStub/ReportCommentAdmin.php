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
 * Child of App\Admin\ReportAdmin, without an attribute of its own: it takes the conditions of its parent.
 *
 * @extends AbstractAdmin<Entity\ReportComment>
 */
final class ReportCommentAdmin extends AbstractAdmin
{
}
