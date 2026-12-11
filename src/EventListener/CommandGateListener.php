<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\EventListener;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Command\LazyCommand;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Vivace\FeatureFlagBundle\Attribute\FeatureEnabled;
use Vivace\FeatureFlagBundle\Console\CommandFeatureResolverInterface;
use Vivace\FeatureFlagBundle\FeatureFlagManagerInterface;
use Vivace\FeatureFlagBundle\Gate\FeatureConditions;

/**
 * Gates console commands on features, before they run (console.command): #[FeatureEnabled] and #[FeatureDisabled]
 * of the command's class, its parent classes and, for an invokable command, of the invoked class and method, plus the
 * conditions of the CommandFeatureResolverInterface services. If one is not met, the command does not run: it says
 * why on the error output and ends with ConsoleCommandEvent::RETURN_CODE_DISABLED (113).
 *
 * Only commands run by the console application dispatch the event: a command started with $command->run() in code is
 * not gated. Commands have no logged-in user, so only "enabled" counts (users, roles and groups never match).
 */
final class CommandGateListener
{
    /**
     * Before the listeners at the default priority (e.g. one that takes a lock for the command), after Symfony's own
     * (the profiler at 4096, the error handler at 2048).
     */
    public const PRIORITY = 64;

    /** Whether Command::getCode() exists (Symfony 7.3 and later). */
    private static ?bool $hasCode = null;

    /**
     * @param \Closure(): FeatureFlagManagerInterface   $features  the manager, created only for a command with
     *                                                             conditions
     * @param iterable<CommandFeatureResolverInterface> $resolvers
     */
    public function __construct(
        private readonly \Closure $features,
        private readonly iterable $resolvers = [],
    ) {
    }

    public function onConsoleCommand(ConsoleCommandEvent $event): void
    {
        $command = $event->getCommand();
        if (null === $command) {
            return;
        }
        if ($command instanceof LazyCommand) {
            $command = $command->getCommand();
        }

        [$class, $method] = self::implementation($command);
        $conditions = FeatureConditions::ofClass($class, $method);
        foreach ($this->resolvers as $resolver) {
            $conditions = [...$conditions, ...FeatureConditions::fromResolver($resolver->conditionsFor($command, $class), $resolver)];
        }
        if ([] === $conditions) {
            return;
        }

        $unmet = FeatureConditions::firstUnmet(($this->features)(), $conditions);
        if (null === $unmet) {
            return;
        }

        $output = $event->getOutput();
        if ($output instanceof ConsoleOutputInterface) {
            $output = $output->getErrorOutput();
        }
        $output->writeln(\sprintf('<error>The command "%s" is switched off: the feature "%s" is %s.</error>', $command->getName(), $unmet->name, $unmet instanceof FeatureEnabled ? 'not enabled' : 'enabled'));
        $event->disableCommand();
    }

    /**
     * The class (and method) that implements a command: the command's class, or for a command whose code is another
     * object (an invokable command, Symfony 7.3 and later) that object's class and the invoked method.
     *
     * @return array{class-string, ?string}
     */
    private static function implementation(Command $command): array
    {
        // Command::getCode() exists since Symfony 7.3; before, a command's code is not reachable
        if (Command::class !== $command::class || !(self::$hasCode ??= (new \ReflectionClass(Command::class))->hasMethod('getCode'))) {
            return [$command::class, null];
        }

        $code = $command->getCode();
        if ($code instanceof \Closure) {
            $function = new \ReflectionFunction($code);
            $object = $function->getClosureThis();
            if (null !== $object && !$object instanceof \Closure && !$object instanceof Command) {
                return [$object::class, $function->getName()];
            }
        } elseif (\is_array($code) && \is_object($code[0])) {
            return [$code[0]::class, $code[1]];
        } elseif (\is_object($code) && !$code instanceof \Closure) {
            return [$code::class, '__invoke'];
        }

        return [$command::class, null];
    }
}
