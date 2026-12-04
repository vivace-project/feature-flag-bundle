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
 * The examples of README.md and doc/MIGRATING_FROM_NOVAWAY.md are the files of the test application: a code block
 * after <!-- verified: path --> must occur in that file as it is. The symbols of the bundle they name must exist, and
 * the behavior the migration guide describes for leftovers of Novaway must hold.
 */
final class DocumentationTest extends FunctionalTestCase
{
    private const DOCUMENTS = ['README.md', 'doc/MIGRATING_FROM_NOVAWAY.md'];

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function verifiedBlocks(): iterable
    {
        foreach (self::DOCUMENTS as $document) {
            preg_match_all('/<!-- verified: (\S+) -->\n```[a-z]*\n(.*?)\n```\n/s', self::read($document), $blocks, \PREG_SET_ORDER);
            foreach ($blocks as $i => [, $file, $code]) {
                yield \sprintf('%s #%d (%s)', $document, $i + 1, $file) => [$file, $code];
            }
        }
    }

    #[DataProvider('verifiedBlocks')]
    public function testTheBlockIsTheTestedFile(string $file, string $code): void
    {
        self::assertFileExists(self::root().'/'.$file);
        self::assertStringContainsString($code, self::read($file), 'The block differs from '.$file.'.');
    }

    public function testEveryDocumentExistsAndHasVerifiedBlocks(): void
    {
        foreach (self::DOCUMENTS as $document) {
            // a moved or renamed document must fail here, not silently drop its checks
            self::assertFileExists(self::root().'/'.$document);
            self::assertGreaterThan(0, preg_match_all('/<!-- verified: \S+ -->\n/', self::read($document)), $document);
        }
    }

    public function testEveryMarkerHasABlock(): void
    {
        foreach (self::DOCUMENTS as $document) {
            $markers = preg_match_all('/<!-- verified: \S+ -->\n/', self::read($document));
            $blocks = \count(array_filter(iterator_to_array(self::verifiedBlocks()), static fn (string $name): bool => str_starts_with($name, $document.' #'), \ARRAY_FILTER_USE_KEY));
            self::assertSame($markers, $blocks, $document);
        }
    }

    public function testTheNamedSymbolsOfTheBundleExist(): void
    {
        foreach (self::DOCUMENTS as $document) {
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

    private static function read(string $file): string
    {
        return (string) file_get_contents(self::root().'/'.$file);
    }

    private static function root(): string
    {
        return \dirname(__DIR__, 2);
    }
}
