<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Tests\Functional;

use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Twig\Environment;
use Vivace\FeatureFlagBundle\Tests\App\ExecutionLog;
use Vivace\FeatureFlagBundle\Tests\App\Kernel;
use Vivace\FeatureFlagBundle\Tests\App\Security\UserProvider;

/**
 * feature_enabled() and feature_disabled() in the template of the documentation (templates/mission/index.html.twig).
 */
final class TwigTest extends FunctionalTestCase
{
    public function testAnonymousWithoutTypeContext(): void
    {
        $client = self::createClient();

        self::assertSame(200, self::get($client, '/twig/mission'));
        $html = (string) $client->getResponse()->getContent();
        self::assertStringNotContainsString('id="documents"', $html);
        self::assertStringContainsString('id="type-context-fallback"', $html);
    }

    public function testBetaTesterWithTypeContext(): void
    {
        self::setAppFeatures(['missionTypeContext' => true]);
        $client = self::createClient();

        self::assertSame(200, self::get($client, '/twig/mission', 'carol'));
        $html = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('id="documents"', $html);
        self::assertStringNotContainsString('id="type-context-fallback"', $html);
    }

    public function testNamesFromConstants(): void
    {
        self::bootKernel(['features' => Kernel::MIGRATION]);
        $twig = static::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        // the call of the documentation, with the name of a feature that is enabled for a role
        $template = $twig->createTemplate("{{ feature_enabled(constant('App\\\\Service\\\\Feature\\\\FeatureFlags::MISSION_DOCUMENTS')) ? 'on' : 'off' }}");
        self::assertSame('off', $template->render());
        $user = (new UserProvider())->loadUserByIdentifier('carol');
        static::getContainer()->get('security.token_storage')->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
        self::assertSame('on', $template->render());
    }

    public function testAGatedControllerInASubRequest(): void
    {
        self::setAppFeatures(['toggleA' => true]);
        $client = self::createClient();
        self::assertSame(200, self::get($client, '/twig/fragment'));
        self::assertStringContainsString('classOnly', (string) $client->getResponse()->getContent());

        // the 404 of the sub-request fails the whole page: check the feature in the template around render()
        self::setAppFeatures([]);
        self::assertSame(500, self::get($client, '/twig/fragment'));
        self::assertSame(['classOnly'], ExecutionLog::$actions);
    }

    public function testTheSameContextAsInPhp(): void
    {
        self::bootKernel();
        $twig = static::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);
        $template = $twig->createTemplate("{{ feature_enabled('forAlice') ? 'on' : 'off' }} {{ feature_disabled('forAlice') ? 'on' : 'off' }} {{ feature_enabled('globalOn') ? 'on' : 'off' }} {{ feature_enabled('unknown') ? 'on' : 'off' }}");

        self::assertSame('off on on off', $template->render());

        $user = (new UserProvider())->loadUserByIdentifier('alice');
        static::getContainer()->get('security.token_storage')->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
        self::assertSame('on off on off', $template->render());
        self::assertTrue(self::manager()->isEnabled('forAlice'));
    }
}
