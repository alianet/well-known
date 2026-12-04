<?php

declare(strict_types=1);

// Synthetic native ACL/reparse controls only. Never run against deployment roots.
use Alianet\WellKnown\Document\Configuration;
use Alianet\WellKnown\StaticPublishing\FilesystemGenerator;
use Alianet\WellKnown\StaticPublishing\PublicationFailed;
use Alianet\WellKnown\StaticPublishing\PublicationPlan;

require $argv[1];
$root = $argv[2];
$command = static function (array $arguments): string {
    $process = proc_open($arguments, [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException('Cannot start native control command.');
    }
    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    if (proc_close($process) !== 0) {
        throw new RuntimeException('Native control command failed: ' . $output);
    }
    return $output;
};
// cmd builtins use different argument parsing from the VC runtime assumed by proc_open arrays.
// Pass a UTF-16 encoded PowerShell script, with literal quoted synthetic paths instead.
$reparse = static function (string $type, string $alias, string $target) use ($command): void {
    $quote = static fn(string $value): string => "'" . str_replace("'", "''", $value) . "'";
    $script = '$ErrorActionPreference = \'Stop\'; New-Item -ItemType ' . $type
        . ' -Path ' . $quote($alias) . ' -Target ' . $quote($target) . ' | Out-Null';
    $encoded = base64_encode(mb_convert_encoding($script, 'UTF-16LE', 'UTF-8'));
    $command(['powershell', '-NoProfile', '-NonInteractive', '-EncodedCommand', $encoded]);
};
$sid = trim($command(['powershell', '-NoProfile', '-Command',
    '[System.Security.Principal.WindowsIdentity]::GetCurrent().User.Value']));
if (preg_match('/^S-1-[0-9-]+$/D', $sid) !== 1) {
    throw new RuntimeException('Cannot resolve the effective Windows identity.');
}
$public = $root . '/acl-public';
$state = $root . '/acl-state';
mkdir($public);
mkdir($state);
$public = realpath($public);
$state = realpath($state);
// Remove inherited grants in the private fixture and retain the current user's access.
$command(['icacls', $state, '/inheritance:r', '/grant:r', '*' . $sid . ':(OI)(CI)F']);
echo $command(['icacls', $state]);
$plan = PublicationPlan::fromConfiguration(Configuration::fromArray(['endpoints' => [
    'gpc.json' => ['enabled' => true, 'gpc' => true, 'lastUpdate' => '2026-01-01'],
]]), 'https://example.com');
$generator = new FilesystemGenerator($public, $state);
touch($state . '/publication.lock');
$command(['icacls', $state, '/deny', '*' . $sid . ':(WD,AD)']);
try {
    $probe = @fopen($state . '/denied-probe', 'xb');
    if ($probe !== false) {
        fclose($probe);
        throw new RuntimeException('Effective ACL did not deny file creation.');
    }
    try {
        $generator->generate($plan);
        throw new RuntimeException('Denied manifest creation succeeded.');
    } catch (PublicationFailed $error) {
        if (count($error->applied) !== 1 || file_exists($state . '/manifest.json')) {
            throw new RuntimeException('ACL failure did not occur at the manifest checkpoint.', previous: $error);
        }
    }
} finally {
    $command(['icacls', $state, '/remove:d', '*' . $sid]);
}
try {
    $generator->generate($plan);
    throw new RuntimeException('ACL recovery adopted an unowned document.');
} catch (PublicationFailed $error) {
    if ($error->conflicts === []) {
        throw $error;
    }
}
rename($public . '/.well-known/gpc.json', $root . '/acl-quarantine');
$generator->generate($plan);
if (!$generator->check($plan)) {
    throw new RuntimeException('ACL recovery failed after quarantine.');
}
echo "PASS effective Windows deny/create ACL, failed manifest and explicit recovery\n";
foreach (['junction' => 'Junction', 'symlink' => 'SymbolicLink'] as $name => $type) {
    $alias = $root . '/' . $name;
    $reparse($type, $alias, $public);
    try {
        try {
            new FilesystemGenerator($alias, $state);
            throw new RuntimeException('Reparse directory accepted: ' . $name);
        } catch (InvalidArgumentException) {
            echo 'PASS rejected ' . $name . "\n";
        }
    } finally {
        // Delete the directory entry, never recurse into the target.
        if (!rmdir($alias)) {
            throw new RuntimeException('Cannot remove reparse fixture.');
        }
    }
}
$first = $root . '/junction-first';
$second = $root . '/junction-second';
$reparse('Junction', $first, $public);
try {
    $reparse('Junction', $second, $first);
    try {
        try {
            new FilesystemGenerator($second, $state);
            throw new RuntimeException('Nested junction accepted.');
        } catch (InvalidArgumentException) {
            echo "PASS nested junction rejection\n";
        }
    } finally {
        if (!rmdir($second)) {
            throw new RuntimeException('Cannot remove reparse fixture.');
        }
    }
} finally {
    if (!rmdir($first)) {
            throw new RuntimeException('Cannot remove reparse fixture.');
        }
}
mkdir($public . '/private-state');
try {
    new FilesystemGenerator($public, strtoupper($public) . '/private-state');
    throw new RuntimeException('Case alias bypassed directory separation.');
} catch (InvalidArgumentException) {
    echo "PASS case alias state separation\n";
}
