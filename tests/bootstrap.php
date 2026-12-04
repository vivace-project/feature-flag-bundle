<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

use Symfony\Component\Filesystem\Filesystem;

require dirname(__DIR__).'/vendor/autoload.php';

// The container caches of the test application, once per run: a cache from other dependency versions (another job of
// the CI matrix, a local composer update) must not be reused.
(new Filesystem())->remove(__DIR__.'/App/var');
