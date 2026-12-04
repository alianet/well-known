<?php

declare(strict_types=1);

use Alianet\WellKnown\Document\Configuration;
use Alianet\WellKnown\StaticPublishing\FilesystemGenerator;
use Alianet\WellKnown\StaticPublishing\PublicationFailed;
use Alianet\WellKnown\StaticPublishing\PublicationPlan;

require $argv[1];

// Adapted from the existing integration harness check-publication-lock.php.
$root = sys_get_temp_dir() . '/wk-native-' . bin2hex(random_bytes(12));
if (!mkdir($root, 0700)) {
    throw new RuntimeException('Cannot create private scratch root.');
}
$root = realpath($root);
register_shutdown_function(static function () use ($root): void {
    $remove = static function (string $path) use (&$remove): void {
        if (is_dir($path) && !is_link($path)) {
            foreach (array_diff(scandir($path), ['.', '..']) as $entry) {
                $remove($path . '/' . $entry);
            }
            rmdir($path);
        } elseif (PHP_OS_FAMILY === 'Windows' && is_link($path)) {
            // Directory links may dangle; is_dir would follow a missing target.
            // Probe directory-entry removal, then handle file links without traversal.
            if (!@rmdir($path) && !unlink($path)) {
                throw new RuntimeException('Cannot remove symlink fixture.');
            }
        } else {
            unlink($path);
        }
    };
    $remove($root);
});
$public = $root . '/public';
$state = $root . '/state';
$plan = PublicationPlan::fromConfiguration(
    Configuration::fromArray(['endpoints' => [
        'gpc.json' => ['enabled' => true, 'gpc' => true, 'lastUpdate' => '2026-01-01'],
    ]]),
    'https://example.com',
);

