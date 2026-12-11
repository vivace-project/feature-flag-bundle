<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Console;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Vivace\FeatureFlagBundle\EnvironmentOverrides;

/**
 * debug:feature-flags: the configured features as this process sees them, with the environment variables resolved:
 * global switch and where it comes from, users, roles, groups, description. Names in the variable of "json_env" that
 * are not configured are listed as a warning (a typo there is otherwise silent).
 *
 * @phpstan-type FeatureConfig array{enabled: bool, description: ?string, users: list<string>, roles: list<string>, groups: list<string>}
 */
final class DebugFeatureFlagsCommand extends Command
{
    public const NAME = 'debug:feature-flags';

    /**
     * @param array<string, FeatureConfig> $features as configured, "enabled" resolved from the environment
     */
    public function __construct(
        private readonly array $features,
        private readonly ?EnvironmentOverrides $overrides = null,
    ) {
        parent::__construct(self::NAME);
    }

    protected function configure(): void
    {
        $this->setDescription('Show the feature flags with their values in this environment');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        try {
            $switched = $this->overrides?->values() ?? [];
        } catch (\UnexpectedValueException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        if ([] === $this->features) {
            $io->note('No features are configured (vivace_feature_flag.features).');
        } else {
            $rows = [];
            foreach ($this->features as $name => $feature) {
                $fromVariable = null !== $this->overrides && \array_key_exists($name, $switched);
                $enabled = $fromVariable ? $switched[$name] : $feature['enabled'];
                $rows[] = [
                    $name,
                    ($enabled ? 'on' : 'off').($fromVariable ? ' ('.$this->overrides->variable.')' : ''),
                    implode(', ', $feature['users']),
                    implode(', ', $feature['roles']),
                    implode(', ', $feature['groups']),
                    $feature['description'] ?? '',
                ];
            }
            $io->table(['Feature', 'Enabled', 'Users', 'Roles', 'Groups', 'Description'], $rows);
            $io->text('"Enabled" applies to everyone; users, roles and groups enable a feature in addition. Unknown features are off.');
        }

        if (null !== $this->overrides && [] !== $unknown = $this->overrides->unknown($this->features)) {
            $io->warning(\sprintf('The environment variable "%s" names features that are not configured; they are ignored: %s.', $this->overrides->variable, implode(', ', $unknown)));
        }

        return Command::SUCCESS;
    }
}
