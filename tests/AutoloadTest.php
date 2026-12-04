<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Composer\Autoload\ClassLoader;
use PHPUnit\Framework\TestCase;

final class AutoloadTest extends TestCase
{
    public function testComposerMapsLibraryNamespaceToSourceDirectory(): void
    {
        $prefix = 'Alianet\\WellKnown\\';

        foreach (ClassLoader::getRegisteredLoaders() as $loader) {
            foreach ($loader->getPrefixesPsr4()[$prefix] ?? [] as $directory) {
                if (realpath($directory) === realpath(__DIR__ . '/../src')) {
                    $this->addToAssertionCount(1);

                    return;
                }
            }
        }

        self::fail('Composer must map the library namespace to src/.');
    }

    public function testComposerDoesNotAutoloadUnknownLibraryClass(): void
    {
        self::assertFalse(class_exists('Alianet\\WellKnown\\UnknownBootstrapClass'));
    }
}
