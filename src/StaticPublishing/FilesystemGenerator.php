<?php

declare(strict_types=1);

namespace Alianet\WellKnown\StaticPublishing;

use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Http\Origin;
use InvalidArgumentException;
use JsonException;
use Throwable;

final readonly class FilesystemGenerator
{
    private string $endpointDirectory;
    private string $manifest;
    private string $lock;

    public function __construct(private string $publicRoot, private string $stateDirectory)
    {
        if (
            \dirname(LocalFilesystem::separators($publicRoot)) === LocalFilesystem::separators($publicRoot)
            || preg_match('//u', $publicRoot) !== 1
            || self::contains($publicRoot, $stateDirectory)
            || !LocalFilesystem::directory($publicRoot)
            || !LocalFilesystem::directory($stateDirectory)
        ) {
            throw new InvalidArgumentException('Use canonical directories with state outside the public root.');
        }

        $this->endpointDirectory = $publicRoot . '/.well-known';
        $this->manifest = $stateDirectory . '/manifest.json';
        $this->lock = $stateDirectory . '/publication.lock';
    }

    /** @return list<Change> */
    public function diff(PublicationPlan $plan): array
    {
        return $this->compare($plan, $this->readManifest($plan));
    }

    /** @return list<Change> */
    public function dryRun(PublicationPlan $plan): array
    {
        return $this->diff($plan);
    }

    public function check(PublicationPlan $plan): bool
    {
        return $this->diff($plan) === [];
    }

    /** @return list<Change> */
    public function generate(PublicationPlan $plan): array
    {
        return $this->apply($plan, clean: false);
    }

    /** @return list<Change> */
    public function clean(PublicationPlan $plan): array
    {
        return $this->apply($plan, clean: true);
    }

    /**
     * @param array<string, string> $recorded
     * @return list<Change>
     */
    private function compare(PublicationPlan $plan, array $recorded): array
    {
        $changes = [];
        $paths = array_keys($plan->files + $recorded);
        sort($paths, \SORT_STRING);
        foreach ($paths as $path) {
            $previous = $recorded[$path] ?? null;
            $desired = isset($plan->files[$path]) ? hash('sha256', $plan->files[$path]->body) : null;
            try {
                $current = $this->currentHash($path);
            } catch (PublicationFailed) {
                $changes[] = new Change($path, ChangeKind::Conflict, $previous, null, $desired);
                continue;
            }

            $kind = self::changeKind($previous, $current, $desired);
            if ($kind === null) {
                continue;
            }

            $changes[] = new Change($path, $kind, $previous, $current, $desired);
        }

        return $changes;
    }

    private static function changeKind(?string $previous, ?string $current, ?string $desired): ?ChangeKind
    {
        return match (true) {
            $current !== null && $current !== $previous => ChangeKind::Conflict,
            $desired === null && $current === null => ChangeKind::Forget,
            $desired === null => ChangeKind::Remove,
            $previous === null => ChangeKind::Create,
            $current === null => ChangeKind::Restore,
            $current !== $desired => ChangeKind::Update,
            default => null,
        };
    }

    /** @return list<Change> */
    private function apply(PublicationPlan $plan, bool $clean): array
    {
        $this->assertDirectories();
        $stream = $this->acquireLock();

        try {
            $recorded = $this->readManifest($plan);
            $changes = array_filter(
                $this->compare($plan, $recorded),
                static fn(Change $change): bool => ($change->desiredHash === null) === $clean,
            );
            $conflicts = array_values(array_filter(
                $changes,
                static fn(Change $change): bool => $change->kind === ChangeKind::Conflict,
            ));
            if ($conflicts !== []) {
                throw new PublicationFailed('Resolve publication conflicts before writing.', conflicts: $conflicts);
            }

            return $this->applyChanges($plan, $changes, $recorded);
        } finally {
            fclose($stream);
        }
    }

    /** @return resource */
    private function acquireLock()
    {
        $newLock = !LocalFilesystem::exists($this->lock);
        if (!$newLock && !LocalFilesystem::regular($this->lock)) {
            throw new PublicationFailed('Unsafe publication lock.');
        }

        $stream = $newLock ? @fopen($this->lock, 'xb') : @fopen($this->lock, 'rb');
        if ($stream === false || !flock($stream, \LOCK_EX | \LOCK_NB)) {
            if (\is_resource($stream)) {
                fclose($stream);
            }

            throw new PublicationFailed('Cannot acquire the publication lock.');
        }

        return $stream;
    }

    /**
     * @param array<int, Change> $changes
     * @param array<string, string> $recorded
     * @return list<Change>
     */
    private function applyChanges(PublicationPlan $plan, array $changes, array $recorded): array
    {
        $applied = [];
        try {
            foreach ($changes as $change) {
                $this->applyChange($plan, $change);
                if ($change->kind !== ChangeKind::Forget) {
                    $applied[] = $change;
                }

                if ($change->desiredHash === null) {
                    unset($recorded[$change->path]);
                } else {
                    $recorded[$change->path] = $change->desiredHash;
                }

                $this->writeManifest($plan, $recorded);
                if ($change->kind !== ChangeKind::Forget) {
                    continue;
                }

                $applied[] = $change;
            }
        } catch (Throwable $error) {
            throw new PublicationFailed($error->getMessage(), $applied, previous: $error);
        }

        return $applied;
    }

    private function applyChange(PublicationPlan $plan, Change $change): void
    {
        if ($this->currentHash($change->path) !== $change->currentHash) {
            throw new PublicationFailed('File changed after preflight: ' . $change->path);
        }

        $path = $this->publicRoot . '/' . $change->path;
        if ($change->desiredHash !== null) {
            $this->ensureDirectory($this->endpointDirectory);
            $this->ensureDirectory(\dirname($path));
            LocalFilesystem::write($path, $plan->files[$change->path]->body, 0o644, $change->currentHash === null);
        } elseif ($change->kind === ChangeKind::Remove && !@unlink($path)) {
            throw new PublicationFailed('Cannot remove: ' . $change->path);
        }
    }

    private function ensureDirectory(string $path): void
    {
        if (!LocalFilesystem::exists($path) && !@mkdir($path, 0o755)) {
            throw new PublicationFailed('Cannot create a publication directory.');
        }

        if (!LocalFilesystem::directory($path)) {
            throw new PublicationFailed('A publication directory is missing or unsafe.');
        }
    }

    private function assertDirectories(): void
    {
        if (
            !LocalFilesystem::directory($this->publicRoot)
            || !LocalFilesystem::directory($this->stateDirectory)
            || (
                LocalFilesystem::exists($this->endpointDirectory)
                && !LocalFilesystem::directory($this->endpointDirectory)
            )
        ) {
            throw new PublicationFailed('A publication directory is missing or unsafe.');
        }
    }

    private function currentHash(string $relativePath): ?string
    {
        $this->assertDirectories();
        $path = $this->publicRoot . '/' . $relativePath;
        $parent = \dirname($path);
        if (LocalFilesystem::exists($parent) && !LocalFilesystem::directory($parent)) {
            throw new PublicationFailed('A publication directory is missing or unsafe.');
        }

        if (!LocalFilesystem::exists($path)) {
            return null;
        }

        if (!LocalFilesystem::regular($path)) {
            throw new PublicationFailed('Cannot safely read: ' . $relativePath);
        }

        $hash = @hash_file('sha256', $path);
        if ($hash === false) {
            throw new PublicationFailed('Cannot safely read: ' . $relativePath);
        }

        return $hash;
    }

    /** @return array<string, string> */
    private function readManifest(PublicationPlan $plan): array
    {
        $this->assertDirectories();
        if (!LocalFilesystem::exists($this->manifest)) {
            return [];
        }

        $data = $this->decodeManifest();
        // Version 1 stores the configured origin text. Compare its parsed identity on every read.
        if (
            !\is_array($data)
            || ($data['version'] ?? null) !== 1
            || !\is_string($data['publicRoot'] ?? null)
            || LocalFilesystem::separators($data['publicRoot']) !== LocalFilesystem::separators($this->publicRoot)
            || !\is_string($data['origin'] ?? null)
            || Origin::tryFromString($data['origin'])?->key() !== Origin::fromString($plan->origin)->key()
            || !\is_array($data['files'] ?? null)
        ) {
            throw new PublicationFailed('Invalid manifest or publication target mismatch.');
        }

        return self::manifestEntries($data['files']);
    }

    private function decodeManifest(): mixed
    {
        if (!LocalFilesystem::regular($this->manifest)) {
            throw new PublicationFailed('Unsafe publication manifest.');
        }

        $contents = @file_get_contents($this->manifest, length: 16385);
        if ($contents === false || \strlen($contents) > 16384) {
            throw new PublicationFailed('Cannot read the publication manifest within its size limit.');
        }

        try {
            return json_decode($contents, associative: true, depth: 8, flags: \JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            throw new PublicationFailed('Invalid publication manifest JSON.', previous: $error);
        }
    }

    /**
     * @param array<array-key, mixed> $files
     * @return array<string, string>
     */
    private static function manifestEntries(array $files): array
    {
        $allowed = [];
        foreach (Standard::cases() as $standard) {
            $allowed[substr($standard->path(), 1)] = true;
        }

        $recorded = [];
        foreach ($files as $path => $hash) {
            if (
                !\is_string($path)
                || !isset($allowed[$path])
                || !\is_string($hash)
                || preg_match('/^[a-f0-9]{64}$/D', $hash) !== 1
            ) {
                throw new PublicationFailed('Invalid publication manifest entry.');
            }

            $recorded[$path] = $hash;
        }

        return $recorded;
    }

    /** @param array<string, string> $recorded */
    private function writeManifest(PublicationPlan $plan, array $recorded): void
    {
        $this->assertDirectories();
        ksort($recorded, \SORT_STRING);
        $contents = json_encode([
            'version' => 1,
            'publicRoot' => $this->publicRoot,
            'origin' => $plan->origin,
            'files' => (object) $recorded,
        ], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES) . "\n";

        LocalFilesystem::write($this->manifest, $contents, 0o600, !LocalFilesystem::exists($this->manifest));
    }

    private static function contains(string $root, string $path): bool
    {
        $root = LocalFilesystem::separators($root);
        $path = LocalFilesystem::separators($path);
        // Conservative rejection only: never use folded spelling as manifest identity.
        if (\PHP_OS_FAMILY === 'Windows') {
            return strcasecmp($root, $path) === 0
                || strncasecmp($path, $root . \DIRECTORY_SEPARATOR, \strlen($root) + 1) === 0;
        }

        // Existing directories: device/inode identity also detects case aliases on macOS.
        $identity = @stat($root);
        $parent = $path;
        while (true) {
            $candidate = @stat($parent);
            if ($identity !== false && $candidate !== false
                && $identity['dev'] === $candidate['dev'] && $identity['ino'] === $candidate['ino']) {
                return true;
            }
            if (\dirname($parent) === $parent) {
                break;
            }

            $parent = \dirname($parent);
        }

        return $root === $path || str_starts_with($path, $root . '/');
    }
}
