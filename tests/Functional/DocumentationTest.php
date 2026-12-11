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
 * The examples of the documentation are the files of the test application: a code block after the comment
 * ".. verified: path" (reStructuredText in doc/) or <!-- verified: path --> (Markdown) must occur in that file as it
 * is, without a first line that only names the file. The symbols of the bundle that the documentation names must
 * exist, and the behavior the migration guide describes for leftovers of Novaway must hold.
 */
final class DocumentationTest extends FunctionalTestCase
{
    /**
     * The pages whose examples are verified: a moved or renamed page must fail here, not silently drop its checks.
     */
    private const VERIFIED = [
        'doc/admin.rst',
        'doc/checking-features.rst',
        'doc/configuration.rst',
        'doc/console.rst',
        'doc/extending.rst',
        'doc/gates.rst',
        'doc/novaway-migration.rst',
        'doc/targeting.rst',
    ];

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function verifiedBlocks(): iterable
    {
        foreach (self::documents() as $document) {
            foreach (self::blocks($document) as $i => [$file, $code]) {
                yield \sprintf('%s #%d (%s)', $document, $i + 1, $file) => [$file, $code];
            }
        }
    }

    #[DataProvider('verifiedBlocks')]
    public function testTheBlockIsTheTestedFile(string $file, string $code): void
    {
        self::assertNotSame('', $code, 'No code block follows the marker for '.$file.'.');
        self::assertFileExists(self::root().'/'.$file);
        self::assertStringContainsString($code, self::read($file), 'The block differs from '.$file.'.');
    }

    public function testTheVerifiedPagesExistAndHaveVerifiedBlocks(): void
    {
        foreach (self::VERIFIED as $document) {
            self::assertFileExists(self::root().'/'.$document);
            self::assertNotSame([], self::blocks($document), $document);
        }
    }

    public function testTheNamedSymbolsOfTheBundleExist(): void
    {
        foreach (self::documents() as $document) {
            preg_match_all('/Vivace\\\\FeatureFlagBundle\\\\[A-Za-z\\\\]+[A-Za-z]/', self::read($document), $matches);
            foreach (array_unique($matches[0]) as $symbol) {
                $symbol = str_replace('\\\\', '\\', $symbol);
                $namespace = self::root().'/src/'.str_replace('\\', '/', substr($symbol, \strlen('Vivace\\FeatureFlagBundle\\')));
                self::assertTrue(class_exists($symbol) || interface_exists($symbol) || is_dir($namespace), $document.': '.$symbol);
            }
        }
    }

    public function testALeftoverAttributeOfNovawayIsSilentlyIgnored(): void
    {
        $client = self::createClient();

        self::assertSame(200, self::get($client, '/leftover/novaway-attribute'));
        self::assertSame(['novawayAttribute'], ExecutionLog::$actions);
    }

    public function testAnOptionOfNovawaysAttributeFailsTheRequest(): void
    {
        $client = self::createClient();
        $client->catchExceptions(false);

        try {
            self::get($client, '/leftover/exception-class');
            self::fail('No error.');
        } catch (\Error $error) {
            self::assertStringContainsString('Unknown named parameter $exceptionClass', $error->getMessage());
        }
        self::assertSame([], ExecutionLog::$actions);
    }

    /**
     * README.md and every page of doc/.
     *
     * @return list<string>
     */
    private static function documents(): array
    {
        $pages = array_map(static fn (string $path): string => substr($path, \strlen(self::root()) + 1), glob(self::root().'/doc/*.rst') ?: []);
        sort($pages);

        return ['README.md', ...$pages];
    }

    /**
     * The verified blocks of a document: the file of the marker and the code of the block after it (empty when no
     * block follows).
     *
     * @return list<array{string, string}>
     */
    private static function blocks(string $document): array
    {
        $text = self::read($document);
        if (str_ends_with($document, '.md')) {
            preg_match_all('/<!-- verified: (\S+) -->\n```[a-z]*\n(.*?)\n```\n/s', $text, $matches, \PREG_SET_ORDER);

            return array_map(static fn (array $match): array => [$match[1], self::withoutLabel(explode("\n", $match[2]))], $matches);
        }

        $lines = explode("\n", $text);
        $blocks = [];
        foreach ($lines as $i => $line) {
            if (1 !== preg_match('/^\.\. verified: (\S+)$/', $line, $marker)) {
                continue;
            }
            // the next code block: a code-block directive, or the literal block after a paragraph that ends with "::"
            for ($j = $i + 1; $j < \count($lines); ++$j) {
                if (str_starts_with($lines[$j], '.. code-block::') || (str_ends_with(rtrim($lines[$j]), '::') && !str_starts_with($lines[$j], '..'))) {
                    break;
                }
            }
            ++$j;
            while ($j < \count($lines) && (str_starts_with($lines[$j], '    :') || '' === trim($lines[$j]))) {
                ++$j;
            }
            $code = [];
            for (; $j < \count($lines) && (str_starts_with($lines[$j], '    ') || '' === trim($lines[$j])); ++$j) {
                $code[] = substr($lines[$j], 4);
            }
            while ([] !== $code && '' === trim((string) end($code))) {
                array_pop($code);
            }
            $blocks[] = [$marker[1], self::withoutLabel($code)];
        }

        return $blocks;
    }

    /**
     * The code without a first line that only names its file ("// src/Service/MissionService.php").
     *
     * @param list<string> $lines
     */
    private static function withoutLabel(array $lines): string
    {
        if ([] !== $lines && 1 === preg_match('~^(//|#|\{#) [\w./-]+( #\})?$~', $lines[0])) {
            array_shift($lines);
        }

        return implode("\n", $lines);
    }

    private static function read(string $file): string
    {
        return (string) file_get_contents(self::root().'/'.$file);
    }

    private static function root(): string
    {
        return \dirname(__DIR__, 2);
    }
}
