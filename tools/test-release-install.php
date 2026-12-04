<?php

declare(strict_types=1);

use Alianet\WellKnown\Document\Configuration;
use Alianet\WellKnown\Document\InvalidDocument;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Registry\Registry;
use Alianet\WellKnown\StaticPublishing\PublicationPlan;
use Composer\InstalledVersions;

if ($argc !== 2 || !is_file($argv[1])) {
    fwrite(STDERR, "Usage: php tools/test-release-install.php <consumer/vendor/autoload.php>\n");
    exit(2);
}

require $argv[1];

$dependencies = array_values(array_diff(
    InstalledVersions::getInstalledPackages(),
    [InstalledVersions::getRootPackage()['name']],
));
if ($dependencies !== ['alianet/well-known']) {
    throw new RuntimeException('Expected only the installed core library.');
}

$vendor = dirname(realpath($argv[1]));
$installation = InstalledVersions::getInstallPath('alianet/well-known');
$expected = $vendor . '/alianet/well-known';
if ($installation === null || realpath($installation) !== $expected || realpath($expected) !== $expected) {
    throw new RuntimeException('Expected Core to be installed in the consumer vendor directory.');
}

foreach ([Configuration::class, PublicationPlan::class, Registry::class] as $class) {
    $file = (new ReflectionClass($class))->getFileName();
    if ($file === false || !str_starts_with(realpath($file), $expected . '/src/')) {
        throw new RuntimeException("Expected $class to load from the installed archive.");
    }
}

$registry = Registry::default();
if ($registry->get('security.txt')?->status === null || $registry->get('SECURITY.TXT') !== null) {
    throw new RuntimeException('The bundled registry must preserve case-sensitive lookup.');
}

$origin = 'http://localhost:8080';
$empty = Configuration::fromArray([]);
foreach (['https://example.test', $origin] as $validOrigin) {
    if (PublicationPlan::fromConfiguration($empty, $validOrigin)->files !== []) {
        throw new RuntimeException('An empty configuration must leave all documents disabled.');
    }
}

$config = Configuration::fromArray(['endpoints' => ['security.txt' => [
    'enabled' => true,
    'contact' => ['mailto:security@example.test'],
    'expires' => '2030-06-01T00:00:00Z',
]]]);
$now = new DateTimeImmutable('2030-01-01');
$path = '.well-known/security.txt';
$strict = PublicationPlan::fromConfiguration($config, 'https://example.test', $now);
if (!isset($strict->files[$path])) {
    throw new RuntimeException('The security.txt fixture must publish under strict HTTPS.');
}

try {
    PublicationPlan::fromConfiguration($config, $origin, $now);
    throw new RuntimeException('Strict security.txt publication must require HTTPS.');
} catch (InvalidDocument $failure) {
    if ($failure->issue->code !== 'invalid_origin') {
        throw $failure;
    }
}

foreach (ValidationProfile::cases() as $profile) {
    if ($profile !== ValidationProfile::Strict) {
        $preview = PublicationPlan::fromConfiguration($config, $origin, $now, $profile);
        if (($preview->files[$path]->body ?? null) !== $strict->files[$path]->body) {
            throw new RuntimeException("Expected security.txt to render under the {$profile->value} profile.");
        }
    }

    foreach (['localhost:8080', 'http://localhost:65536', 'http://localhost/path'] as $invalidOrigin) {
        try {
            PublicationPlan::fromConfiguration($empty, $invalidOrigin, profile: $profile);
            throw new RuntimeException("An invalid origin was accepted under the {$profile->value} profile.");
        } catch (InvalidDocument $failure) {
            throw $failure;
        } catch (InvalidArgumentException) {
            // Origin syntax is checked even when no resources are enabled.
        }
    }
}

echo "Offline release installation checks passed.\n";
