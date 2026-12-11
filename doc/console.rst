Gating Console Commands
=======================

.. verified: tests/App/src/Command/ReportCommand.php

With ``symfony/console``, the attributes ``#[FeatureEnabled]`` and
``#[FeatureDisabled]`` gate console commands as well::

    // src/Command/ReportCommand.php
    namespace App\Command;

    use Vivace\FeatureFlagBundle\Attribute\FeatureEnabled;
    use Symfony\Component\Console\Attribute\AsCommand;
    use Symfony\Component\Console\Command\Command;
    use Symfony\Component\Console\Input\InputInterface;
    use Symfony\Component\Console\Output\OutputInterface;

    #[AsCommand(name: 'app:report')]
    #[FeatureEnabled(name: 'missionTypeContext')]
    final class ReportCommand extends Command
    {
        protected function execute(InputInterface $input, OutputInterface $output): int
        {
            $output->writeln('Report written.');

            return Command::SUCCESS;
        }
    }

While the feature is off, the command does not run:

.. code-block:: terminal

    $ php bin/console app:report
    The command "app:report" is switched off: the feature "missionTypeContext" is not enabled.
    $ echo $?
    113

* The message goes to the error output, and the exit code is 113
  (``ConsoleCommandEvent::RETURN_CODE_DISABLED``), as for any command that a
  listener disabled. A cron job on such a command therefore reports it on every
  run.
* The attributes of the command class and of its parent classes apply
  (**AND**). For an invokable command (``#[AsCommand]`` on a class that does
  not extend ``Command``), those of that class and of the method that runs.
* A listener on ``console.command`` checks them with the priority 64: before
  the listeners at the default priority, such as one that takes a lock for the
  command, and after Symfony's own.
* Commands have no logged-in user: only ``enabled`` counts; users, roles and
  groups never match.
* The command stays in ``list`` and ``help``. A command without conditions
  never creates the feature manager, so invalid JSON in an environment variable
  fails only gated commands.
* Only the commands that the console application runs pass the gate: a
  ``$command->run()`` from another command or a service dispatches no event.

Gating Commands by a Rule
-------------------------

.. verified: tests/App/src/Feature/ModuleCommandResolver.php

Instead of an attribute on every command, a project can gate commands by a
rule of its own, with a service that implements
``Vivace\FeatureFlagBundle\Console\CommandFeatureResolverInterface``. The
service is autoconfigured::

    // src/Feature/ModuleCommandResolver.php
    namespace App\Feature;

    use Vivace\FeatureFlagBundle\Attribute\FeatureEnabled;
    use Vivace\FeatureFlagBundle\Console\CommandFeatureResolverInterface;
    use Symfony\Component\Console\Command\Command;

    /**
     * Every command of a module needs the module's feature: App\Command\Billing\... needs "module.billing".
     */
    final class ModuleCommandResolver implements CommandFeatureResolverInterface
    {
        public function conditionsFor(Command $command, string $class): iterable
        {
            if (1 === preg_match('/^App\\\\Command\\\\(\w+)\\\\/', $class, $module)) {
                yield new FeatureEnabled(name: 'module.'.strtolower($module[1]));
            }
        }
    }

* The resolver is asked for every command that the console runs, with the
  command and the class that implements it (for an invokable command, the class
  of the invoked object). It returns the conditions as ``FeatureEnabled`` and
  ``FeatureDisabled`` objects; anything else is an error, never ignored.
* Its conditions are added to those of the attributes (**AND**).

.. _feature-flag-debug-command:

Listing the Features
--------------------

.. code-block:: terminal

    $ php bin/console debug:feature-flags

The command lists every configured feature with the values of this
environment, with the environment variables resolved: whether it is enabled
and, with :ref:`json_env <feature-flag-json-env>`, whether that comes from the
variable; its users, roles, groups and description. It warns about names in the
``json_env`` variable that are not configured, and it fails (exit code 1) when
the variable is invalid. It shows the configuration, not the result for a
particular user.
