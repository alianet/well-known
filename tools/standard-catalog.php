<?php

declare(strict_types=1);

use Alianet\WellKnown\Capability\PublicationMode;
use Alianet\WellKnown\Capability\ResourceCatalog;
use Alianet\WellKnown\Configuration\AuthoringSchema;

require __DIR__ . '/../vendor/autoload.php';

// Editorial labels and groupings. Publication modes come from Core's definitions.
$groups = [
    'Security and privacy' => [
        'brski' => 'Device bootstrapping with application-managed vouchers.',
        'cmp' => 'Certificate management over HTTP with an application PKI handler.',
        'coap-eap' => 'EAP authentication over CoAP.',
        'dots' => 'DDoS mitigation signaling over CoAP.',
        'edhoc' => 'EDHOC key exchange over CoAP.',
        'est' => 'Certificate enrollment over secure transport with an application handler.',
        'ohttp-gateway' => 'Oblivious HTTP key discovery and encapsulated requests.',
        'stun-key' => 'STUN key delivery over mutually authenticated HTTPS.',
        'security.txt' => 'Vulnerability disclosure contacts and policy.',
        'dnt-policy.txt' => 'EFF Do Not Track policy commitment.',
        'gpc.json' => 'Global Privacy Control declaration.',
        'http-opportunistic' => 'HTTP origins for opportunistic encryption (Historic).',
        'privacy-sandbox-attestations.json' => 'Google Privacy Sandbox attestation file (deprecated).',
        'related-website-set.json' => 'Related Website Set primary or member file (deprecated).',
        'tpcd/grace-period.json' => 'Cookie grace period opt-out file (deprecated).',
        'mud' => 'Manufacturer Usage Description file at the withdrawn registration.',
        'tdmrep.json' => 'Text and data mining reservation rules.',
        'probing.txt' => 'Network measurement description and contacts.',
        'repute-template' => 'URI templates for reputation queries.',
        'trust.txt' => 'JournalList publisher affiliations and disclosures.',
        'change-password' => 'Password change page discovery.',
    ],
    'Authentication and identity' => [
        'genid' => 'RDF Skolem IRI lookup for replaced blank nodes.',
        'ni' => 'Retrieval of public objects by digest.',
        'idp-proxy' => 'Application JavaScript for WebRTC identity providers.',
        'hoba' => 'Origin-bound authentication with application-managed keys and challenges.',
        'jwt-vc-issuer' => 'SD-JWT VC issuer metadata and public key discovery.',
        'gnap-as-rs' => 'GNAP authorization server discovery for resource servers.',
        'private-token-issuer-directory' => 'Privacy Pass issuer request URL and public token keys.',
        'ssf-configuration' => 'Shared Signals Framework transmitter metadata.',
        'uma2-configuration' => 'UMA 2.0 authorization server metadata.',
        'nfv-oauth-server-configuration' => 'ETSI NFV OAuth server metadata.',
        'oauth-authorization-server' => 'OAuth authorization server metadata.',
        'oauth-protected-resource' => 'OAuth protected resource metadata.',
        'openid-configuration' => 'OpenID Connect provider discovery.',
        'openid-federation' => 'Supplied OpenID Federation Entity Configuration JWT.',
        'jwks.json' => 'Public JSON Web Key Set at a conventional path.',
        'webauthn' => 'Related origins for a WebAuthn relying party ID.',
        'did-configuration.json' => 'Domain linkage credentials for decentralized identifiers.',
        'did.json' => 'Domain-level did:web identity document.',
        'nostr.json' => 'Nostr names, public keys and relay hints with browser CORS.',
        'atproto-did' => 'AT Protocol handle to DID mapping.',
    ],
    'Mobile applications' => [
        'apple-app-site-association' => 'Apple Universal Links and other Associated Domains relationships.',
        'assetlinks.json' => 'Digital Asset Links for Android apps and websites.',
    ],
    'Domain verification' => [
        'tor-relay/rsa-fingerprint.txt' => 'Tor relay RSA fingerprints.',
        'tor-relay/ed25519-master-pubkey.txt' => 'Tor relay Ed25519 public master keys.',
        'pki-validation' => 'Domain control proofs for certificate authorities.',
        'acme-challenge' => 'ACME HTTP-01 key authorization lookup.',
        'appspecific' => 'Application files named by reverse DNS.',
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
        'ashrae' => 'BACnet/WS server discovery.',
        'coap' => 'CoAP over WebSockets.',
        'rd' => 'CoRE Resource Directory simple registration over CoAP.',
        'thread' => 'External Thread service. The format is not validated.',
        'mercure' => 'External hub for Server-Sent Events and publications.',
        'masque' => 'External UDP and IP proxy over HTTP Datagrams.',
        'looking-glass' => 'Application-provided network diagnostics in JSend JSON.',
        'csvm' => 'Ordered URI templates for CSV metadata discovery.',
        'ic-domains' => 'Custom domains for an Internet Computer canister.',
        'open-resource-discovery' => 'ORD document locations and access strategies.',
        'traffic-advice' => 'Traffic advice for prefetch proxies and other agents.',
        'terraform.json' => 'Terraform remote service discovery and login metadata.',
        'cyclic-trigger' => 'Parameterless activation of an application workload.',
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

$check = in_array('--check', $argv, true);
if (array_diff(array_slice($argv, 1), ['--check']) !== []) {
    fwrite(STDERR, "Usage: php tools/standard-catalog.php [--check]\n");
    exit(2);
}

$failed = false;
$authoring = AuthoringSchema::load()->catalog()['resources'];
$packageRoot = dirname(__DIR__);
$readme = "$packageRoot/README.md";
if (!is_file($readme)) {
    fwrite(STDERR, "Missing README.md in $packageRoot.\n");
    exit(2);
}

$table = "[Browse the standard guides](docs/standards/README.md) · [Complete registry catalog](docs/registry.md)\n\n";
$table .= "Publication is opt-in. Core levels describe catalog entries (L0), proof publication (L1), ";
$table .= "validated and rendered documents (L2), and HTTP lookups or redirects (L3). ";
$table .= "Consumer level C0 records catalog metadata for offline consumers.\n\n";
$table .= "Unreleased [Wire readers](docs/wire.md) add bounded offline JSON/text parsing and document GET header rules. ";
$table .= "See the [reader scope matrix](docs/release-scope-unreleased.md); publication and consumer levels below are unchanged.\n\n";
$table .= "The registry also lists resources without a publication profile. Each of `matrix` and `tor-relay` ";
$table .= "has two supported paths below. Neither base path has an endpoint.\n\n";
$table .= "OAuth and OpenID Connect discovery support static publication for root identifiers. ";
$table .= "Identifiers with path segments require an HTTP adapter. ";
$table .= "Server, provider and protected resource metadata require one RFC 6749 scope token per `scopes_supported` entry.\n\n";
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
        $publication = $modes === [] ? ($capability->httpRoute === null ? 'Catalog only' : 'HTTP adapter required')
            : implode(', ', array_map(static fn(PublicationMode $mode): string => ucfirst($mode->value), $modes));
        if ($capability->handlingKind === Alianet\WellKnown\Capability\HandlingKind::ExternalService) {
            $publication = 'External';
        }
        $file = match ($capability->registrationSuffix) {
            'tpcd', 'tor-relay' => $capability->registrationSuffix . '.md',
            default => str_replace('/', '-', $id) . '.md',
        };
        if (!is_file("$packageRoot/docs/standards/$file")) {
            fwrite(STDERR, "Core is missing docs/standards/$file\n");
            $failed = true;
        }
        $table .= "| `$capability->basePath` | $description | $capability->implementationLevel | ";
        $table .= "{$capability->consumerLevel->value} | $publication | ";
        $authoringLabel = match ($authoring[$id]['status']) {
            'document' => 'Fields',
            'adapter-options' => 'Route options',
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
    fwrite(STDERR, "Core README must contain exactly one complete catalog section.\n");
    exit(1);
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

exit($failed ? 1 : 0);
