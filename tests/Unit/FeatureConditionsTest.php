<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Tests\Unit;

use App\Admin\ReportAdmin;
use PHPUnit\Framework\TestCase;
use Vivace\AdminBundle\Admin\AdminInterface;
use Vivace\AdminBundle\Route\RouteCollection;
use Vivace\FeatureFlagBundle\Admin\AdminConditions;
use Vivace\FeatureFlagBundle\Admin\AdminFeatureResolverInterface;
use Vivace\FeatureFlagBundle\Admin\FeatureAdminExtension;
use Vivace\FeatureFlagBundle\Attribute\FeatureDisabled;
use Vivace\FeatureFlagBundle\Attribute\FeatureEnabled;
use Vivace\FeatureFlagBundle\Gate\FeatureConditions;
use Vivace\FeatureFlagBundle\Tests\App\InvokableCommand\InvokableReportCommand;

/**
 * The conditions of the gates outside HTTP: what a resolver may return, and how the admin extension adds them to
 * routes that already have gate defaults.
 */
final class FeatureConditionsTest extends TestCase
{
    public function testAResolverThatReturnsSomethingElseIsAnError(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('must return only Vivace\FeatureFlagBundle\Attribute\FeatureEnabled and Vivace\FeatureFlagBundle\Attribute\FeatureDisabled, got string.');

        FeatureConditions::fromResolver([new FeatureEnabled('a'), 'b'], $this);
    }

    public function testTheAttributesOfTheClassItsParentsAndTheMethod(): void
    {
        $conditions = FeatureConditions::ofClass(ReportAdmin::class);
        self::assertEquals([new FeatureEnabled('missionTypeContext'), new FeatureDisabled('legacyMode')], $conditions);

        self::assertEquals([new FeatureEnabled('toggleA'), new FeatureEnabled('toggleB')], FeatureConditions::ofClass(InvokableReportCommand::class, '__invoke'));
        self::assertEquals([new FeatureEnabled('toggleA')], FeatureConditions::ofClass(InvokableReportCommand::class, 'missing'));
    }

    public function testTheAdminExtensionExtendsExistingDefaults(): void
    {
        $admin = $this->createStub(AdminInterface::class);
        $admin->method('getCode')->willReturn('admin.report');
        $routes = new RouteCollection('admin.report', 'admin_report', '/report', 'controller');
        $routes->add('list');
        $routes->add('show', null, ['_feature_enabled' => 'existing', '_feature_disabled' => ['old', 'older']]);

        (new FeatureAdminExtension(new AdminConditions([new class implements AdminFeatureResolverInterface {
            public function conditionsFor(AdminInterface $admin): iterable
            {
                yield new FeatureEnabled('reports');
                yield new FeatureDisabled('legacyMode');
            }
        }])))->configureRoutes($admin, $routes);

        self::assertSame(['reports'], $routes->get('list')->getDefault('_feature_enabled'));
        self::assertSame(['legacyMode'], $routes->get('list')->getDefault('_feature_disabled'));
        self::assertSame(['existing', 'reports'], $routes->get('show')->getDefault('_feature_enabled'));
        self::assertSame(['old', 'older', 'legacyMode'], $routes->get('show')->getDefault('_feature_disabled'));
    }

    public function testAnAdminWithoutConditionsKeepsItsRoutes(): void
    {
        $admin = $this->createStub(AdminInterface::class);
        $admin->method('getCode')->willReturn('admin.note');
        $routes = new RouteCollection('admin.note', 'admin_note', '/note', 'controller');
        $routes->add('list');

        (new FeatureAdminExtension(new AdminConditions()))->configureRoutes($admin, $routes);

        self::assertFalse($routes->get('list')->hasDefault('_feature_enabled'));
        self::assertFalse($routes->get('list')->hasDefault('_feature_disabled'));
    }
}
