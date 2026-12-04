<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\Configuration;
use Alianet\WellKnown\Http\Endpoint;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResolver;
use Alianet\WellKnown\Http\Route;
use Alianet\WellKnown\StaticPublishing\ChangeKind;
use Alianet\WellKnown\StaticPublishing\FilesystemGenerator;
use Alianet\WellKnown\StaticPublishing\PublicationFailed;
use Alianet\WellKnown\StaticPublishing\PublicationPlan;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class FilesystemGeneratorTest extends TestCase
{
    private const ORIGIN = 'https://example.test';
    private const GPC = '/public/.well-known/gpc.json';
    private string $root;
    private FilesystemGenerator $generator;

    protected function setUp(): void
    {
        $base = realpath(sys_get_temp_dir());
        self::assertIsString($base);
        $this->root = $base . '/well-known-test-' . bin2hex(random_bytes(8));
        mkdir($this->root);
        mkdir($this->root . '/public');
        mkdir($this->root . '/state', 0o700);
        $this->generator = new FilesystemGenerator($this->root . '/public', $this->root . '/state');
    }

    protected function tearDown(): void
    {
        chmod($this->root . '/state', 0o700);
        $this->removeTree($this->root);
    }

    public function testDirectoryAccessPreservesCanonicalAndTraversalChecks(): void
    {
        $public = $this->root . '/public';
        self::assertTrue(\Alianet\WellKnown\StaticPublishing\LocalFilesystem::directory($public));
        self::assertFalse(\Alianet\WellKnown\StaticPublishing\LocalFilesystem::directory($public . '/.'));
        self::assertFalse(\Alianet\WellKnown\StaticPublishing\LocalFilesystem::directory($public . '/missing'));
        if (\PHP_OS_FAMILY === 'Windows') {
            return;
        }

        chmod($public, 0o600);
        try {
            self::assertFalse(\Alianet\WellKnown\StaticPublishing\LocalFilesystem::directory($public));
        } finally {
            chmod($public, 0o755);
        }
    }

    public function testFixtureCleanupPreservesDirectorySymlinkTarget(): void
    {
        $target = $this->root . '/cleanup-target';
        $fixture = $this->root . '/cleanup-fixture';
        mkdir($target);
        mkdir($fixture);
        file_put_contents($target . '/keep', 'external bytes');
        self::assertTrue(symlink($target, $fixture . '/directory-link'));
        self::assertTrue(symlink($target . '/keep', $fixture . '/file-link'));

        $danglingTarget = $this->root . '/dangling-directory-target';
        mkdir($danglingTarget);
        self::assertTrue(symlink($danglingTarget, $fixture . '/dangling-directory-link'));
        self::assertTrue(rmdir($danglingTarget));
        clearstatcache(true);
        self::assertTrue(is_link($fixture . '/dangling-directory-link'));
        self::assertFalse(is_dir($fixture . '/dangling-directory-link'));

        $this->removeTree($fixture);

        self::assertDirectoryDoesNotExist($fixture);
        self::assertSame('external bytes', file_get_contents($target . '/keep'));
    }

    public function testMatrixNestedPublicationPreservesExternalSibling(): void
    {
        $plan = $this->matrixPlan();
        $directory = $this->root . '/public/.well-known/matrix';
        $this->generator->dryRun($plan);
        self::assertDirectoryDoesNotExist($directory);
        self::assertSame(ChangeKind::Create, $this->generator->generate($plan)[0]->kind);
        self::assertSame(
            $plan->files['.well-known/matrix/client']->body,
            file_get_contents($directory . '/client'),
        );
        self::assertTrue($this->generator->check($plan));
        file_put_contents($directory . '/server', 'externally managed');
        $this->generator->clean($this->emptyPlan());
        self::assertFileDoesNotExist($directory . '/client');
        self::assertSame('externally managed', file_get_contents($directory . '/server'));
    }

    public function testMatrixServerPublishesOnlyItsOwnedFile(): void
    {
        $config = Configuration::fromArray([
            'endpoints' => ['matrix/server' => ['enabled' => true, 'server' => 'Matrix.Example:8448']],
        ]);
        $plan = PublicationPlan::fromConfiguration($config, self::ORIGIN);
        $directory = $this->root . '/public/.well-known/matrix';
        $this->generator->dryRun($plan);
        self::assertDirectoryDoesNotExist($directory);
        self::assertSame(ChangeKind::Create, $this->generator->generate($plan)[0]->kind);
        self::assertSame('{"m.server":"Matrix.Example:8448"}', file_get_contents($directory . '/server'));
        self::assertTrue($this->generator->check($plan));
        file_put_contents($directory . '/client', 'externally managed');
        $this->generator->clean($this->emptyPlan());
        self::assertFileDoesNotExist($directory . '/server');
        self::assertSame('externally managed', file_get_contents($directory . '/client'));
    }

    public function testMatrixNestedPublicationRejectsSymlinkParent(): void
    {
        $directory = $this->root . '/public/.well-known';
        mkdir($directory);
        $external = $this->root . '/external';
        mkdir($external);
        if (!@symlink($external, $directory . '/matrix')) {
            self::markTestSkipped('Cannot create a symlink.');
        }

        $plan = $this->matrixPlan();
        self::assertSame(ChangeKind::Conflict, $this->generator->dryRun($plan)[0]->kind);
        try {
            $this->generator->generate($plan);
            self::fail('Expected publication to fail.');
        } catch (PublicationFailed) {
            self::assertFileDoesNotExist($external . '/client');
        }
    }

    public function testDiscoveryPublicationPreservesProofBytesAndCanCleanOwnedFiles(): void
    {
        $path = '/.well-known/apple-developer-merchantid-domain-association';
        $proof = "0123456789abcdef\r\n";
        $plan = PublicationPlan::fromConfiguration(Configuration::fromArray([
            'endpoints' => [
                'apple-developer-merchantid-domain-association' => ['enabled' => true, 'content' => $proof],
            ],
        ]), self::ORIGIN);
        $this->generator->generate($plan);
        self::assertSame($proof, file_get_contents($this->root . '/public' . $path));
        self::assertTrue($this->generator->check($plan));
        $this->generator->clean($this->emptyPlan());
        self::assertFileDoesNotExist($this->root . '/public' . $path);
    }

    public function testProtectedResourceMetadataIsConsistentOnDiskAndOverHttp(): void
    {
        $id = 'oauth-protected-resource';
        $resource = [
            'resource' => self::ORIGIN,
            'authorization_servers' => ['https://auth.example.test'],
            'scopes_supported' => ['read'],
        ];
        $disabled = Configuration::fromArray(['endpoints' => [$id => $resource]]);
        self::assertSame([], $this->generator->generate(PublicationPlan::fromConfiguration($disabled, self::ORIGIN)));
        $path = '/.well-known/' . $id;
        $file = $this->root . '/public' . $path;
        self::assertFileDoesNotExist($file);

        $configuration = Configuration::fromArray(['endpoints' => [$id => $resource + ['enabled' => true]]]);
        $plan = PublicationPlan::fromConfiguration($configuration, self::ORIGIN);
        $endpoint = Endpoint::discovery($configuration->documents[$id], self::ORIGIN);
        $resolver = new EndpointResolver([self::ORIGIN => [$endpoint]]);

        self::assertSame(ChangeKind::Create, $this->generator->generate($plan)[0]->kind);
        self::assertTrue($this->generator->check($plan));
        $result = $resolver->resolve(new EndpointContext(self::ORIGIN, 'GET', $path));
        self::assertNotNull($result);
        self::assertSame(200, $result->statusCode);
        self::assertSame(file_get_contents($file), $result->body);
        self::assertSame([$plan->files[substr($path, 1)]->mediaType], $result->headers['Content-Type']);
        self::assertSame($resource, json_decode($result->body, true, flags: \JSON_THROW_ON_ERROR));
        self::assertNull($resolver->resolve(new EndpointContext('https://other.example.test', 'GET', $path)));
    }

    public function testAppleAssociationIsConsistentOnDiskAndOverHttp(): void
    {
        $id = 'apple-app-site-association';
        $path = '/.well-known/' . $id;
        $configuration = Configuration::fromArray(['endpoints' => [$id => [
            'enabled' => true,
            'applinks' => [
                'details' => [[
                    'appID' => 'ABCDE12345.com.example.test',
                    'components' => [
                        ['#' => 'skip', 'exclude' => true],
                        ['?' => 'id=????', 'caseSensitive' => false, 'percentEncoded' => false],
                    ],
                    'defaults' => ['caseSensitive' => true],
                ]],
                'defaults' => ['percentEncoded' => true],
            ],
        ]]]);
        $this->generator->generate(PublicationPlan::fromConfiguration($configuration, self::ORIGIN));
        $endpoint = Endpoint::discovery($configuration->documents[$id], self::ORIGIN);
        $resolver = new EndpointResolver([self::ORIGIN => [$endpoint]]);
        $get = $resolver->resolve(new EndpointContext(self::ORIGIN, 'GET', $path, 'appID=other'));
        $head = $resolver->resolve(new EndpointContext(self::ORIGIN, 'HEAD', $path));

        self::assertNotNull($get);
        self::assertNotNull($head);
        self::assertSame(Route::AppleAssociation, Route::match($path));
        self::assertSame(200, $get->statusCode);
        self::assertSame(['Content-Type' => ['application/json'], 'Cache-Control' => ['no-store']], $get->headers);
        self::assertSame($get->body, file_get_contents($this->root . '/public' . $path));
        self::assertStringEqualsFile(__DIR__ . '/Fixtures/documents/aasa-modern.expected', $get->body);
        self::assertSame(200, $head->statusCode);
        self::assertSame($get->headers, $head->headers);
        self::assertSame('', $head->body);

        $post = $resolver->resolve(new EndpointContext(self::ORIGIN, 'POST', $path));
        self::assertSame(405, $post?->statusCode);
        self::assertSame(['GET, HEAD'], $post->headers['Allow']);
        self::assertNull($resolver->resolve(new EndpointContext('https://other.test', 'GET', $path)));
        self::assertNull($resolver->resolve(new EndpointContext(self::ORIGIN, 'GET', '/' . $id)));
        self::assertNull($resolver->resolve(new EndpointContext(self::ORIGIN, 'GET', $path . '.json')));
        self::assertNull((new EndpointResolver())->resolve(new EndpointContext(self::ORIGIN, 'GET', $path)));
    }

    public function testDryRunAndLifecyclePreserveExternalFiles(): void
    {
        $plan = $this->gpc(true);
        self::assertSame(ChangeKind::Create, $this->generator->dryRun($plan)[0]->kind);
        self::assertFalse($this->generator->check($plan));
        self::assertSame(['.', '..'], scandir($this->root . '/public'));
        self::assertSame(['.', '..'], scandir($this->root . '/state'));

        self::assertSame(ChangeKind::Create, $this->generator->generate($plan)[0]->kind);
        self::assertSame("{\"gpc\":true,\"lastUpdate\":\"2026-01-01\"}\n", file_get_contents($this->root . self::GPC));
        self::assertTrue($this->generator->check($plan));
        $manifest = file_get_contents($this->root . '/state/manifest.json');
        self::assertSame([], $this->generator->generate($this->gpc(true)));
        self::assertSame($manifest, file_get_contents($this->root . '/state/manifest.json'));

        $updated = $this->gpc(false);
        $change = $this->generator->diff($updated)[0];
        self::assertSame(ChangeKind::Update, $change->kind);
        self::assertSame($change->recordedHash, $change->currentHash);
        self::assertNotSame($change->currentHash, $change->desiredHash);
        self::assertSame(ChangeKind::Update, $this->generator->generate($updated)[0]->kind);
        self::assertTrue($this->generator->check($updated));

        $challenge = $this->root . '/public/.well-known/acme-challenge';
        mkdir($challenge);
        file_put_contents($challenge . '/token', 'external');
        $empty = $this->emptyPlan();
        self::assertSame(ChangeKind::Remove, $this->generator->diff($empty)[0]->kind);
        self::assertSame([], $this->generator->generate($empty));
        self::assertSame(ChangeKind::Remove, $this->generator->clean($empty)[0]->kind);
        self::assertFileDoesNotExist($this->root . self::GPC);
        self::assertSame('external', file_get_contents($challenge . '/token'));
        self::assertTrue($this->generator->check($empty));
    }

    public function testUnownedIdenticalContentConflictsAndIsPreserved(): void
    {
        $plan = $this->gpc(true);
        mkdir($this->root . '/public/.well-known');
        file_put_contents($this->root . self::GPC, $plan->files['.well-known/gpc.json']->body);
        try {
            $this->generator->generate($plan);
            self::fail('Expected a conflict.');
        } catch (PublicationFailed $error) {
            self::assertSame(ChangeKind::Conflict, $error->conflicts[0]->kind);
            self::assertSame([], $error->applied);
        }

        self::assertFileExists($this->root . self::GPC);
        self::assertFileDoesNotExist($this->root . '/state/manifest.json');
    }

    public function testDirectoryCollisionBlocksTheWholeGeneration(): void
    {
        mkdir($this->root . '/public/.well-known');
        mkdir($this->root . self::GPC);
        $plan = PublicationPlan::fromConfiguration(Configuration::fromArray([
            'endpoints' => [
                'apple-app-site-association' => [
                    'enabled' => true,
                    'webcredentials' => ['apps' => ['ABCDE12345.com.example.app']],
                ],
                'gpc.json' => ['enabled' => true, 'gpc' => true, 'lastUpdate' => '2026-01-01'],
            ],
        ]), self::ORIGIN);

        try {
            $this->generator->generate($plan);
            self::fail('Expected a directory collision.');
        } catch (PublicationFailed $error) {
            self::assertSame([], $error->applied);
            self::assertSame('.well-known/gpc.json', $error->conflicts[0]->path);
            self::assertSame(['.', '..', 'gpc.json'], scandir($this->root . '/public/.well-known'));
        }
    }

    public function testModifiedOwnedFileCannotBeCleaned(): void
    {
        $this->generator->generate($this->gpc(true));
        file_put_contents($this->root . self::GPC, 'changed externally');

        try {
            $this->generator->clean($this->emptyPlan());
            self::fail('Expected a conflict.');
        } catch (PublicationFailed $error) {
            self::assertSame(ChangeKind::Conflict, $error->conflicts[0]->kind);
            self::assertSame('changed externally', file_get_contents($this->root . self::GPC));
        }
    }

    public function testMissingOwnedFileCanBeRestoredOrForgotten(): void
    {
        $plan = $this->gpc(true);
        $this->generator->generate($plan);
        unlink($this->root . self::GPC);
        self::assertSame(ChangeKind::Restore, $this->generator->generate($plan)[0]->kind);
        unlink($this->root . self::GPC);
        self::assertSame(ChangeKind::Forget, $this->generator->clean($this->emptyPlan())[0]->kind);
        self::assertTrue($this->generator->check($this->emptyPlan()));
    }

    public function testManifestRejectsTraversalAndExternalPaths(): void
    {
        $manifest = $this->root . '/state/manifest.json';
        $outside = $this->root . '/public/foreign';
        file_put_contents($outside, 'keep');
        foreach (['.well-known/../foreign', '.well-known/%2e%2e/foreign', '.well-known/acme-challenge'] as $path) {
            file_put_contents($manifest, json_encode([
                'version' => 1,
                'publicRoot' => $this->root . '/public',
                'origin' => self::ORIGIN,
                'files' => [$path => hash('sha256', 'keep')],
            ], \JSON_THROW_ON_ERROR));

            try {
                $this->generator->clean($this->emptyPlan());
                self::fail('Expected the manifest entry to be rejected.');
            } catch (PublicationFailed $error) {
                self::assertSame('Invalid publication manifest entry.', $error->getMessage());
                self::assertSame('keep', file_get_contents($outside));
            }
        }
    }

    public function testStateCannotBeUnderPublicRoot(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new FilesystemGenerator($this->root . '/public', $this->root . '/public');
    }

    public function testSymlinkedEndpointDirectoryIsRejected(): void
    {
        symlink($this->root . '/state', $this->root . '/public/.well-known');
        try {
            $this->generator->generate($this->gpc(true));
            self::fail('Expected the symlinked directory to be rejected.');
        } catch (PublicationFailed) {
            self::assertSame(['.', '..'], scandir($this->root . '/state'));
        }
    }

    public function testDanglingEndpointSymlinkConflicts(): void
    {
        mkdir($this->root . '/public/.well-known');
        $target = $this->root . '/outside';
        touch($target);
        self::assertTrue(symlink($target, $this->root . self::GPC));
        unlink($target);
        clearstatcache(true);
        self::assertTrue(is_link($this->root . self::GPC));
        self::assertSame(ChangeKind::Conflict, $this->generator->diff($this->gpc(true))[0]->kind);

        try {
            $this->generator->generate($this->gpc(true));
            self::fail('Expected a conflict.');
        } catch (PublicationFailed) {
            self::assertFileDoesNotExist($target);
            self::assertTrue(is_link($this->root . self::GPC));
        }
    }

    public function testManifestSymlinkIsRejected(): void
    {
        $target = $this->root . '/outside';
        touch($target);
        self::assertTrue(symlink($target, $this->root . '/state/manifest.json'));
        unlink($target);
        clearstatcache(true);
        self::assertTrue(is_link($this->root . '/state/manifest.json'));
        $this->expectException(PublicationFailed::class);
        $this->generator->generate($this->gpc(true));
    }

    public function testConcurrentWriterCannotAcquireLock(): void
    {
        $lock = fopen($this->root . '/state/publication.lock', 'xb');
        self::assertIsResource($lock);
        self::assertTrue(flock($lock, \LOCK_EX | \LOCK_NB));
        try {
            self::assertSame(ChangeKind::Create, $this->generator->dryRun($this->gpc(true))[0]->kind);
            $this->expectException(PublicationFailed::class);
            $this->expectExceptionMessage('Cannot acquire the publication lock.');
            $this->generator->generate($this->gpc(true));
        } finally {
            fclose($lock);
        }
    }

    public function testManifestFailureReportsFileAlreadyPublished(): void
    {
        touch($this->root . '/state/publication.lock');
        $sid = null;
        if (\PHP_OS_FAMILY === 'Windows') {
            $sid = trim($this->nativeCommand(['powershell', '-NoProfile', '-Command',
                '[System.Security.Principal.WindowsIdentity]::GetCurrent().User.Value']));
            self::assertMatchesRegularExpression('/^S-1-[0-9-]+$/D', $sid);
            $this->nativeCommand(['icacls', $this->root . '/state', '/deny', '*' . $sid . ':(WD,AD)']);
        } else {
            chmod($this->root . '/state', 0o500);
        }
        if ($sid === null && is_writable($this->root . '/state')) {
            self::markTestSkipped('Requires a user without permission to bypass directory modes.');
        }

        try {
            $probe = @fopen($this->root . '/state/denied-probe', 'xb');
            if ($probe !== false) {
                fclose($probe);
            }

            self::assertFalse($probe, 'The fixture must effectively deny file creation.');
            $this->generator->generate($this->gpc(true));
            self::fail('Expected manifest write failure.');
        } catch (PublicationFailed $error) {
            self::assertCount(1, $error->applied);
            self::assertSame(ChangeKind::Create, $error->applied[0]->kind);
            self::assertFileExists($this->root . self::GPC);
            self::assertFileDoesNotExist($this->root . '/state/manifest.json');
        } finally {
            if ($sid !== null) {
                $this->nativeCommand(['icacls', $this->root . '/state', '/remove:d', '*' . $sid]);
            }
        }
    }

    public function testStateIsBoundToOneOrigin(): void
    {
        $this->generator->generate($this->gpc(true));
        $this->expectException(PublicationFailed::class);
        $this->generator->clean(PublicationPlan::fromConfiguration(
            Configuration::fromArray([]),
            'https://other.example.test',
        ));
    }

    public function testStateRecognizesAnExplicitDefaultPort(): void
    {
        $this->generator->generate($this->gpc(true));
        $plan = PublicationPlan::fromConfiguration(Configuration::fromArray([]), self::ORIGIN . ':443');

        $this->generator->clean($plan);

        self::assertFileDoesNotExist($this->root . self::GPC);
    }

    public function testLegacyIpv6ManifestOwnership(): void
    {
        $legacy = 'https://[2001:0db8:0:0:0:0:0:1]:443';
        $equivalent = 'https://[2001:db8::1]';
        $this->generator->generate($this->gpc(true, $legacy));
        $manifest = $this->root . '/state/manifest.json';
        $original = file_get_contents($manifest);
        self::assertIsString($original);
        self::assertStringContainsString($legacy, $original);
        self::assertTrue($this->generator->check($this->gpc(true, $equivalent)));
        self::assertSame([], $this->generator->generate($this->gpc(true, $equivalent)));
        self::assertSame($original, file_get_contents($manifest));

        foreach (['http://[2001:db8::1]:443', $equivalent . ':8443', 'https://[2001:db8::2]'] as $other) {
            try {
                $this->generator->clean(PublicationPlan::fromConfiguration(Configuration::fromArray([]), $other));
                self::fail('A different origin must not acquire ownership.');
            } catch (PublicationFailed $error) {
                self::assertStringContainsString('publication target mismatch', $error->getMessage());
            }
            self::assertSame($original, file_get_contents($manifest));
            self::assertTrue($this->generator->check($this->gpc(true, $equivalent)));
        }

        self::assertSame(ChangeKind::Update, $this->generator->generate($this->gpc(false, $equivalent))[0]->kind);
        self::assertTrue($this->generator->check($this->gpc(false, $legacy)));
    }

    public function testNativeCanonicalSpellingPreservesManifestOwnership(): void
    {
        $this->generator->generate($this->gpc(true));
        $public = realpath($this->root . '/public');
        $state = realpath($this->root . '/state');
        self::assertIsString($public);
        self::assertIsString($state);
        $native = new FilesystemGenerator($public, $state);
        self::assertTrue($native->check($this->gpc(true)));
        self::assertSame(ChangeKind::Update, $native->generate($this->gpc(false))[0]->kind);
        self::assertTrue($this->generator->check($this->gpc(false)));
    }

    public function testTraversalSpellingIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new FilesystemGenerator($this->root . '/public/../public', $this->root . '/state');
    }

    public function testFilesystemRootIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new FilesystemGenerator(\dirname($this->root, 50), $this->root . '/state');
    }

    /** @param list<string> $arguments */
    private function nativeCommand(array $arguments): string
    {
        $process = proc_open($arguments, [1 => ['pipe', 'w'], 2 => \STDERR], $pipes);
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        self::assertSame(0, proc_close($process), $output);
        return $output;
    }

    private function gpc(bool $value, string $origin = self::ORIGIN): PublicationPlan
    {
        return PublicationPlan::fromConfiguration(Configuration::fromArray([
            'endpoints' => [
                'gpc.json' => ['enabled' => true, 'gpc' => $value, 'lastUpdate' => '2026-01-01'],
            ],
        ]), $origin);
    }

    private function matrixPlan(): PublicationPlan
    {
        return PublicationPlan::fromConfiguration(Configuration::fromArray([
            'endpoints' => ['matrix/client' => ['enabled' => true, 'homeserver' => 'https://matrix.example']],
        ]), self::ORIGIN);
    }

    private function emptyPlan(): PublicationPlan
    {
        return PublicationPlan::fromConfiguration(Configuration::fromArray([]), self::ORIGIN);
    }

    private function removeTree(string $directory): void
    {
        $entries = scandir($directory);
        self::assertIsArray($entries);
        foreach (array_diff($entries, ['.', '..']) as $entry) {
            $path = $directory . '/' . $entry;
            if (!is_link($path) && is_dir($path)) {
                $this->removeTree($path);
            } elseif (\PHP_OS_FAMILY === 'Windows' && is_link($path)) {
                // is_dir follows the target and cannot classify a dangling directory link.
                // Probe entry removal: rmdir handles directory links, unlink file links.
                if (!@rmdir($path)) {
                    self::assertTrue(unlink($path));
                }
            } else {
                self::assertTrue(unlink($path));
            }
        }

        self::assertTrue(rmdir($directory));
    }
}
