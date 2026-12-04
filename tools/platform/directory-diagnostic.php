<?php

declare(strict_types=1);

// Standalone: only newly created synthetic fixtures, never deployment directories.
require $argv[1];

use Alianet\WellKnown\StaticPublishing\FilesystemGenerator;
use Alianet\WellKnown\StaticPublishing\LocalFilesystem;

$root = realpath(sys_get_temp_dir()) . '/wk-directory-' . bin2hex(random_bytes(8));
mkdir($root, 0700);
mkdir($root . '/public');
mkdir($root . '/state', 0700);
$contains = new ReflectionMethod(FilesystemGenerator::class, 'contains');
try {
    foreach (['public', 'state'] as $name) {
        $path = $root . '/' . $name;
        $normalized = LocalFilesystem::separators($path);
        $directory = @opendir($path);
        $opened = $directory !== false;
        if ($opened) {
            closedir($directory);
        }
        $probe = $path . '/probe';
        $stream = @fopen($probe, 'xb');
        $created = $stream !== false;
        if ($created) {
            fwrite($stream, 'synthetic');
            fclose($stream);
        }
        $read = $created && file_get_contents($probe) === 'synthetic';
        $entry = $created && realpath($probe) === $normalized . DIRECTORY_SEPARATOR . 'probe';
        if ($created) {
            unlink($probe);
        }
        echo json_encode([
            'phase' => 'directory-predicates', 'input' => $path, 'normalized' => $normalized,
            'realpath' => realpath($path), 'canonical_equal' => realpath($path) === $normalized,
            'dirname' => dirname($normalized), 'root' => dirname($normalized) === $normalized,
            'public_contains_state' => $contains->invoke(null, $root . '/public', $root . '/state'),
            'is_dir' => is_dir($path), 'is_readable' => is_readable($path),
            'is_writable' => is_writable($path), 'is_executable' => is_executable($path),
            'directory_open' => $opened, 'create_child' => $created, 'read_child' => $read,
            'resolve_child' => $entry, 'candidate_directory' => LocalFilesystem::directory($path),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . "\n";
        if (PHP_OS_FAMILY === 'Windows') {
            foreach ([['icacls', $normalized], ['whoami', '/priv']] as $command) {
                $process = proc_open($command, [1 => STDOUT, 2 => STDERR], $pipes);
                if (!is_resource($process) || proc_close($process) !== 0) {
                    throw new RuntimeException('Cannot capture ACL/token evidence.');
                }
            }
        }
    }
    // All independent measurements have already been emitted if this fails.
    new FilesystemGenerator($root . '/public', $root . '/state');
    echo "PASS constructor after independent predicates\n";
} finally {
    rmdir($root . '/public');
    rmdir($root . '/state');
    rmdir($root);
}
