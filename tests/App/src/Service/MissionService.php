<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Group;
use App\Entity\User;
use App\Service\Feature\FeatureFlags;
use Vivace\FeatureFlagBundle\FeatureContext;
use Vivace\FeatureFlagBundle\FeatureFlagManagerInterface;

final class MissionService
{
    public function __construct(
        private readonly FeatureFlagManagerInterface $features,
    ) {
    }

    // for the current user (or anonymous), from the context provider
    public function canUseDocuments(): bool
    {
        return $this->features->isEnabled(FeatureFlags::MISSION_DOCUMENTS);
    }

    /**
     * For another user, e.g. in a Messenger handler that loaded the user by the ID in its message: the given context
     * wins. Build it from the stored user, never from roles or groups that a request or a message supplies.
     */
    public function canUseDocumentsFor(User $user): bool
    {
        return $this->features->isEnabled(
            FeatureFlags::MISSION_DOCUMENTS,
            new FeatureContext(
                userId: $user->getUserIdentifier(),
                roles: $user->getRoles(),
                groups: array_map(static fn (Group $group): string => $group->getCode(), $user->getGroups()),
            ),
        );
    }

    public function showsLegacyIcons(): bool
    {
        return $this->features->isDisabled(FeatureFlags::MISSION_FLAGS_ICONS);
    }
}
