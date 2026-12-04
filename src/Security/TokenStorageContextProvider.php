<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Security;

use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Vivace\FeatureFlagBundle\FeatureContext;
use Vivace\FeatureFlagBundle\FeatureContextProviderInterface;

/**
 * The bundle's context provider: the user identifier and the roles of the current security token, no groups. Without
 * a token storage (no SecurityBundle) or without a logged-in user, the context is the anonymous one.
 *
 * The token is read on every call; the token storage is reset between requests, so a context never carries over.
 */
final class TokenStorageContextProvider implements FeatureContextProviderInterface
{
    public function __construct(
        private readonly ?TokenStorageInterface $tokenStorage = null,
    ) {
    }

    public function getContext(): FeatureContext
    {
        $token = $this->tokenStorage?->getToken();
        if (null === $token || !$token->getUser() instanceof UserInterface) {
            return new FeatureContext();
        }

        return new FeatureContext(
            userId: $token->getUserIdentifier(),
            roles: array_values($token->getRoleNames()),
        );
    }
}
