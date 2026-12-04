<?php

declare(strict_types=1);

use Alianet\WellKnown\Capability\PublicationMode;
use Alianet\WellKnown\Capability\ResourceCatalog;
use Alianet\WellKnown\Configuration\AuthoringSchema;

require __DIR__ . '/../vendor/autoload.php';

// Editorial labels and groupings. Publication modes come from Core's definitions.
$groups = [
    'Security and privacy' => [
        'security.txt' => 'Vulnerability disclosure contacts and policy.',
        'gpc.json' => 'Global Privacy Control declaration.',
        'tdmrep.json' => 'Text and data mining reservation rules.',
        'change-password' => 'Password change page discovery.',
    ],
    'Authentication and identity' => [
        'oauth-authorization-server' => 'OAuth authorization server metadata.',
        'oauth-protected-resource' => 'OAuth protected resource metadata.',
        'openid-configuration' => 'OpenID Connect provider discovery.',
        'jwks.json' => 'Public JSON Web Key Set at a conventional path.',
        'webauthn' => 'Related origins for a WebAuthn relying party ID.',
        'did.json' => 'Domain-level did:web identity document.',
        'nostr.json' => 'Nostr names, public keys and relay hints with browser CORS.',
        'atproto-did' => 'AT Protocol handle to DID mapping.',
    ],
    'Mobile applications' => [
        'apple-app-site-association' => 'Apple Universal Links and other Associated Domains relationships.',
        'assetlinks.json' => 'Digital Asset Links for Android apps and websites.',
    ],
    'Domain verification' => [
        'apple-developer-merchantid-domain-association' => 'Apple Pay Web Merchant Registration API proof.',
        'apple-developer-merchantid-domain-association.txt' => 'Apple Pay merchant portal proof.',
        'microsoft-identity-association.json' => 'Microsoft Entra publisher domain association.',
    ],
    'Email and messaging' => [
        'mta-sts.txt' => 'SMTP transport security policy.',
        'matrix/client' => 'Matrix client discovery with browser CORS and OPTIONS.',
    ],
    'Calendars and contacts' => [
        'caldav' => 'CalDAV service URL discovery.',
        'carddav' => 'CardDAV service URL discovery.',
    ],
    'Federation' => [
        'matrix/server' => 'Matrix federation server delegation with a 24-hour publication cache.',
        'nodeinfo' => 'Links to NodeInfo 2.1 server metadata.',
        'webfinger' => 'Public resource descriptors looked up by URI.',
    ],
    'APIs and artificial intelligence' => [
        'api-catalog' => 'JSON Linkset with a catalog Link on GET and HEAD in dynamic'
            . ' and generated Apache/Nginx hosting.',
        'agent-card.json' => 'Agent-to-Agent discovery metadata.',
    ],
    'Open source and funding' => [
        'funding-manifest-urls' => 'Links to project funding manifests.',
    ],
    'Legacy and catalog-only resources' => [
        'apple-developer-domain-association.txt' => 'Legacy Sign in with Apple association filename.',
    ],
];
$descriptions = array_merge(...array_values($groups));
$capabilities = [];
foreach (ResourceCatalog::all() as $capability) {
    if (!isset($descriptions[$capability->id])) {
        throw new RuntimeException('Add a catalog description for ' . $capability->id);
    }

    $capabilities[$capability->id] = $capability;
}

$workspace = dirname(__DIR__, 2);
$coreOnly = in_array('--core-only', $argv, true);
$packages = $coreOnly ? ['well-known'] : ['well-known', 'well-known-cli', 'well-known-bundle'];
$check = in_array('--check', $argv, true);
if (array_diff(array_slice($argv, 1), ['--check', '--core-only']) !== []) {
    fwrite(STDERR, "Usage: php tools/standard-catalog.php [--check] [--core-only]\n");
    exit(2);
}

