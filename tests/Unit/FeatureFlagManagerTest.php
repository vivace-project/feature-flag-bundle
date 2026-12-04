<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Role\RoleHierarchy;
use Vivace\FeatureFlagBundle\FeatureContext;
use Vivace\FeatureFlagBundle\FeatureContextProviderInterface;
use Vivace\FeatureFlagBundle\FeatureFlagManager;

final class FeatureFlagManagerTest extends TestCase
{
    private const FEATURES = [
        'on' => ['enabled' => true, 'users' => [], 'roles' => [], 'groups' => []],
        'off' => ['enabled' => false, 'users' => [], 'roles' => [], 'groups' => []],
        'Mixed.Case-Name' => ['enabled' => true, 'users' => [], 'roles' => [], 'groups' => []],
        '123' => ['enabled' => true, 'users' => [], 'roles' => [], 'groups' => []],
        'users' => ['enabled' => false, 'users' => ['user-123', 'Alice'], 'roles' => [], 'groups' => []],
        'roles' => ['enabled' => false, 'users' => [], 'roles' => ['ROLE_BETA_TESTER'], 'groups' => []],
        'groups' => ['enabled' => false, 'users' => [], 'roles' => [], 'groups' => ['pilot']],
        'all' => ['enabled' => false, 'users' => ['user-123'], 'roles' => ['ROLE_BETA_TESTER'], 'groups' => ['pilot']],
        'globalAndUsers' => ['enabled' => true, 'users' => ['user-123'], 'roles' => [], 'groups' => []],
    ];

    /**
     * @return iterable<string, array{string, ?FeatureContext, bool}>
     */
    public static function evaluations(): iterable
    {
        $anonymous = new FeatureContext();
        $user = new FeatureContext('user-123');
        $beta = new FeatureContext('user-999', ['ROLE_USER', 'ROLE_BETA_TESTER']);
        $pilot = new FeatureContext('user-999', ['ROLE_USER'], ['support', 'pilot']);
        $nobody = new FeatureContext('user-999', ['ROLE_USER'], ['support']);

        yield 'global on, anonymous' => ['on', $anonymous, true];
        yield 'global on, user' => ['on', $nobody, true];
        yield 'global off, anonymous' => ['off', $anonymous, false];
        yield 'global off, user' => ['off', $user, false];
        yield 'unknown feature' => ['unknown', $user, false];
        yield 'unknown feature, anonymous' => ['unknown', $anonymous, false];

        yield 'names are case-sensitive: exact' => ['Mixed.Case-Name', $anonymous, true];
        yield 'names are case-sensitive: lower case' => ['mixed.case-name', $anonymous, false];
        yield 'numeric name' => ['123', $anonymous, true];
        yield 'name with a space' => [' on', $anonymous, false];

        yield 'user listed' => ['users', $user, true];
        yield 'user not listed' => ['users', $nobody, false];
        yield 'user ids are case-sensitive' => ['users', new FeatureContext('alice'), false];
        yield 'user ids are exact' => ['users', new FeatureContext('user-12'), false];
        yield 'anonymous, users' => ['users', $anonymous, false];

        yield 'role listed' => ['roles', $beta, true];
        yield 'role not listed' => ['roles', $nobody, false];
        yield 'roles are case-sensitive' => ['roles', new FeatureContext(null, ['role_beta_tester']), false];
        yield 'role without user' => ['roles', new FeatureContext(null, ['ROLE_BETA_TESTER']), true];
        yield 'anonymous, roles' => ['roles', $anonymous, false];

        yield 'group listed' => ['groups', $pilot, true];
        yield 'group not listed' => ['groups', $nobody, false];
        yield 'anonymous, groups' => ['groups', $anonymous, false];

        yield 'all rules: user alone' => ['all', $user, true];
        yield 'all rules: role alone' => ['all', $beta, true];
        yield 'all rules: group alone' => ['all', $pilot, true];
        yield 'all rules: none matches' => ['all', $nobody, false];
        yield 'all rules: anonymous' => ['all', $anonymous, false];
        yield 'all rules: the group of one user and the id of another do not combine' => ['all', new FeatureContext('user-999', [], ['support']), false];

        yield 'global on with users: anonymous' => ['globalAndUsers', $anonymous, true];
        yield 'global on with users: other user' => ['globalAndUsers', $nobody, true];
    }

