<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;
use Vivace\FeatureFlagBundle\Tests\App\ExecutionLog;

/**
 * #[FeatureEnabled] and #[FeatureDisabled] on classes and methods (tests/App/Controller): all conditions must be met,
 * otherwise 404 before the controller runs.
 */
final class AttributeGateTest extends FunctionalTestCase
{
    /**
     * @return iterable<string, array{string, array<string, bool>, int, ?string}>
     */
    public static function requests(): iterable
    {
        yield 'no attribute' => ['/attributes/ungated', [], 200, 'ungated'];

        yield 'class: enabled' => ['/attributes/class-only', ['toggleA' => true], 200, 'classOnly'];
        yield 'class: disabled' => ['/attributes/class-only', [], 404, null];

        yield 'class and method: both enabled' => ['/attributes/class-and-method-enabled', ['toggleA' => true, 'toggleB' => true], 200, 'classAndMethodEnabled'];
        yield 'class and method: class only' => ['/attributes/class-and-method-enabled', ['toggleA' => true], 404, null];
        yield 'class and method: method only' => ['/attributes/class-and-method-enabled', ['toggleB' => true], 404, null];

        yield 'class enabled, method disabled: met' => ['/attributes/class-and-method-disabled', ['toggleA' => true], 200, 'classAndMethodDisabled'];
        yield 'class enabled, method disabled: B on' => ['/attributes/class-and-method-disabled', ['toggleA' => true, 'toggleB' => true], 404, null];
        yield 'class enabled, method disabled: A off' => ['/attributes/class-and-method-disabled', [], 404, null];

        yield 'disabled: off' => ['/attributes/disabled-only', [], 200, 'disabledOnly'];
        yield 'disabled: on' => ['/attributes/disabled-only', ['toggleA' => true], 404, null];

        yield 'repeated: all met' => ['/attributes/repeated', ['toggleA' => true, 'toggleB' => true], 200, 'repeated'];
        yield 'repeated: second enabled missing' => ['/attributes/repeated', ['toggleA' => true], 404, null];
        yield 'repeated: disabled one on' => ['/attributes/repeated', ['toggleA' => true, 'toggleB' => true, 'toggleC' => true], 404, null];

        // GatedBaseController (toggleA) <- GatedMiddleController (toggleC) <- InheritingController
        yield 'inherited: both parents met' => ['/attributes/inherited', ['toggleA' => true, 'toggleC' => true], 200, 'inherited'];
        yield 'inherited: grandparent fails' => ['/attributes/inherited', ['toggleC' => true], 404, null];
        yield 'inherited: parent fails' => ['/attributes/inherited', ['toggleA' => true], 404, null];
        yield 'inherited and method: met' => ['/attributes/inherited-and-method', ['toggleA' => true, 'toggleC' => true], 200, 'inheritedAndMethod'];
        yield 'inherited and method: method fails' => ['/attributes/inherited-and-method', ['toggleA' => true, 'toggleB' => true, 'toggleC' => true], 404, null];

        yield 'invokable: met' => ['/attributes/invokable', ['toggleA' => true], 200, 'invokable'];
        yield 'invokable: method attribute fails' => ['/attributes/invokable', ['toggleA' => true, 'toggleB' => true], 404, null];
        yield 'invokable: class attribute fails' => ['/attributes/invokable', [], 404, null];
    }

    /**
     * @param array<string, bool> $features
     */
    #[DataProvider('requests')]
    public function testGates(string $path, array $features, int $status, ?string $action): void
    {
        self::setAppFeatures($features);
        $client = self::createClient();

        self::assertSame($status, self::get($client, $path));
        self::assertSame(null === $action ? [] : [$action], ExecutionLog::$actions, 'the controller ran or not');
    }

    public function testAnUndefinedConstantInAGateFailsClosed(): void
    {
        $client = self::createClient();
        $client->catchExceptions(false);

        try {
            self::get($client, '/attributes/undefined-constant');
            self::fail('No error.');
        } catch (\Error $error) {
            self::assertStringContainsString('REMOVED_FEATURE', $error->getMessage());
        }
        self::assertSame([], ExecutionLog::$actions);
    }

    public function testTheExampleOfTheReadme(): void
    {
        // route defaults: missionDocuments and missionTypeContext enabled, legacyMode disabled; the controller's
        // attributes: missionDocuments enabled (class), legacyMode disabled (method)
        self::setAppFeatures(['missionTypeContext' => true]);
        $client = self::createClient();

        self::assertSame(200, self::get($client, '/missions/documents', 'carol'));
        self::assertSame('Mission documents', $client->getResponse()->getContent());
        self::assertSame(404, self::get($client, '/missions/documents'));
        self::assertSame(404, self::get($client, '/missions/documents', 'dave'));

        self::setAppFeatures(['missionTypeContext' => true, 'legacyMode' => true]);
        self::assertSame(404, self::get($client, '/missions/documents', 'carol'));

        self::setAppFeatures([]);
        self::assertSame(404, self::get($client, '/missions/documents', 'carol'));
    }
}
