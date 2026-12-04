<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Tests\App\Security;

use App\Entity\Group;
use App\Entity\User;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;
use Symfony\Component\Uid\Uuid;

/**
 * The users of the tests; the password is the identifier.
 *
 * - alice: ROLE_USER, group "pilot"
 * - bob: ROLE_ADMIN, which includes ROLE_BETA_TESTER through the role hierarchy
 * - carol: ROLE_BETA_TESTER
 * - dave: ROLE_USER, group "support"
 *
 * @implements UserProviderInterface<User>
 */
final class UserProvider implements UserProviderInterface
{
    public const ALICE_ID = '0190f1a2-7b3c-7d4e-8f50-a1b2c3d4e5f6';

    public function loadUserByIdentifier(string $identifier): UserInterface
    {
        return match ($identifier) {
            'alice' => new User(Uuid::fromString(self::ALICE_ID), 'alice', ['ROLE_USER'], [new Group('pilot')]),
            'bob' => new User(Uuid::fromString('0190f1a2-7b3c-7d4e-8f50-0000000000b0'), 'bob', ['ROLE_ADMIN']),
            'carol' => new User(Uuid::fromString('0190f1a2-7b3c-7d4e-8f50-0000000000c0'), 'carol', ['ROLE_BETA_TESTER']),
            'dave' => new User(Uuid::fromString('0190f1a2-7b3c-7d4e-8f50-0000000000d0'), 'dave', ['ROLE_USER'], [new Group('support')]),
            default => throw new UserNotFoundException(),
        };
    }

    public function refreshUser(UserInterface $user): UserInterface
    {
        return $this->loadUserByIdentifier($user->getUserIdentifier());
    }

    public function supportsClass(string $class): bool
    {
        return User::class === $class;
    }
}
