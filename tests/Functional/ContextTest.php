<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Tests\Functional;

use App\Entity\Group;
use App\Entity\User;
use App\Feature\AppFeatureContextProvider;
use App\Service\MissionService;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Uid\Uuid;
use Vivace\FeatureFlagBundle\FeatureContext;
use Vivace\FeatureFlagBundle\FeatureContextProviderInterface;
use Vivace\FeatureFlagBundle\Security\TokenStorageContextProvider;
use Vivace\FeatureFlagBundle\Tests\App\ExecutionLog;
use Vivace\FeatureFlagBundle\Tests\App\Kernel;
use Vivace\FeatureFlagBundle\Tests\App\Security\UserProvider;

/**
 * Users, roles and groups with Symfony Security: the context of the request, a given context, the project's own
 * provider, and no context surviving into the next request.
 */
final class ContextTest extends FunctionalTestCase
{
    public function testUserTargetingThroughTheSecurityToken(): void
    {
        $client = self::createClient();

        self::assertSame(200, self::get($client, '/route/targeted', 'alice'));
        self::assertSame(404, self::get($client, '/route/targeted', 'dave'));
        self::assertSame(404, self::get($client, '/route/targeted'));
    }

    public function testRoleTargetingWithTheRoleHierarchy(): void
    {
        $client = self::createClient();

        self::assertSame(200, self::get($client, '/attributes/targeted', 'carol'), 'ROLE_BETA_TESTER');
        self::assertSame(200, self::get($client, '/attributes/targeted', 'bob'), 'ROLE_ADMIN includes ROLE_BETA_TESTER');
        self::assertSame(404, self::get($client, '/attributes/targeted', 'alice'));
        self::assertSame(404, self::get($client, '/attributes/targeted'));
    }

    public function testTheBundlesProviderHasNoGroups(): void
    {
        self::bootKernel();
        self::assertInstanceOf(TokenStorageContextProvider::class, static::getContainer()->get(FeatureContextProviderInterface::class));

        self::logIn('alice');
        self::assertFalse(self::manager()->isEnabled('forPilots'));
        // given explicitly, a group counts
        self::assertTrue(self::manager()->isEnabled('forPilots', new FeatureContext('alice', [], ['pilot'])));
    }

    public function testTheProjectsProvider(): void
    {
        self::bootKernel(['variant' => Kernel::CUSTOM_PROVIDER]);
        self::assertInstanceOf(AppFeatureContextProvider::class, static::getContainer()->get(FeatureContextProviderInterface::class));

        self::logIn('alice');
        self::assertEquals(new FeatureContext(UserProvider::ALICE_ID, ['ROLE_USER'], ['pilot']), static::getContainer()->get(FeatureContextProviderInterface::class)->getContext());
        self::assertTrue(self::manager()->isEnabled('forAlice'), 'by UUID');
        self::assertTrue(self::manager()->isEnabled('forPilots'), 'by group');
        self::assertFalse(self::manager()->isEnabled('forBetaTesters'));

        self::logIn('dave');
        self::assertFalse(self::manager()->isEnabled('forAlice'));
        self::assertFalse(self::manager()->isEnabled('forPilots'));
    }

    public function testTheProjectsProviderOverHttp(): void
    {
        $client = self::createClient(['variant' => Kernel::CUSTOM_PROVIDER]);

        self::assertSame(200, self::get($client, '/route/targeted', 'alice'));
        self::assertSame(404, self::get($client, '/route/targeted', 'dave'));
        self::assertSame(404, self::get($client, '/route/targeted'));
        // the role hierarchy applies to the project's provider as well
        self::assertSame(200, self::get($client, '/attributes/targeted', 'bob'));
    }

    public function testAGivenContextWinsOverTheLoggedInUser(): void
    {
        self::bootKernel();
        self::logIn('alice');

        self::assertTrue(self::manager()->isEnabled('forAlice'));
        self::assertFalse(self::manager()->isEnabled('forAlice', new FeatureContext('dave')));
        self::assertFalse(self::manager()->isEnabled('forAlice', new FeatureContext()));
        self::assertTrue(self::manager()->isEnabled('forBetaTesters', new FeatureContext('someone', ['ROLE_BETA_TESTER'])));
    }

    public function testAGivenContextWithoutRequest(): void
    {
        // e.g. a command or a Messenger handler: no request, no token
        self::bootKernel();
        $manager = self::manager();

        self::assertFalse($manager->isEnabled('forAlice'));
        self::assertTrue($manager->isEnabled('forAlice', new FeatureContext('alice')));
        // the role hierarchy applies to a given context as well
        self::assertTrue($manager->isEnabled('forBetaTesters', new FeatureContext('someone', ['ROLE_ADMIN'])));
        self::assertFalse($manager->isEnabled('forBetaTesters', new FeatureContext('someone', ['ROLE_USER'])));
    }

