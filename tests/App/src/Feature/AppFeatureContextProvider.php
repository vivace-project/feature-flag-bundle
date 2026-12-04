<?php

declare(strict_types=1);

namespace App\Feature;

use App\Entity\Group;
use App\Entity\User;
use Vivace\FeatureFlagBundle\FeatureContext;
use Vivace\FeatureFlagBundle\FeatureContextProviderInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * The feature context of this application: the user's UUID instead of the login name (stable when the e-mail
 * address changes), the roles of the security token and the codes of the user's groups.
 */
final class AppFeatureContextProvider implements FeatureContextProviderInterface
{
    public function __construct(
        private readonly Security $security,
    ) {
    }

    public function getContext(): FeatureContext
    {
        // read on every call and never stored: the bundle asks again for each check
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            return new FeatureContext();
        }

        return new FeatureContext(
            userId: $user->getId()->toRfc4122(),
            roles: array_values($this->security->getToken()?->getRoleNames() ?? []),
            groups: array_map(static fn (Group $group): string => $group->getCode(), $user->getGroups()),
        );
    }
}