$failed = false;
$authoring = AuthoringSchema::load()->catalog()['resources'];
foreach ($packages as $package) {
    $packageRoot = $coreOnly ? dirname(__DIR__) : "$workspace/$package";
    $readme = "$packageRoot/README.md";
    if (!is_file($readme)) {
        fwrite(STDERR, "Expected $package as a workspace checkout at $workspace/$package.\n");
        exit(2);
    }

    $core = $package === 'well-known';
    $cli = $package === 'well-known-cli';
    $registryLink = $core ? 'docs/registry.md' : 'https://github.com/alianet/well-known/blob/HEAD/docs/registry.md';
    $table = "[Browse the standard guides](docs/standards/README.md) · [Complete registry catalog]($registryLink)\n\n";
    $table .= "Publication is opt-in. Core levels describe catalog entries (L0), proof publication (L1), ";
    $table .= "validated and rendered documents (L2), and HTTP lookups or redirects (L3). ";
    $table .= "Consumer level C0 records catalog metadata for offline consumers.\n\n";
    $table .= "The registry also lists resources without a publication profile. Its `matrix` registration ";
    $table .= "covers the two concrete Matrix paths below. The base path has no endpoint.\n\n";
    $table .= "OAuth and OpenID Connect discovery support static publication for root identifiers. ";
    $table .= "Identifiers with path segments require an HTTP adapter.\n\n";
    if ($cli) {
        $table .= "The standalone CLI publishes static files. HTTP-only rows link to integration guidance.\n\n";
    } elseif (!$core) {
        $table .= "Use `external` to leave ownership to your deployment. It creates no bundle routes or files.\n\n";
    }

    $index = "# Standard guides\n\n<!-- Generated by tools/standard-catalog.php in the Core repository. -->\n\n";
    $index .= "See the [supported URI catalog](../../README.md#supported-well-known-uris) for modes and levels.\n\n";
    foreach ($groups as $group => $entries) {
        $table .= "### $group\n\n";
        $table .= "| URI | Purpose | Core level | Consumer level | Publication | Authoring | Guide |\n";
        $table .= "| --- | --- | --- | --- | --- | --- | --- |\n";
        $index .= "## $group\n\n";
        ksort($entries, SORT_STRING);
        foreach ($entries as $id => $description) {
            $capability = $capabilities[$id] ?? throw new RuntimeException('Unknown catalog resource: ' . $id);
            $modes = $capability->publicationModes();
            if ($cli) {
                $modes = array_filter(
                    $modes,
                    static fn(PublicationMode $mode): bool => $mode === PublicationMode::Static,
                );
            } elseif (!$core && $modes !== []) {
                $modes[] = PublicationMode::External;
            }

            $publication = $modes === [] ? ($capability->httpRoute === null ? 'Catalog only' : 'HTTP adapter required')
                : implode(', ', array_map(static fn(PublicationMode $mode): string => ucfirst($mode->value), $modes));
            $file = str_replace('/', '-', $id) . '.md';
            if (!is_file("$packageRoot/docs/standards/$file")) {
                fwrite(STDERR, "$package is missing docs/standards/$file\n");
                $failed = true;
            }
            $table .= "| `$capability->basePath` | $description | $capability->implementationLevel | ";
            $table .= "{$capability->consumerLevel->value} | $publication | ";
            $authoringLabel = match ($authoring[$id]['status']) {
                'document' => 'Fields',
                'adapter-options' => $cli ? 'HTTP adapter required' : 'Route options',
                'catalog-only' => '—',
            };
            $table .= "$authoringLabel | ";
            $table .= "[Guide](docs/standards/$file) |\n";
            $index .= "- [`$id`]($file)\n";
        }
        $table .= "\n";
        $index .= "\n";
    }

    $contents = str_replace("\r\n", "\n", file_get_contents($readme));
    $start = '<!-- BEGIN GENERATED STANDARD CATALOG -->';
    $end = '<!-- END GENERATED STANDARD CATALOG -->';
    $pattern = '/' . preg_quote($start, '/') . '.*?' . preg_quote($end, '/') . '/s';
    $updated = preg_replace_callback($pattern, static fn(): string => "$start\n\n$table$end", $contents, -1, $count);
    if ($count !== 1 || substr_count($contents, $start) !== 1 || substr_count($contents, $end) !== 1) {
        fwrite(STDERR, "$package README must contain exactly one complete catalog section.\n");
        $failed = true;
        continue;
    }

    $generatedFiles = [
        $readme => $updated,
        "$packageRoot/docs/standards/README.md" => rtrim($index) . "\n",
    ];
    foreach ($generatedFiles as $path => $expected) {
        if (is_file($path) && str_replace("\r\n", "\n", file_get_contents($path)) === $expected) {
            continue;
        }
        if ($check || file_put_contents($path, $expected) === false) {
            fwrite(STDERR, "$path is missing or out of date.\n");
            $failed = true;
        }
    }
}

exit($failed ? 1 : 0);
