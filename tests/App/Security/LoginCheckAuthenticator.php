<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Tests\App\Security;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Vivace\FeatureFlagBundle\Tests\App\ExecutionLog;

/**
 * Signs in as alice on /login-check and answers itself, before any controller, like form_login on its check path
 * (config/security.yaml). Records that it ran.
 */
final class LoginCheckAuthenticator extends AbstractAuthenticator
{
    public function supports(Request $request): ?bool
    {
        return '/login-check' === $request->getPathInfo();
    }

    public function authenticate(Request $request): Passport
    {
        ExecutionLog::record('authenticated');

        return new SelfValidatingPassport(new UserBadge('alice'));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return new Response('Signed in');
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        return new Response('Not signed in', Response::HTTP_UNAUTHORIZED);
    }
}
