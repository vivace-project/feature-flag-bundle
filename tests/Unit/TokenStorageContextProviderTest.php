<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Vivace\FeatureFlagBundle\FeatureContext;
use Vivace\FeatureFlagBundle\Security\TokenStorageContextProvider;

final class TokenStorageContextProviderTest extends TestCase
{
    public function testWithoutSecurityTheContextIsAnonymous(): void
    {
        self::assertEquals(new FeatureContext(), (new TokenStorageContextProvider())->getContext());
    }

    public function testWithoutATokenTheContextIsAnonymous(): void
    {
        self::assertEquals(new FeatureContext(), (new TokenStorageContextProvider(new TokenStorage()))->getContext());
    }

    public function testATokenWithoutUserIsAnonymous(): void
    {
        $storage = new TokenStorage();
        $storage->setToken(new NullToken());

        self::assertEquals(new FeatureContext(), (new TokenStorageContextProvider($storage))->getContext());
    }

    public function testReadsIdentifierAndRolesOfTheCurrentToken(): void
    {
        $storage = new TokenStorage();
        $provider = new TokenStorageContextProvider($storage);

        $storage->setToken(new UsernamePasswordToken(new InMemoryUser('alice', null, ['ROLE_USER']), 'main', ['ROLE_USER']));
        self::assertEquals(new FeatureContext('alice', ['ROLE_USER']), $provider->getContext());

        // the token of the moment: a new one, then none
        $storage->setToken(new UsernamePasswordToken(new InMemoryUser('bob', null, ['ROLE_ADMIN']), 'main', ['ROLE_ADMIN', 'ROLE_USER']));
        self::assertEquals(new FeatureContext('bob', ['ROLE_ADMIN', 'ROLE_USER']), $provider->getContext());

        $storage->setToken(null);
        self::assertEquals(new FeatureContext(), $provider->getContext());
    }
}
