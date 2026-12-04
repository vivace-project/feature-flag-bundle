<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

// Every file of this package is new code of the Vivace project, so php-cs-fixer
// enforces the one Vivace header.
$header = <<<'HEADER'
    This file is part of the Vivace project.

    For the full copyright and license information, please view
    the LICENSE file that was distributed with this source code.
    HEADER;

$rules = [
    '@Symfony' => true,
    '@Symfony:risky' => true,
    'declare_strict_types' => true,
    'header_comment' => [
        'header' => $header,
        'comment_type' => 'comment',
        'location' => 'after_declare_strict',
        'separate' => 'both',
    ],
];

// PhpCsFixer\Finder skips vendor/ and dot files; the configuration itself is
// added explicitly. Not checked: what Symfony generates for the test application
// (container caches, config/reference.php), and tests/App/src/, the application
// side of the documented examples: the documentation shows those files verbatim
// (DocumentationTest), so they must look like a project's code, without the
// Vivace header.
$finder = (new PhpCsFixer\Finder())
    ->in(__DIR__)
    ->exclude(['tests/App/var', 'tests/App/src'])
    ->notPath('tests/App/config/reference.php')
    ->append([__FILE__]);

return (new PhpCsFixer\Config())
    ->setRiskyAllowed(true)
    ->setRules($rules)
    ->setFinder($finder);
