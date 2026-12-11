<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle;

/**
 * The switches of the option "json_env": an environment variable with a JSON object of feature names and booleans,
 * e.g. APP_FEATURES='{"reports":false,"newCheckout":true}'. A name in it replaces "enabled" of that feature; users,
 * roles and groups stay. Missing or empty counts as {}.
 *
 * Strict where a value is wrong, lenient where a name is: invalid JSON, anything but an object, or a value that is not
 * true or false is an error (never silently false); a name that is not configured is ignored, so the variable may
 * already list a feature of the next release or still list a removed one. debug:feature-flags shows such names.
 *
 * @phpstan-import-type Feature from FeatureFlagManager
 */
final class EnvironmentOverrides
{
    /** @var array<string, bool>|null */
    private ?array $values = null;

    /**
     * @param string  $variable the name of the environment variable, for messages
     * @param ?string $json     its value; null when it is missing or empty
     */
    public function __construct(
        public readonly string $variable,
        private readonly ?string $json,
    ) {
    }

    /**
     * The switches by feature name, as the variable holds them.
     *
     * @return array<string, bool>
     *
     * @throws \UnexpectedValueException if the variable holds anything but a JSON object of booleans
     */
    public function values(): array
    {
        return $this->values ??= $this->parse();
    }

    /**
     * The features with "enabled" replaced where the variable names them.
     *
     * @param array<string, Feature> $features
     *
     * @return array<string, Feature>
     */
    public function apply(array $features): array
    {
        foreach ($this->values() as $name => $enabled) {
            if (isset($features[$name])) {
                $features[$name]['enabled'] = $enabled;
            }
        }

        return $features;
    }

    /**
     * The names in the variable that are not configured features.
     *
     * @param array<string, mixed> $features
     *
     * @return list<string>
     */
    public function unknown(array $features): array
    {
        return array_values(array_filter(array_keys($this->values()), static fn (string $name): bool => !isset($features[$name])));
    }

    /**
     * @return array<string, bool>
     */
    private function parse(): array
    {
        if (null === $this->json || '' === trim($this->json)) {
            return [];
        }

        try {
            $decoded = json_decode($this->json, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new \UnexpectedValueException(\sprintf('The environment variable "%s" (option "json_env" of vivace_feature_flag) is not valid JSON: %s.', $this->variable, $exception->getMessage()), 0, $exception);
        }

        if (!\is_array($decoded) || ([] !== $decoded && array_is_list($decoded))) {
            throw new \UnexpectedValueException(\sprintf('The environment variable "%s" (option "json_env" of vivace_feature_flag) must hold a JSON object of feature names and booleans, got %s.', $this->variable, get_debug_type($decoded)));
        }

        $values = [];
        foreach ($decoded as $name => $enabled) {
            if (!\is_bool($enabled)) {
                throw new \UnexpectedValueException(\sprintf('The feature "%s" in the environment variable "%s" (option "json_env" of vivace_feature_flag) must be true or false, got %s.', $name, $this->variable, get_debug_type($enabled)));
            }
            // a numeric name ("1") is an integer key in PHP
            $values[(string) $name] = $enabled;
        }

        return $values;
    }
}
