<?php

declare(strict_types=1);

namespace App\Admin;

use Vivace\AdminBundle\Admin\AbstractAdmin;
use Vivace\FeatureFlagBundle\Attribute\FeatureDisabled;
use Vivace\FeatureFlagBundle\Attribute\FeatureEnabled;

/**
 * @extends AbstractAdmin<object>
 */
#[FeatureEnabled(name: 'missionTypeContext')]
#[FeatureDisabled(name: 'legacyMode')]
final class ReportAdmin extends AbstractAdmin
{
}
