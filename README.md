# vivace-project/feature-flag-bundle

Lean feature flags for Symfony 7.4 and 8: switch features on and off in the configuration (also from environment
variables), enable them in addition for single users, roles and groups, and check them in PHP, in Twig, with
controller attributes and with route defaults. The same attributes gate console commands and the admins of the
Vivace admin. Flags are configuration, not data: no database, no admin UI, no access control.

`vivace-project/feature-flag-bundle` is part of [Vivace](https://vivace-project.org/), a lean, independent open-source
ecosystem for Symfony, built from selected Sonata components and maintained for the long term. It is not one of the
core packages: it has its own repository, its own issues and its own releases, and it works in any Symfony application.

## Requirements

- PHP 8.2 or newer (Symfony 8 itself requires PHP 8.4)
- Symfony 7.4 or 8.x
- Optional: `symfony/security-bundle` to target the logged-in user and their roles, `twig/twig` with
  `symfony/twig-bundle` for the Twig functions, `symfony/console` for the gate of the console commands and
  `debug:feature-flags`, `vivace-project/admin-bundle` for the gate of the admins

## Installation

```bash
composer require vivace-project/feature-flag-bundle
```

Symfony Flex registers the bundle. Without Flex, add `Vivace\FeatureFlagBundle\VivaceFeatureFlagBundle::class =>
['all' => true]` to `config/bundles.php`.

## Example

```yaml
# config/packages/vivace_feature_flag.yaml
vivace_feature_flag:
    features:
        newCheckout: '%env(bool:NEW_CHECKOUT)%'   # NEW_CHECKOUT=1 in .env.local
        salesReport:
            enabled: false
            roles: ['ROLE_BETA_TESTER']
```

```php
use Symfony\Component\HttpFoundation\Response;
use Vivace\FeatureFlagBundle\Attribute\FeatureEnabled;

#[FeatureEnabled(name: 'salesReport')]   // 404 unless the feature is enabled for the current user
public function report(): Response
{
    // ...
}
```

```twig
{% if feature_enabled('newCheckout') %}
    {% include 'checkout/new.html.twig' %}
{% endif %}
```

In services, inject `Vivace\FeatureFlagBundle\FeatureFlagManagerInterface` and call `isEnabled('salesReport')`.

## Documentation

Read the documentation at [docs.vivace-project.org](https://docs.vivace-project.org/feature-flag-bundle/) or in
[`doc/`](doc/index.rst). To replace `novaway/feature-flag-bundle`, see
[Migrating from novaway/feature-flag-bundle](doc/novaway-migration.rst).

## Contributing and security

Issues and pull requests are welcome in this repository, see [CONTRIBUTING.md](CONTRIBUTING.md). Please report
security issues privately, see [.github/SECURITY.md](.github/SECURITY.md).

## License

Released under the MIT License, see [LICENSE](LICENSE): Copyright (c) 2026 [Byteworks GmbH](https://byteworks.ch).
