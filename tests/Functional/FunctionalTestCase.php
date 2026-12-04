<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\KernelInterface;
use Vivace\FeatureFlagBundle\FeatureFlagManagerInterface;
use Vivace\FeatureFlagBundle\Tests\App\ExecutionLog;
use Vivace\FeatureFlagBundle\Tests\App\Kernel;

/**
 * Tests against the test application (tests/App). Options of bootKernel() and createClient(): "variant" and
 * "features" (see Kernel), "config" (further configuration files).
 */
abstract class FunctionalTestCase extends WebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ExecutionLog::reset();
        self::setAppFeatures(null);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        self::setAppFeatures(null);
    }

    protected static function createKernel(array $options = []): KernelInterface
    {
        return new Kernel(
            $options['environment'] ?? 'test',
            $options['debug'] ?? true,
            $options['variant'] ?? Kernel::FULL,
            $options['features'] ?? Kernel::DOCUMENTATION,
            $options['config'] ?? [],
        );
    }

    /**
     * Sets the environment variable APP_FEATURES (null removes it). The container reads it when it creates the
     * manager, so it applies to the next kernel that boots.
     *
     * @param array<string, bool>|string|null $features
     */
    protected static function setAppFeatures(array|string|null $features): void
    {
        if (null === $features) {
            unset($_SERVER['APP_FEATURES'], $_ENV['APP_FEATURES']);
            putenv('APP_FEATURES');

            return;
        }
        $_SERVER['APP_FEATURES'] = $_ENV['APP_FEATURES'] = \is_string($features) ? $features : json_encode($features, \JSON_THROW_ON_ERROR);
    }

    protected static function manager(): FeatureFlagManagerInterface
    {
        $manager = static::getContainer()->get(FeatureFlagManagerInterface::class);
        self::assertInstanceOf(FeatureFlagManagerInterface::class, $manager);

        return $manager;
    }

    /**
     * A GET request as the given user (HTTP basic, the password is the identifier) or anonymously.
     */
    protected static function get(KernelBrowser $client, string $path, ?string $user = null): int
    {
        $client->request('GET', $path, [], [], null === $user ? [] : ['PHP_AUTH_USER' => $user, 'PHP_AUTH_PW' => $user]);

        return $client->getResponse()->getStatusCode();
    }
}