    #[DataProvider('evaluations')]
    public function testEvaluatesTheExplicitContext(string $name, ?FeatureContext $context, bool $expected): void
    {
        $manager = new FeatureFlagManager(self::FEATURES, $this->failingProvider());

        self::assertSame($expected, $manager->isEnabled($name, $context));
        self::assertSame(!$expected, $manager->isDisabled($name, $context));
    }

    #[DataProvider('evaluations')]
    public function testEvaluatesTheContextOfTheProvider(string $name, ?FeatureContext $context, bool $expected): void
    {
        $manager = new FeatureFlagManager(self::FEATURES, $this->provider($context ?? new FeatureContext()));

        self::assertSame($expected, $manager->isEnabled($name));
        self::assertSame(!$expected, $manager->isDisabled($name));
    }

    public function testTheGivenContextWinsOverTheProvider(): void
    {
        $manager = new FeatureFlagManager(self::FEATURES, $this->provider(new FeatureContext('user-123')));

        self::assertTrue($manager->isEnabled('users'));
        self::assertFalse($manager->isEnabled('users', new FeatureContext('user-999')));
        self::assertTrue($manager->isDisabled('users', new FeatureContext()));
    }

    public function testAsksTheProviderOnEveryCheckThatNeedsAContext(): void
    {
        $provider = new class implements FeatureContextProviderInterface {
            /** @var list<FeatureContext> */
            public array $contexts = [];
            public int $calls = 0;

            public function getContext(): FeatureContext
            {
                return $this->contexts[$this->calls++] ?? new FeatureContext();
            }
        };
        $provider->contexts = [new FeatureContext('user-123'), new FeatureContext('user-999'), new FeatureContext('user-123')];
        $manager = new FeatureFlagManager(self::FEATURES, $provider);

        // a global or unknown flag needs no context
        self::assertTrue($manager->isEnabled('on'));
        self::assertFalse($manager->isEnabled('off'));
        self::assertFalse($manager->isEnabled('unknown'));
        self::assertSame(0, $provider->calls);

        // each check gets the context of the moment, nothing is kept
        self::assertTrue($manager->isEnabled('users'));
        self::assertFalse($manager->isEnabled('users'));
        self::assertTrue($manager->isEnabled('users'));
        self::assertSame(3, $provider->calls);
    }

    public function testResolvesTheRoleHierarchyForGivenAndProvidedContexts(): void
    {
        $hierarchy = new RoleHierarchy(['ROLE_ADMIN' => ['ROLE_BETA_TESTER']]);
        $admin = new FeatureContext('admin', ['ROLE_ADMIN']);

        $withHierarchy = new FeatureFlagManager(self::FEATURES, $this->provider($admin), $hierarchy);
        self::assertTrue($withHierarchy->isEnabled('roles'));
        self::assertTrue($withHierarchy->isEnabled('roles', $admin));
        self::assertFalse($withHierarchy->isEnabled('roles', new FeatureContext('user', ['ROLE_USER'])));

        // without a hierarchy only the roles of the context count
        $withoutHierarchy = new FeatureFlagManager(self::FEATURES, $this->provider($admin));
        self::assertFalse($withoutHierarchy->isEnabled('roles'));
        self::assertFalse($withoutHierarchy->isEnabled('roles', $admin));
    }

    public function testWithoutFeaturesEverythingIsDisabled(): void
    {
        $manager = new FeatureFlagManager([], $this->failingProvider());

        self::assertFalse($manager->isEnabled('on'));
        self::assertTrue($manager->isDisabled('on'));
    }

    private function provider(FeatureContext $context): FeatureContextProviderInterface
    {
        return new class($context) implements FeatureContextProviderInterface {
            public function __construct(private readonly FeatureContext $context)
            {
            }

            public function getContext(): FeatureContext
            {
                return $this->context;
            }
        };
    }

    private function failingProvider(): FeatureContextProviderInterface
    {
        return new class implements FeatureContextProviderInterface {
            public function getContext(): FeatureContext
            {
                throw new \LogicException('An explicit context must not ask the provider.');
            }
        };
    }
}
