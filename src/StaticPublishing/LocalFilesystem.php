<?php

declare(strict_types=1);

namespace Alianet\WellKnown\StaticPublishing;

/** @internal */
final class LocalFilesystem
{
    public static function separators(string $path): string
    {
        return \DIRECTORY_SEPARATOR === '\\' ? str_replace('/', '\\', $path) : $path;
    }

    public static function directory(string $path): bool
    {
        clearstatcache(true);
        if (realpath($path) !== self::separators($path) || !is_dir($path) || !is_readable($path)) {
            return false;
        }

        if (\PHP_OS_FAMILY !== 'Windows') {
            return is_executable($path);
        }

        // Windows executable-file detection does not measure directory traversal.
        // Ask the OS for directory access; writes remain checked at each operation.
        $directory = @opendir($path);
        if ($directory === false) {
            return false;
        }

        closedir($directory);
        return true;
    }

    public static function exists(string $path): bool
    {
        clearstatcache(true);
        return file_exists($path) || is_link($path);
    }

    public static function regular(string $path): bool
    {
        clearstatcache(true);
        if (is_link($path) || !is_file($path)) {
            return false;
        }

        $info = @lstat($path);
        return $info !== false && $info['nlink'] === 1;
    }

    public static function write(string $path, string $body, int $mode, bool $create): void
    {
        $directory = \dirname($path);
        $temporary = $directory . '/.well-known-tmp-' . bin2hex(random_bytes(16));
        $stream = @fopen($temporary, 'xb');
        if ($stream === false) {
            throw new PublicationFailed('Cannot create a temporary file in the destination directory.');
        }

        try {
            if (
                !@chmod($temporary, 0o600)
                || @fwrite($stream, $body) !== \strlen($body)
                || !@fflush($stream)
                || !@chmod($temporary, $mode)
                || !@fsync($stream)
            ) {
                throw new PublicationFailed('Cannot prepare the complete file for publication.');
            }

            // A hard link publishes a completed new file without overwriting an existing entry.
            if ($create ? !@link($temporary, $path) : !@rename($temporary, $path)) {
                throw new PublicationFailed('Cannot atomically publish: ' . basename($path));
            }
        } finally {
            fclose($stream);
            @unlink($temporary);
        }
    }
}
