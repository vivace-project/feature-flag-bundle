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
use Vivace\FeatureFlagBundle\Gate\FeatureConditions;
use Vivace\FeatureFlagBundle\Http\RouteConditions;

/**
 * Gates a controller on features, before it runs (kernel.controller): the conditions of the route (the route defaults
 * "_feature_enabled" and "_feature_disabled", a name or a list of names, and the route resolvers; RouteConditions)
 * and the attributes #[FeatureEnabled] and #[FeatureDisabled] of the controller's class, its parent classes and its
 * method. All conditions must be met; the first one that is not ends the request with a 404. With the gate before
 * the firewall (RouteGateListener) it checks the conditions of the route once more, now with the logged-in user.
 *
 * It gates the controller call only: whatever answers earlier (an authenticator on its check path, a fragment of
 * another route) is not covered, see "What a Gate Does Not Cover" in doc/gates.rst.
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
     * @param \Closure(): FeatureFlagManagerInterface $features the manager, created only for a request with a gate:
     *                                                          an invalid feature configuration (e.g. broken JSON in
     *                                                          an environment variable) then fails only those
     *                                                          requests, not every page and the error page
     */
    public function __construct(
        private readonly \Closure $features,
        private readonly RouteConditions $routes = new RouteConditions(),
    ) {
    }

    public function onKernelController(ControllerEvent $event): void
    {
        $conditions = [...$this->routes->of($event->getRequest()), ...self::gateAttributes($event)];
        if ([] === $conditions) {
            return;
        }

        $unmet = FeatureConditions::firstUnmet(($this->features)(), $conditions);
        if (null !== $unmet) {
            throw new NotFoundHttpException(\sprintf('The feature "%s" is %s.', $unmet->name, $unmet instanceof FeatureEnabled ? 'not enabled' : 'enabled'));
        }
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
