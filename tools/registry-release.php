<?php

declare(strict_types=1);

use Alianet\WellKnown\Capability\RegistryCoverage;
use Alianet\WellKnown\Registry\Registry;

require dirname(__DIR__) . '/vendor/autoload.php';

$coverage = RegistryCoverage::forRegistry(Registry::default());
$backlog = file(__DIR__ . '/iana-backlog.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
printf("Handled %d of %d IANA registrations.\n", $coverage->handled, $coverage->total);
$new = array_diff($coverage->missing, $backlog);
$resolved = array_diff($backlog, $coverage->missing);
if ($new !== [] || $resolved !== []) {
    if ($new !== []) {
        fwrite(STDERR, 'Unhandled registrations: ' . implode(', ', $new) . "\n");
    }
    if ($resolved !== []) {
        fwrite(STDERR, 'Remove closed backlog entries: ' . implode(', ', $resolved) . "\n");
    }
    exit(1);
}
