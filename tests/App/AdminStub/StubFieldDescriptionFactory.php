<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\FeatureFlagBundle\Tests\App\AdminStub;

use Vivace\AdminBundle\FieldDescription\FieldDescriptionFactoryInterface;
use Vivace\AdminBundle\FieldDescription\FieldDescriptionInterface;

/** See StubModelLayer. */
final class StubFieldDescriptionFactory implements FieldDescriptionFactoryInterface
{
    public function create(string $class, string $name, array $options = []): FieldDescriptionInterface
    {
        throw new \LogicException(StubModelLayer::REACHED);
    }
}
