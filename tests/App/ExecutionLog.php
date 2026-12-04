<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Tests\App;

/**
 * The controller actions that ran, so a test can tell that a rejected request never reached the controller.
 */
final class ExecutionLog
{
    /**
     * @var list<string>
     */
    public static array $actions = [];

    public static function record(string $action): void
    {
        self::$actions[] = $action;
    }

    public static function reset(): void
    {
        self::$actions = [];
    }
}
