<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\EventListener;

use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Vivace\FeatureFlagBundle\Attribute\FeatureDisabled;
use Vivace\FeatureFlagBundle\Attribute\FeatureEnabled;
use Vivace\FeatureFlagBundle\FeatureFlagManagerInterface;

/**
 * Gates a controller on features, before it runs (kernel.controller): the route defaults "_feature_enabled" and
 * "_feature_disabled" (a name or a list of names) and the attributes #[FeatureEnabled] and #[FeatureDisabled] of the
 * controller's class, its parent classes and its method. All conditions must be met; the first one that is not ends
 * the request with a 404.
 *
 * It gates the controller call only: whatever answers earlier (an authenticator on its check path, a fragment of
 * another route) is not covered, see "What a gate does not cover" in the README.
 */
final class FeatureGateListener
{
    public const ROUTE_ENABLED = '_feature_enabled';

    public const ROUTE_DISABLED = '_feature_disabled';

    /**
     * Last on kernel.controller: after every listener that may still replace the controller (Symfony 8.1 handles its
     * controller attributes at -10000), so the gate applies to the controller that runs; and before the controller's
     * arguments are resolved, so no entity is loaded and no payload validated for a feature that is off.
     */
    public const PRIORITY = -10001;

    /**
     * The route default of novaway/feature-flag-bundle; left over after a migration it would no longer gate anything.
     */
    private const NOVAWAY_ROUTE_OPTION = '_features';

    /**
     * @param \Closure(): FeatureFlagManagerInterface $features the manager, created only for a request with a gate:
     *                                                          an invalid feature configuration (e.g. broken JSON in
     *                                                          an environment variable) then fails only those
     *                                                          requests, not every page and the error page
     */
    public function __construct(
        private readonly \Closure $features,
    ) {
    }

    public function onKernelController(ControllerEvent $event): void
    {
        $attributes = $event->getRequest()->attributes;
        if ($attributes->has(self::NOVAWAY_ROUTE_OPTION)) {
            throw new \LogicException(\sprintf('The route default "%s" of novaway/feature-flag-bundle is not supported; use "%s" and "%s" (see doc/MIGRATING_FROM_NOVAWAY.md of vivace-project/feature-flag-bundle).', self::NOVAWAY_ROUTE_OPTION, self::ROUTE_ENABLED, self::ROUTE_DISABLED));
        }

        $enabled = $attributes->has(self::ROUTE_ENABLED) ? self::routeNames($attributes->get(self::ROUTE_ENABLED), self::ROUTE_ENABLED) : [];
        $disabled = $attributes->has(self::ROUTE_DISABLED) ? self::routeNames($attributes->get(self::ROUTE_DISABLED), self::ROUTE_DISABLED) : [];
        foreach (self::gateAttributes($event) as $attribute) {
            if ($attribute instanceof FeatureEnabled) {
                $enabled[] = $attribute->name;
            } else {
                $disabled[] = $attribute->name;
            }
        }

        if ([] === $enabled && [] === $disabled) {
            return;
        }

        $features = ($this->features)();
        foreach ($enabled as $name) {
            if (!$features->isEnabled($name)) {
                throw new NotFoundHttpException(\sprintf('The feature "%s" is not enabled.', $name));
            }
        }
        foreach ($disabled as $name) {
            if ($features->isEnabled($name)) {
                throw new NotFoundHttpException(\sprintf('The feature "%s" is enabled.', $name));
            }
        }
    }

    /**
     * The feature names of a route default: one name or a non-empty list of names. Anything else, also null or an
     * empty list, is an error in the routing configuration and must not silently open the route.
     *
     * @return list<string>
     */
    private static function routeNames(mixed $value, string $option): array
    {
        $names = \is_array($value) ? $value : [$value];
        if ([] === $names || !array_is_list($names)) {
            throw new \LogicException(\sprintf('The route default "%s" must be a feature name or a non-empty list of feature names, got %s.', $option, [] === $names ? 'an empty list' : 'a map'));
        }
        foreach ($names as $name) {
            if (!\is_string($name) || '' === trim($name)) {
                throw new \LogicException(\sprintf('The route default "%s" must be a feature name or a non-empty list of feature names, got %s.', $option, get_debug_type($name)));
            }
        }

        return $names;
    }

    /**
     * The gate attributes of the controller: those Symfony reflects on the controller's class and method, plus those
     * on its parent classes. PHP does not inherit attributes (nor does Symfony's #[IsGranted]), but a gate on a base
     * controller must not silently fall away for the controllers that extend it.
     *
     * @return list<FeatureEnabled|FeatureDisabled>
     */
    private static function gateAttributes(ControllerEvent $event): array
    {
        $declared = $event->getAttributes();
        $attributes = [];
        foreach ([...$declared[FeatureEnabled::class] ?? [], ...$declared[FeatureDisabled::class] ?? []] as $attribute) {
            if ($attribute instanceof FeatureEnabled || $attribute instanceof FeatureDisabled) {
                $attributes[] = $attribute;
            }
        }

        $class = self::controllerClass($event->getController());
        for ($parent = null === $class ? false : get_parent_class($class); false !== $parent; $parent = get_parent_class($parent)) {
            $reflection = new \ReflectionClass($parent);
            foreach ([...$reflection->getAttributes(FeatureEnabled::class), ...$reflection->getAttributes(FeatureDisabled::class)] as $attribute) {
                $attributes[] = $attribute->newInstance();
            }
        }

        return $attributes;
    }

    /**
     * The class of a controller, as Symfony determines it for the attributes ($object, "Class::method", invokable
     * object); null for closures.
     *
     * @return class-string|null
     */
    private static function controllerClass(callable $controller): ?string
    {
        if (\is_array($controller)) {
            $controller = $controller[0];
        } elseif (\is_string($controller) && str_contains($controller, '::')) {
            $controller = explode('::', $controller, 2)[0];
        }

        if (\is_object($controller)) {
            return $controller instanceof \Closure ? null : $controller::class;
        }

        return \is_string($controller) && class_exists($controller) ? $controller : null;
    }
}
