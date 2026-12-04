<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Tests\Functional;

use App\Service\Feature\FeatureFlags;
use Twig\Environment;
use Vivace\FeatureFlagBundle\FeatureContext;
use Vivace\FeatureFlagBundle\Tests\App\Kernel;

/**
 * The regression checks of doc/MIGRATING_FROM_NOVAWAY.md against its example (config/migration/): the same keys,
 * the same APP_FEATURES, the same results as with novaway/feature-flag-bundle 3.0.1, plus the new role and group
 * targeting of missionDocuments.
 */
final class MigrationRegressionTest extends FunctionalTestCase
{
    private const OPTIONS = ['features' => Kernel::MIGRATION];

    public function testGlobalFlagOnAndOff(): void
    {
        self::setAppFeatures('{"test":true}');
        self::bootKernel(self::OPTIONS);
        self::assertTrue(self::manager()->isEnabled(FeatureFlags::TEST));

        self::setAppFeatures('{"test":false}');
        self::bootKernel(self::OPTIONS);
        self::assertFalse(self::manager()->isEnabled(FeatureFlags::TEST));
    }

    public function testTheResultsOfNovawayForAnonymousUsers(): void
    {
        // what novaway/feature-flag-bundle 3.0.1 returned with the same configuration and .env.local
        self::setAppFeatures('{"test":true,"missionTypeContext":true,"missionFlagsIcons":true}');
        self::bootKernel(self::OPTIONS);

        self::assertTrue(self::manager()->isEnabled(FeatureFlags::TEST));
        self::assertFalse(self::manager()->isEnabled(FeatureFlags::MISSION_DOCUMENTS), 'missing in APP_FEATURES: feature_flag_default');
        self::assertTrue(self::manager()->isEnabled(FeatureFlags::MISSION_TYPE_CONTEXT));
        self::assertTrue(self::manager()->isEnabled(FeatureFlags::MISSION_FLAGS_ICONS));
        self::assertFalse(self::manager()->isEnabled('unknown'));
    }

    public function testAMissingJsonKeyFallsBackToTheDefault(): void
    {
        self::setAppFeatures('{"test":true}');
        self::bootKernel(self::OPTIONS);
        self::assertFalse(self::manager()->isEnabled(FeatureFlags::MISSION_DOCUMENTS, new FeatureContext()));

        self::bootKernel(self::OPTIONS + ['config' => ['feature_flag_default_true.yaml']]);
        self::assertTrue(self::manager()->isEnabled(FeatureFlags::MISSION_DOCUMENTS, new FeatureContext()));
    }

    public function testTheGlobalSwitchStillEnablesForEveryone(): void
    {
        self::setAppFeatures('{"missionDocuments":true}');
        self::bootKernel(self::OPTIONS);

        self::assertTrue(self::manager()->isEnabled(FeatureFlags::MISSION_DOCUMENTS, new FeatureContext()));
        self::assertTrue(self::manager()->isEnabled(FeatureFlags::MISSION_DOCUMENTS, new FeatureContext('someone', ['ROLE_USER'])));
    }

    public function testRolesGroupsAndUsers(): void
    {
        self::setAppFeatures('{}');
        self::bootKernel(self::OPTIONS);
        $features = self::manager();

        self::assertTrue($features->isEnabled(FeatureFlags::MISSION_DOCUMENTS, new FeatureContext('someone', ['ROLE_BETA_TESTER'])));
        self::assertTrue($features->isEnabled(FeatureFlags::MISSION_DOCUMENTS, new FeatureContext('someone', ['ROLE_ADMIN'])), 'role hierarchy');
        self::assertTrue($features->isEnabled(FeatureFlags::MISSION_DOCUMENTS, new FeatureContext('someone', [], ['pilot'])));
        self::assertFalse($features->isEnabled(FeatureFlags::MISSION_DOCUMENTS, new FeatureContext('someone', ['ROLE_USER'], ['support'])));
        self::assertFalse($features->isEnabled(FeatureFlags::MISSION_DOCUMENTS, new FeatureContext()));

        // the logged-in user, through the context provider: route defaults need missionTypeContext too
        self::setAppFeatures('{"missionTypeContext":true}');
        self::ensureKernelShutdown();
        $client = self::createClient(self::OPTIONS);
        self::assertSame(200, self::get($client, '/missions/documents', 'carol'));
        self::assertSame(200, self::get($client, '/missions/documents', 'bob'));
        self::assertSame(404, self::get($client, '/missions/documents', 'dave'));
    }

    public function testTwig(): void
    {
        self::setAppFeatures('{"missionTypeContext":true}');
        self::bootKernel(self::OPTIONS);
        $twig = static::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);
        self::assertSame('off|off', $twig->createTemplate("{{ feature_enabled('missionDocuments') ? 'on' : 'off' }}|{{ feature_disabled('missionTypeContext') ? 'on' : 'off' }}")->render());

        self::ensureKernelShutdown();
        $client = self::createClient(self::OPTIONS);
        self::assertSame(200, self::get($client, '/twig/mission'));
        self::assertStringNotContainsString('id="documents"', (string) $client->getResponse()->getContent());
        self::assertSame(200, self::get($client, '/twig/mission', 'carol'));
        self::assertStringContainsString('id="documents"', (string) $client->getResponse()->getContent());
    }

    public function testControllerAndRouteAnswer404(): void
    {
        // route defaults met, the class attribute (missionDocuments) not: anonymous
        self::setAppFeatures('{"missionTypeContext":true}');
        $client = self::createClient(self::OPTIONS);
        self::assertSame(404, self::get($client, '/missions/documents'));

        // the route default missionTypeContext not met
        self::setAppFeatures('{"missionDocuments":true}');
        self::assertSame(404, self::get($client, '/missions/documents'));

        // the method attribute: legacyMode must be disabled
        self::setAppFeatures('{"missionDocuments":true,"missionTypeContext":true,"legacyMode":true}');
        self::assertSame(404, self::get($client, '/missions/documents'));

        self::setAppFeatures('{"missionDocuments":true,"missionTypeContext":true}');
        self::assertSame(200, self::get($client, '/missions/documents'));
    }

    public function testNoUserLeaksIntoTheNextRequest(): void
    {
        self::setAppFeatures('{"missionTypeContext":true}');
        $client = self::createClient(self::OPTIONS);
        $client->disableReboot();

        self::assertSame(200, self::get($client, '/missions/documents', 'carol'));
        self::assertSame(404, self::get($client, '/missions/documents'));
        self::assertSame(404, self::get($client, '/missions/documents', 'dave'));
        self::assertSame(200, self::get($client, '/missions/documents', 'carol'));
    }
}
