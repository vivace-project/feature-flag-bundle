<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Tests\App;

use Knp\Bundle\MenuBundle\KnpMenuBundle;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Vivace\AdminBundle\VivaceAdminBundle;
use Vivace\BlockBundle\VivaceBlockBundle;
use Vivace\FeatureFlagBundle\VivaceFeatureFlagBundle;
use Vivace\Form\Bridge\Symfony\VivaceFormBundle;
use Vivace\Twig\Bridge\Symfony\VivaceTwigBundle;

/**
 * Test application. The variant picks the bundles around the feature flag bundle:
 *
 * - "full": FrameworkBundle, SecurityBundle (HTTP basic, users of UserProvider, role hierarchy) and TwigBundle, with
 *   the bundle's context provider
 * - "custom_provider": like "full", with the project's own context provider (App\Feature\AppFeatureContextProvider)
 * - "minimal": FrameworkBundle only, without security and Twig
 * - "admin": like "full", plus VivaceAdminBundle with the admins of config/admin.yaml (the integration of the admin)
 *
 * The features come from the example of the documentation (config/packages/), its variant with the option "json_env"
 * (config/json_env/) or the example of the migration guide (config/migration/), plus those of the tests
 * (config/test_features.yaml) and further files a test passes. Each combination has its own
 * container cache.
 */
final class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    public const FULL = 'full';

    public const CUSTOM_PROVIDER = 'custom_provider';

    public const MINIMAL = 'minimal';

    public const ADMIN = 'admin';

    public const DOCUMENTATION = 'packages';

    public const MIGRATION = 'migration';

    public const JSON_ENV = 'json_env';

    /**
     * @param list<string> $configFiles further configuration files, relative to config/
     */
    public function __construct(
        string $environment,
        bool $debug,
        private readonly string $variant = self::FULL,
        private readonly string $features = self::DOCUMENTATION,
        private readonly array $configFiles = [],
    ) {
        parent::__construct($environment, $debug);
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        if (self::MINIMAL !== $this->variant) {
            yield new SecurityBundle();
            yield new TwigBundle();
        }
        if (self::ADMIN === $this->variant) {
            yield new KnpMenuBundle();
            yield new VivaceBlockBundle();
            yield new VivaceTwigBundle();
            yield new VivaceFormBundle();
            yield new VivaceAdminBundle();
        }
        yield new VivaceFeatureFlagBundle();
    }

    public function getProjectDir(): string
    {
        return __DIR__;
    }

    public function getCacheDir(): string
    {
        return __DIR__.'/var/cache/'.$this->environment.'/'.$this->variant.'-'.$this->features.'-'.substr(md5(implode(',', $this->configFiles)), 0, 8);
    }

    public function getLogDir(): string
    {
        return __DIR__.'/var/log';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
        ]);
        // the 404 of a gate would be logged to stderr by Symfony's default logger
        $container->services()->set('logger', NullLogger::class);

        $container->import('config/services.yaml');
        $container->import('config/'.$this->features.'/vivace_feature_flag.yaml');
        $container->import('config/test_features.yaml');

        if (self::MINIMAL !== $this->variant) {
            $container->import('config/security.yaml');
            $container->extension('twig', ['default_path' => __DIR__.'/templates', 'strict_variables' => true]);
        }
        if (self::CUSTOM_PROVIDER === $this->variant) {
            $container->import('config/services_custom_provider.yaml');
        }
        if (self::ADMIN === $this->variant) {
            $container->import('config/admin.yaml');
        }

        foreach ($this->configFiles as $file) {
            $container->import('config/'.$file);
        }
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('config/routes.yaml');
        $routes->import('config/test_routes.yaml');
        $routes->import(__DIR__.'/Controller/', 'attribute');
        if (self::ADMIN === $this->variant) {
            $routes->import('config/admin_routes.yaml');
        }
    }
}