    public function testEachRuleOnItsOwn(): void
    {
        self::bootKernel();
        $manager = self::manager();

        self::assertTrue($manager->isEnabled('forAllTargets', new FeatureContext('carol')));
        self::assertTrue($manager->isEnabled('forAllTargets', new FeatureContext('x', ['ROLE_SUPPORT'])));
        self::assertTrue($manager->isEnabled('forAllTargets', new FeatureContext('x', [], ['pilot'])));
        self::assertFalse($manager->isEnabled('forAllTargets', new FeatureContext('x', ['ROLE_USER'], ['support'])));
    }

    public function testAnonymous(): void
    {
        self::setAppFeatures(['test' => true]);
        self::bootKernel();
        $manager = self::manager();

        self::assertTrue($manager->isEnabled('globalOn'));
        self::assertTrue($manager->isEnabled('test'));
        self::assertTrue($manager->isEnabled('forEveryoneAndDave'), 'globally enabled, also anonymously');
        self::assertFalse($manager->isEnabled('globalOff'));
        self::assertFalse($manager->isEnabled('forAlice'));
        self::assertFalse($manager->isEnabled('forBetaTesters'));
        self::assertFalse($manager->isEnabled('forPilots'));
        self::assertFalse($manager->isEnabled('missionDocuments'));
    }

    public function testNoContextCarriesOverToTheNextRequest(): void
    {
        $client = self::createClient();
        // one kernel and one container for all requests, like a long-running worker (services are reset in between)
        $client->disableReboot();
        $manager = self::manager();

        self::assertSame(200, self::get($client, '/route/targeted', 'alice'));
        self::assertSame(404, self::get($client, '/route/targeted'));
        self::assertSame(404, self::get($client, '/route/targeted', 'dave'));
        self::assertSame(200, self::get($client, '/route/targeted', 'alice'));
        self::assertSame(404, self::get($client, '/attributes/targeted', 'alice'));
        self::assertSame(200, self::get($client, '/attributes/targeted', 'bob'));
        self::assertSame(404, self::get($client, '/attributes/targeted'));

        self::assertSame($manager, self::manager(), 'the same manager served all requests');
        self::assertSame(['route_targeted', 'route_targeted'], array_values(array_filter(ExecutionLog::$actions, static fn (string $action): bool => 'route_targeted' === $action)));
    }

    public function testFollowsTheTokenOfTheMoment(): void
    {
        self::bootKernel();
        $manager = self::manager();

        self::logIn('alice');
        self::assertTrue($manager->isEnabled('forAlice'));
        self::logIn('dave');
        self::assertFalse($manager->isEnabled('forAlice'));
        self::assertTrue($manager->isEnabled('forEveryoneAndDave'));
        self::logIn('bob');
        self::assertTrue($manager->isEnabled('forBetaTesters'));
        self::logIn(null);
        self::assertFalse($manager->isEnabled('forAlice'));
        self::assertFalse($manager->isEnabled('forBetaTesters'));
    }

    public function testTheServiceOfTheReadme(): void
    {
        self::bootKernel();
        $service = static::getContainer()->get(MissionService::class);
        self::assertInstanceOf(MissionService::class, $service);

        self::assertFalse($service->canUseDocuments());
        self::logIn('carol');
        self::assertTrue($service->canUseDocuments());

        self::assertTrue($service->canUseDocumentsFor(new User(Uuid::v7(), 'user-123')));
        self::assertTrue($service->canUseDocumentsFor(new User(Uuid::v7(), 'user-999', ['ROLE_USER'], [new Group('pilot')])));
        self::assertTrue($service->canUseDocumentsFor(new User(Uuid::v7(), 'user-999', ['ROLE_ADMIN'])), 'role hierarchy');
        self::assertFalse($service->canUseDocumentsFor(new User(Uuid::v7(), 'user-999', ['ROLE_USER'], [new Group('support')])));
        self::assertFalse($service->showsLegacyIcons());
    }

    private static function logIn(?string $username): void
    {
        $tokenStorage = static::getContainer()->get('security.token_storage');
        self::assertInstanceOf(TokenStorageInterface::class, $tokenStorage);
        if (null === $username) {
            $tokenStorage->setToken(null);

            return;
        }
        $user = (new UserProvider())->loadUserByIdentifier($username);
        $tokenStorage->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
    }
}