mkdir($public, 0700);
mkdir($state, 0700);
$public = realpath($public);
$state = realpath($state);
$generator = new FilesystemGenerator($public, $state);
$process = proc_open([PHP_BINARY, '-r', <<<'CHILD'
    $lock = fopen($argv[1], 'xb');
    if ($lock === false || !flock($lock, LOCK_EX)) {
        exit(1);
    }
    echo "ready\n";
    fgets(STDIN);
    CHILD, '--', $state . '/publication.lock'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w']], $pipes);

if (!is_resource($process)) {
    throw new RuntimeException('Cannot start the lock holder.');
}

try {
    stream_set_timeout($pipes[1], 3);
    if (fgets($pipes[1]) !== "ready\n") {
        throw new RuntimeException('The child did not acquire the lock.');
    }

    try {
        $generator->generate($plan);
        throw new RuntimeException('Concurrent publication succeeded.');
    } catch (PublicationFailed $error) {
        if ($error->getMessage() !== 'Cannot acquire the publication lock.') {
            throw $error;
        }
    }

    if (file_exists($public . '/.well-known') || file_exists($state . '/manifest.json')) {
        throw new RuntimeException('The rejected writer created publication state.');
    }
} finally {
    fclose($pipes[0]);
    fclose($pipes[1]);
    $exit = proc_close($process);
}

if ($exit !== 0 || count($generator->generate($plan)) !== 1 || !$generator->check($plan)) {
    throw new RuntimeException('Publication did not recover after the lock was released.');
}

$updatedPlan = PublicationPlan::fromConfiguration(
    Configuration::fromArray(['endpoints' => [
        'gpc.json' => ['enabled' => true, 'gpc' => false, 'lastUpdate' => '2026-01-01'],
    ]]),
    'https://example.com',
);
$generator->generate($updatedPlan);
if (!$generator->check($updatedPlan)) {
    throw new RuntimeException('Replacement did not commit the updated bytes.');
}
$generator->generate($plan);
if (!$generator->check($plan)) {
    throw new RuntimeException('Replacement did not restore the original plan.');
}
echo "PASS replacement and manifest update
";

$manifest = $state . '/manifest.json';
$document = $public . '/.well-known/gpc.json';
if (PHP_OS_FAMILY !== 'Windows' && ((fileperms($manifest) & 0777) !== 0600 || (fileperms($document) & 0777) !== 0644)) {
    throw new RuntimeException('The publication modes were unexpected.');
}

$contents = file_get_contents($document);
$copy = $root . '/synthetic-link';
if (!link($document, $copy)) {
    throw new RuntimeException('Cannot create the hardlink fixture.');
}

try {
    $generator->clean(PublicationPlan::fromConfiguration(Configuration::fromArray([]), 'https://example.com'));
    throw new RuntimeException('Cleanup accepted a hardlinked document.');
} catch (PublicationFailed $error) {
    if ($error->conflicts === []) {
        throw $error;
    }
}

if (file_get_contents($copy) !== $contents || file_get_contents($document) !== $contents) {
    throw new RuntimeException('The rejected cleanup changed the fixtures.');
}

echo "PASS process contention, retry and hardlink preservation\n";

unlink($copy);
// Recover an interrupted first publication: bytes exist but ownership was never committed.
unlink($manifest);
try {
    $generator->generate($plan);
    throw new RuntimeException('Restart adopted an unowned orphan.');
} catch (PublicationFailed $error) {
    if ($error->conflicts === []) {
        throw $error;
    }
}
rename($document, $root . '/quarantined');
$generator->generate($plan);
if (!$generator->check($plan) || file_get_contents($root . '/quarantined') !== $contents) {
    throw new RuntimeException('Explicit quarantine/retry lost publication bytes.');
}
echo "PASS orphan refusal and quarantine/retry recovery (modeled checkpoint, not process kill)\n";
// Kill a real independent writer after a durable document checkpoint, before ownership.
// This fixture drives LocalFilesystem directly; it is not an end-to-end generator kill.
unlink($document);
unlink($manifest);
$writer = proc_open([PHP_BINARY, '-r', <<<'CHILD'
    require $argv[1];
    \Alianet\WellKnown\StaticPublishing\LocalFilesystem::write($argv[2], $argv[3], 0644, true);
    echo "durable\n";
    fgets(STDIN);
    CHILD, '--', realpath($argv[1]), $document, $contents],
    [0 => ['pipe', 'r'], 1 => ['pipe', 'w']], $writerPipes);
if (!is_resource($writer)) {
    throw new RuntimeException('Cannot start interruption writer.');
}
try {
    stream_set_timeout($writerPipes[1], 5);
    if (fgets($writerPipes[1]) !== "durable\n" || !proc_terminate($writer)) {
        throw new RuntimeException('Cannot interrupt at the durable checkpoint.');
    }
} finally {
    fclose($writerPipes[0]);
    fclose($writerPipes[1]);
    $interruptedExit = proc_close($writer);
}
if ($interruptedExit === 0 || file_get_contents($document) !== $contents || file_exists($manifest)) {
    throw new RuntimeException('Interruption evidence is invalid.');
}
try {
    $generator->generate($plan);
    throw new RuntimeException('Restart adopted interrupted bytes.');
} catch (PublicationFailed $error) {
    if ($error->conflicts === []) {
        throw $error;
    }
}
unlink($root . '/quarantined');
rename($document, $root . '/quarantined');
$generator->generate($plan);
$generator->clean(PublicationPlan::fromConfiguration(Configuration::fromArray([]), 'https://example.com'));
if (file_exists($document) || glob($public . '/.well-known/.well-known-tmp-*') !== []) {
    throw new RuntimeException('Interrupted publication cleanup left managed files.');
}
echo "PASS actual child termination at fixture-driven durable checkpoint, orphan refusal and cleanup\n";
if (PHP_OS_FAMILY === 'Windows') {
    $native = proc_open([PHP_BINARY, __DIR__ . '/windows-controls.php', realpath($argv[1]), $root], [], $nativePipes);
    if (!is_resource($native) || proc_close($native) !== 0) {
        throw new RuntimeException('Windows ACL/reparse qualification failed; not PASS.');
    }
}
