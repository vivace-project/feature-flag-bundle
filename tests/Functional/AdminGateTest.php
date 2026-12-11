<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Tests\Functional;

use Symfony\Component\Routing\RouterInterface;
use Vivace\AdminBundle\Admin\AdminInterface;
use Vivace\AdminBundle\Admin\Pool;
use Vivace\FeatureFlagBundle\Tests\App\AdminStub\StubModelLayer;
use Vivace\FeatureFlagBundle\Tests\App\Kernel;

/**
 * The integration of VivaceAdminBundle in a kernel with the admin (variant "admin", config/admin.yaml): an admin whose
 * conditions are not met grants nothing (so the admin hides it) and its routes answer 404; a child admin takes the
 * conditions of its parent; a resolver gates admins by a rule of the project.
 */
final class AdminGateTest extends FunctionalTestCase
{
    private const ON = ['missionTypeContext' => true, 'legacyMode' => false, 'module.billing' => true];

    public function testWithAllConditionsMetEveryAdminIsGranted(): void
    {
        self::setAppFeatures(self::ON);
        self::bootKernel(['variant' => Kernel::ADMIN]);

        foreach (['admin.report', 'admin.report_comment', 'admin.invoice', 'admin.note'] as $code) {
            self::assertTrue(self::admin($code)->isGranted('LIST'), $code);
        }
    }

    /**
     * @return iterable<string, array{array<string, bool>, list<string>}>
     */
    public static function switchedOff(): iterable
    {
        yield '#[FeatureEnabled] off' => [['missionTypeContext' => false] + self::ON, ['admin.report', 'admin.report_comment']];
        yield '#[FeatureDisabled] on' => [['legacyMode' => true] + self::ON, ['admin.report', 'admin.report_comment']];
        yield 'resolver' => [['module.billing' => false] + self::ON, ['admin.invoice']];
    }

    /**
     * @param array<string, bool> $features
     * @param list<string>        $denied
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('switchedOff')]
    public function testAnAdminWhoseConditionsFailGrantsNothing(array $features, array $denied): void
    {
        self::setAppFeatures($features);
        self::bootKernel(['variant' => Kernel::ADMIN]);

        foreach (['admin.report', 'admin.report_comment', 'admin.invoice', 'admin.note'] as $code) {
            $admin = self::admin($code);
            $granted = !\in_array($code, $denied, true);
            foreach (['LIST', 'VIEW', 'EDIT', 'CREATE', 'DELETE', ['LIST', 'VIEW']] as $attribute) {
                self::assertSame($granted, $admin->isGranted($attribute), $code.' '.json_encode($attribute));
            }
        }
    }

    public function testAChildAdminOnItsOwnTakesTheConditionsOfItsParent(): void
    {
        // checked first, before anything else asked for the parent: the result must not depend on the order
        self::setAppFeatures(['missionTypeContext' => false] + self::ON);
        self::bootKernel(['variant' => Kernel::ADMIN]);

        $standalone = self::admin('admin.report_comment');
        self::assertFalse($standalone->isChild());
        self::assertFalse($standalone->isGranted('LIST'));

        $below = self::admin('admin.report|admin.report_comment');
        self::assertTrue($below->isChild());
        self::assertFalse($below->isGranted('LIST'));
    }

    public function testASwitchedOffAdminIsMissingFromTheDashboard(): void
    {
        self::setAppFeatures(['missionTypeContext' => false] + self::ON);
        self::bootKernel(['variant' => Kernel::ADMIN]);
        $pool = static::getContainer()->get('vivace.admin.pool');
        self::assertInstanceOf(Pool::class, $pool);

        $labels = [];
        foreach ($pool->getDashboardGroups() as $group) {
            foreach ($group['items'] as $admin) {
                if ($admin->hasAccess('list')) {
                    $labels[] = $admin->getLabel();
                }
            }
        }
        sort($labels);
        self::assertSame(['Invoices', 'Notes'], $labels);
    }

    public function testTheRoutesOfAGatedAdminCarryItsConditions(): void
    {
        self::bootKernel(['variant' => Kernel::ADMIN]);
        $router = static::getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);
        $routes = $router->getRouteCollection();

        $report = self::admin('admin.report');
        foreach (['list', 'create', 'edit', 'delete', 'show', 'export', 'batch'] as $action) {
            $route = $routes->get($report->getBaseRouteName().'_'.$action);
            self::assertNotNull($route, $action);
            self::assertSame(['missionTypeContext'], $route->getDefault('_feature_enabled'), $action);
            self::assertSame(['legacyMode'], $route->getDefault('_feature_disabled'), $action);
        }

        $child = $routes->get(self::admin('admin.report_comment')->getBaseRouteName().'_list');
        self::assertNotNull($child);
        self::assertSame(['missionTypeContext'], array_values(array_unique((array) $child->getDefault('_feature_enabled'))), 'the child takes the parent\'s conditions');

        $invoice = $routes->get(self::admin('admin.invoice')->getBaseRouteName().'_list');
        self::assertNotNull($invoice);
        self::assertSame(['module.billing'], $invoice->getDefault('_feature_enabled'));

        $note = $routes->get(self::admin('admin.note')->getBaseRouteName().'_list');
        self::assertNotNull($note);
        self::assertNull($note->getDefault('_feature_enabled'));
        self::assertNull($note->getDefault('_feature_disabled'));
    }

    public function testTheRouteOfASwitchedOffAdminAnswers404(): void
    {
        self::setAppFeatures(['missionTypeContext' => false] + self::ON);
        $client = self::createClient(['variant' => Kernel::ADMIN]);
        $client->catchExceptions(false);
        $list = self::admin('admin.report')->generateUrl('list');
        $childList = self::admin('admin.report')->generateUrl('admin.report_comment.list', ['id' => 1]);
        $standaloneChildList = self::admin('admin.report_comment')->generateUrl('list');
        self::assertSame('/admin/app/adminstub/reportcomment/list', $standaloneChildList);

        foreach ([$list, $childList, $standaloneChildList] as $url) {
            try {
                $client->request('GET', $url);
                self::fail('No 404 for '.$url);
            } catch (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $exception) {
                self::assertSame('The feature "missionTypeContext" is not enabled.', $exception->getMessage());
            }
        }
    }

    public function testWithTheFeatureOnTheRouteReachesTheController(): void
    {
        self::setAppFeatures(self::ON);
        $client = self::createClient(['variant' => Kernel::ADMIN]);
        $client->catchExceptions(false);

        try {
            $client->request('GET', self::admin('admin.report')->generateUrl('list'));
            self::fail('The controller did not run.');
        } catch (\LogicException $exception) {
            self::assertSame(StubModelLayer::REACHED, $exception->getMessage(), 'the CRUD controller ran up to the model layer');
        }
    }

    /**
     * @return AdminInterface<object>
     */
    private static function admin(string $code): AdminInterface
    {
        $pool = static::getContainer()->get('vivace.admin.pool');
        self::assertInstanceOf(Pool::class, $pool);

        return $pool->getAdminByAdminCode($code);
    }
}
