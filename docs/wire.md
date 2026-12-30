# Offline JSON and text parsing

`Alianet\WellKnown\Wire\WireParser` receives bytes and an immutable
`ParseContext`. A minimal context is `new ParseContext()`, selecting Wire
profile version 1. Optional `evaluatedAt` and `specificationRevision` default
to `null` and are informational caller metadata. Pass the exact final retrieval URI if known. The caller
must resolve ambiguous headers before supplying a parsed media type and its
parameters. The JSON parser accepts absent media types and application/json
(case insensitive). Parameters never change the UTF-8 requirement.

```php
use Alianet\WellKnown\Wire\JsonParser;
use Alianet\WellKnown\Wire\ParseContext;

$context = new ParseContext();
$result = (new JsonParser())->parse('{"extra":{"count":1e999}}', $context);
$count = $result->value()?->member('extra')?->member('count');
$lexeme = $count?->scalar(); // '1e999'
```

Only `parsed` carries a model. Other outcomes are `invalid` for rule
violations, `unsupported` for representations outside the profile, and
`limit_exceeded` when assessment stops at a local ceiling. Parsing alone
establishes no protocol validity, identity, freshness or trust.

### Context and profile version contract

`profileVersion` selects the Core Wire interpretation contract, independently
of protocol version fields inside a document and of `ValidationProfile`
(Strict, Development, Testing). The only supported Wire version is `1`.
Positive future values such as `999` are constructible but every built-in
parser returns `Unsupported` with exactly `UnsupportedVersion` and no model.
Nonpositive versions are invalid constructor arguments. An explicitly supplied
blank specification revision remains invalid; omit it or pass `null` instead.

All three implementations (`JsonParser`, `JsonDocumentParser`, `TextParser`)
apply this precedence: input byte ceiling, Wire profile version, representation
support, then syntax and document rules. Oversized input returns `LimitExceeded`
with `InputBytesLimit` even for an unsupported version. Version rejection does
not scan UTF-8, decode JSON, parse text, or validate document fields. Document
protocol versions remain governed by their individual profiles, which may also
report `UnsupportedVersion`; the diagnostic reference distinguishes the layer.

The constructor parameters are, in order,
`evaluatedAt`, `specificationRevision`, `profileVersion`, `retrievalUri`,
`mediaType`, `parameters`, `limits`. The first two properties are nullable.
Integrations consuming contexts from other callers must handle null.
For explicit selection without metadata, use `new ParseContext(profileVersion: 1)`.

No parser uses `evaluatedAt` to assess time or freshness, authenticates the
claimed `specificationRevision`, selects a specification from that string,
or derives trust from these fields. `retrievalUri` is optional information,
not a request to dereference a resource. Protocol freshness, trust, fetching and
verification belong to the caller. Future interpretation contracts require an
explicitly supported Wire profile version; changing informational labels does
not negotiate a profile.

The [RFC 8259](https://www.rfc-editor.org/rfc/rfc8259.html) profile rejects
a leading BOM, unpaired surrogate escapes and repeated decoded member names
within an object. Names are compared without normalization. `ParseLimits`
can lower the defaults of 262144 bytes, 32 containers along a path (root
container at depth one), and 8192 object members and array entries combined.

Each `Model\JsonValue` has a `JsonKind`, one-based line and zero-based byte
offset at its member name or unnamed value. `children()` keeps input order.
`name()` preserves numeric-looking names. `member()` returns null for an
absent name and a node for a JSON null. Check the kind before using
`scalar()` as numbers retain their exact spelling. Keep unknown nodes intact.

Use `diagnostics` for reporting. Independent issues accumulate while token
boundaries remain reliable. Invalid encoding, lost structure or an exhausted
budget can stop traversal. Diagnostics use fixed messages and line numbers.
Treat the context, model, names and values as sensitive. Do not log them,
export them or expose the raw input in exceptions.

### Safe diagnostic logging and export boundaries

Log `$result->safeDiagnostics()` explicitly. This scalar array contains outcome,
code, line, severity and a fixed message derived from the diagnostic code.
It deliberately omits models, assessments, retrieval URIs, input names and
values, and caller-supplied diagnostic messages and references. The full
`diagnostics` property retains the original parser messages for explicit access.

`ParseResult::__debugInfo()` uses the same safe view for `var_dump` and
`print_r`. Other sensitive Wire objects (context, readers, models, opaque
files and assessments) return an empty debug view. All reject `serialize()`
via `__serialize()`. These hooks are convenience boundaries, not confidentiality
controls: **`var_export()` exposes private state**, as can reflection, array
casts and explicit accessors. JSON encoding and loggers with their own object
normalizers do not necessarily use `__debugInfo`. Never automatically export
whole objects for logging. No storage redesign or protection against
`var_export()` is promised.

Parser diagnostics and thrown exception messages use fixed text, without input.
`SensitiveParameter` hides designated arguments in PHP stack traces, but does
not sanitize arbitrary caller frames, exception objects or custom trace
collectors. Do not log full exception traces with arguments or local variables;
configure production exception reporting accordingly.
See PHP's [magic methods](https://www.php.net/manual/en/language.oop5.magic.php),
[`var_export`](https://www.php.net/manual/en/function.var-export.php) and
[`SensitiveParameter`](https://www.php.net/manual/en/class.sensitiveparameter.php)
references for the scope of these mechanisms.

## Response headers for document GETs

Use `Wire\ResponseHeaderPolicy` for the final successful GET of a
`Document\Standard`. A reader can enumerate `$policy->rules` or look up a
field, parameter or directive by name. Lookup is ASCII case-insensitive.
Each immutable rule supplies a reference and an explicit requirement.

```php
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Wire\ResponseHeaderPolicy;

$policy = ResponseHeaderPolicy::forStandard(Standard::ApiCatalog);
$mediaTypes = $policy->contentType->values; // ['application/linkset+json']
$missingType = $policy->contentType->requirement->missingSeverity(); // Severity::Error
$profile = $policy->rule('content-type', 'profile');
$missingProfile = $profile?->requirement->missingSeverity(); // Severity::Warning
$missingLink = $policy->rule('Link')?->requirement->missingSeverity(); // null
```

| Requirement | If absent |
| --- | --- |
| `required` | Error |
| `recommended` | Warning |
| `optional` | No diagnostic |

A null result from `rule()` means this profile has no assessment for the
field. Only check a parameter or directive when its parent field is present.
The reader handles HTTP syntax, duplicate fields, ambiguous media types,
status and retries. Keep these findings separate from the parser outcome.
Missing input metadata remains valid for offline parsing.

`HeaderRule::comparison` explicitly defines how `values` are evaluated.
`matchesValues(list<string> $actual): bool` compares **already parsed** values:

| `HeaderValueComparison` | Non-empty expectations |
| --- | --- |
| `SingleExact` | Exactly one actual value equals one expected alternative, byte for byte. |
| `SingleAsciiInsensitive` | Exactly one actual value equals one alternative, ignoring ASCII A–Z case. |
| `AllExact` | Every expected token occurs in the actual list, byte for byte. Extra tokens are allowed. |
| `AllAsciiInsensitive` | Every expected token occurs in the actual list, ignoring ASCII A–Z case. Extra tokens are allowed. |

An empty `values` list imposes no value constraint in every mode, even for an
empty actual list. This does **not** make a required field optional. For non-empty
expectations an empty actual list fails. List order and duplicate list tokens do
not affect containment. Single modes reject multiple actual values, including
duplicates. Equality is always for the complete token; no substring, wildcard,
Unicode folding, trimming or URI normalization is performed.

| Policy category | Consumer supplies as `$actual` | Comparison |
| --- | --- | --- |
| Content-Type | One media type essence (`type/subtype`), excluding parameters | `SingleAsciiInsensitive` alternatives |
| charset | One decoded parameter value | `SingleAsciiInsensitive` alternatives |
| api-catalog profile | Decoded parameter split into space-separated URI tokens | `AllExact` containment |
| CORS allowed methods | Parsed comma-separated method tokens | `AllExact` containment; `get` does not match `GET` |
| CORS allowed header names | Parsed comma-separated field-name tokens | `AllAsciiInsensitive` containment |
| Explicit wildcard origin | One parsed origin value | `SingleExact`; `*` is a literal expectation |
| Other open-valued fields/directives | Parsed values appropriate to the field | Empty expectations; no additional value constraint |

For example, the catalog profile matches
`$profile->matchesValues(['https://example.org/another', 'https://www.rfc-editor.org/info/rfc9727'])`.
It does not match an unsplit string containing both URIs or a case-altered URI.
Matrix requires all three listed CORS header names, allowing additional names;
its GET-only discovery policy requires `GET` among allowed methods. It does not
require every method from the general Matrix API recommendation.

These comparisons follow [RFC 9110 §§5.1, 8.3.1, 9.1](https://www.rfc-editor.org/rfc/rfc9110.html),
[RFC 9264 §5](https://www.rfc-editor.org/rfc/rfc9264.html#section-5) and
[Fetch CORS](https://fetch.spec.whatwg.org/#cors-protocol).
Consumers must validate HTTP syntax and resolve duplicates/ambiguities before
comparison, remove quoting/escaping and split lists using the field's grammar.
Do not pass raw field lines, comma-joined lists, or quoted parameters to this API.
The comparison does not interpret CORS wildcards as authorization, validate URI
syntax, enforce cache semantics or check request credentials. Those checks remain
with the consumer. Only evaluate parameter presence/value when its parent field
is present. Missing offline metadata is not an empty parsed field value.
The `comparison` argument defaults to `SingleAsciiInsensitive`; callers creating
custom case-sensitive/list rules must select their mode explicitly.

### Coverage

The policy covers all 47 document standards. It excludes service routes,
HEAD, OPTIONS, redirect hops and error responses. The same rules apply in
strict, development and testing profiles. Publisher defaults such as
`no-store` do not establish a requirement for readers.

| Content-Type | Documents | Additional rules and sources |
| --- | --- | --- |
| Required text/plain | security.txt, probing.txt | [RFC 9116 §§3–4](https://www.rfc-editor.org/rfc/rfc9116.html#section-3) requires UTF-8. The security.txt profile checks explicit charset. [RFC 9511 §2.2](https://www.rfc-editor.org/rfc/rfc9511.html#section-2.2) adopts the file format in §4, so the probing.txt charset parameter is optional. |
| Required text/plain | repute-template, both Tor relay files | [RFC 7072 §3.2](https://www.rfc-editor.org/rfc/rfc7072.html#section-3.2) recommends Expires for the template. [Tor proposal 326](https://spec.torproject.org/proposals/326-tor-relay-well-known-uri-rfc8615.html) specifies the relay media type. |
| Recommended text/plain | mta-sts.txt, atproto-did | [RFC 8461 §3.2](https://www.rfc-editor.org/rfc/rfc8461.html#section-3.2) recommends checking the type. The [AT Protocol handle method](https://atproto.com/specs/handle#https-well-known-method) permits tolerant readers. |
| Required application/json | assetlinks.json, gpc.json, webauthn, terraform.json, http-opportunistic | [Digital Asset Links](https://developers.google.com/digital-asset-links/v1/create-statement), [GPC §4.1](https://www.w3.org/TR/2026/WD-gpc-20260924/#gpc-support-representation), [WebAuthn 3](https://www.w3.org/TR/2026/REC-webauthn-3-20260825/#sctn-validating-related-origins), [Terraform discovery](https://developer.hashicorp.com/terraform/internals/remote-service-discovery), [RFC 8164 §2.3](https://www.rfc-editor.org/rfc/rfc8164.html#section-2.3). |
| Required application/json | open-resource-discovery | [ORD 1.18.0](https://github.com/open-resource-discovery/specification/blob/v1.18.0/docs/spec-v1/index.md#ord-configuration-endpoint) requires the UTF-8 charset parameter. Cache recommendations depend on deployment context. |
| Required application/json | jwt-vc-issuer | [SD-JWT VC draft 28 §4.2](https://datatracker.ietf.org/doc/html/draft-ietf-oauth-sd-jwt-vc-28#section-4.2). |
| Required application/json | SSF transmitter metadata | OpenID SSF 1.0 §7.2 |
| Required application/json | NFV OAuth | [ETSI GS NFV-SEC 022 V2.7.1 §5.1.4](https://www.etsi.org/deliver/etsi_gs/NFV-SEC/001_099/022/02.07.01_60/gs_NFV-SEC022v020701p.pdf) |
| Required application/json | UMA 2.0, OAuth authorization server, protected resource, OpenID configuration | [RFC 8414 §3.2](https://www.rfc-editor.org/rfc/rfc8414.html#section-3.2), [RFC 9728 §3.2](https://www.rfc-editor.org/rfc/rfc9728.html#section-3.2). [OIDC Discovery §4](https://openid.net/specs/openid-connect-discovery-1_0.html#ProviderConfig) recommends browser access using CORS or equivalent means. Missing CORS is advisory. |
| Required application/json | matrix/client | [Matrix 1.19 discovery and CORS](https://spec.matrix.org/v1.19/client-server-api/#server-discovery) recommends origin, methods and headers. The policy covers GET only. |
| Recommended application/json | matrix/server | [Matrix 1.19 server discovery](https://spec.matrix.org/v1.19/server-server-api/#getwell-knownmatrixserver) allows JSON parsing regardless of type. |
| Required application/linkset+json | api-catalog | [RFC 9727 §§2–4](https://www.rfc-editor.org/rfc/rfc9727.html#section-2) recommends the profile parameter. The Link requirement applies to HEAD. |
| Required application/trafficadvice+json | traffic-advice | [Traffic Advice §5](https://buettner.github.io/private-prefetch-proxy/traffic-advice.html#fetching) checks the media type essence. |
| Recommended, with alternatives | jwks.json, did.json, mud | See `contentType->values` for the accepted JSON representations. [did:web](https://w3c-ccg.github.io/did-method-web/) recommends cross-origin access. No issuer or OIDC context is assumed for a standalone JWK Set. |
| Recommended application/json | agent-card.json, nostr.json, microsoft-identity-association.json | [A2A 1.0.1 §8.6](https://a2a-protocol.org/v1.0.1/specification/) recommends Cache-Control with max-age and ETag, with optional Last-Modified. [NIP-05](https://github.com/nostr-protocol/nips/blob/master/05.md) recommends wildcard CORS. [Microsoft Entra](https://learn.microsoft.com/en-us/entra/identity-platform/howto-configure-publisher-domain#verify-a-new-domain-for-your-app) accepts UTF-8. |
| Recommended application/json | apple-app-site-association, did-configuration.json, gnap-as-rs, nodeinfo discovery, tdmrep.json, privacy-sandbox-attestations.json, related-website-set.json, tpcd/grace-period.json | General HTTP recommendation for known representations. The [NodeInfo](https://nodeinfo.diaspora.software/protocol.html) versioned profile belongs on the linked payload. |
| Recommended text/plain | trust.txt, csvm, funding-manifest-urls, ic-domains | General HTTP recommendation for known representations. |
| Required application/private-token-issuer-directory | private-token-issuer-directory | [RFC 9578 §4](https://www.rfc-editor.org/rfc/rfc9578.html#section-4). |
| Required application/entity-statement+jwt | openid-federation | OpenID Federation 1.0 §9.2. |
| Optional, unconstrained | Apple merchant files and dnt-policy.txt | Opaque retention only. |

Rules citing [RFC 9110 §8.3](https://www.rfc-editor.org/rfc/rfc9110.html#section-8.3)
apply the general recommendation to send Content-Type when the representation
is known. Their media type choices describe the supported Wire profile.
An unsupported representation can prevent parsing even when a missing
header would only warrant a warning.

## JSON document profiles

Use `JsonDocumentParser` with an explicit `Standard` to check the structure
of a particular document. The result uses the same lossless `JsonValue` tree
and limits as the generic parser. Read only the fields you understand.
Unknown optional members retain their names, position, order and value types
where the document grammar permits extensions. Terraform's root is entirely a
versioned service map; arbitrary root extension objects are not accepted.

```php
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Wire\JsonDocumentParser;
use Alianet\WellKnown\Wire\ParseContext;

$context = new ParseContext(new DateTimeImmutable('@0'), 'Digital Asset Links v1', 1);
$result = (new JsonDocumentParser(Standard::AssetLinks))->parse($bytes, $context);
foreach ($result->value()?->children() ?? [] as $statement) {
    $reference = $statement->member('include')?->scalar();
    // A reference is untrusted data. No request is made.
}
```

| Standard | Structural checks in profile v1 |
| --- | --- |
| JwtVcIssuer | Exact issuer comparison and one public JWK Set or JWK Set URL. See [SD-JWT VC metadata](standards/jwt-vc-issuer.md). |
| SsfConfiguration | SSF 1.0 issuer, endpoints, push and poll methods, subject defaults and authorization schemes. |
| NfvOAuthServer | ETSI NFV-SEC 022 §5.1.4 issuer, endpoints, required capabilities and mutual TLS flag. |
| Uma2Configuration | OAuth server metadata plus the claims interaction endpoint and UMA profile URIs. |
| OpenId, OAuthServer | Issuer, grant-dependent endpoints, response types, individual RFC 6749 §3.3 scope tokens, authentication algorithms, PAR, mTLS aliases, logout and CIBA. OpenID also requires JWKS URI, subject types and RS256 support. |
| OAuthResource | Resource identifier (query permitted), authorization servers, localized names and links, individual RFC 6749 §3.3 scope tokens, token and algorithm metadata. |
| Jwks | Public RSA, EC including secp256k1, OKP and AKP (ML-DSA-44/65/87), key operations, certificate fields and lifecycle metadata. Unsupported/incomplete public keys are skipped with warnings in the assessed view; raw nodes remain. |
| DidConfiguration | DIF context and domain linkage credentials as objects or compact JWTs, sharing one origin. A malformed entry invalidates the document. See [validity and binding](#did-configuration-validity-and-binding). |
| DidWeb | Root or path did:web, controllers, aliases, services, embedded and referenced methods, public JWK and [bounded Multikey formats](#multikey-format-scope). |
| AssetLinks | Android package and fingerprints, web origins, standalone include URLs. Dynamic relation extensions remain opaque. |
| AppleAssociation | Modern appIDs or appID with components, legacy appID with paths, apps lists for webcredentials, appclips and activitycontinuation. No pattern evaluation. |
| AgentCard | A2A 1.0 interfaces, capabilities, input and output modes, skill records with unique, case-sensitive IDs. The agent's own version is independent. |
| ApiCatalog | JSON Linkset with a link target. Check optional anchors and item targets. No HTTP Link header handling. |
| NodeInfo | Discovery links or a separately supplied payload for 1.0, 1.1, 2.0 or 2.1. Check version-specific software name lists and directional protocols in 1.x, lowercase ASCII software names (letters, digits and hyphens) and protocol lists in 2.x and nonnegative integer counters. No protocol or service allowlist. |
| MatrixClient, MatrixServer | Homeserver and optional identity server base URLs, delegated server name and optional port. |
| WebAuthn | Required string array; URI strings outside the lexical profile are skipped with warnings. No RP ID or Related Origins authorization. |
| Nostr, Microsoft | NIP-05 name and relay maps, application UUIDs respectively. |
| Gpc | Independent nullable support and date assessment with warnings for unknown members; raw fields remain. |
| TdmRep, TrafficAdvice | Ordered path rules with numeric 0 or 1; agent selectors with optional boolean disallow and exact fractions in [0, 1]. No policy decisions. |
| Terraform | Versioned service-map IDs and references; future services preserved with unassessed_service warnings, without protocol semantics. login.v1 requires both endpoints only for default/explicit authz_code; unknown grants are retained with unassessed_grant warnings. See [scope](standards/terraform.json.md#wire-reading-scope). |
| OpenResourceDiscovery | openResourceDiscoveryV1 configuration, optional base URL and document list, the four system perspectives, access strategy types and custom identifiers. |
| HttpOpportunistic | Distinct HTTP origins in the historical ASCII profile. |
| Mud, RelatedWebsiteSet, Tpcd, PrivacySandboxAttestations | Reuse Core's file checks including restrictions on private key material and controls. MUD is an opaque JSON object. Attestation parser version 1 only. |

Missing MIME is accepted. Supply application/json except for ApiCatalog
(application/linkset+json), TrafficAdvice (application/trafficadvice+json)
and Mud (application/mud+json or application/json). MatrixServer ignores MIME.
Pass parameters separately. All documents still require UTF-8.

GnapAsRs and PrivateTokenIssuerDirectory have publication profiles and header
rules but no reader; this parser returns `unsupported` for both. Use `JsonParser`
for a GNAP document when a generic JSON tree is enough.

An unsupported version yields `unsupported` without a model. A supported
alternative alongside a future interface, service or discovery relation
remains readable. No version is selected and no linked payload is retrieved.
The optional second constructor argument defaults to `ValidationProfile::Strict`.
Development and testing allow local HTTP for designated HTTPS references.
These checks never authorize access, prove an association or establish full
schema or protocol compliance. The offline profiles alone leave coverage at C0.

### DID Configuration validity and binding

The [DID Configuration](standards/did-configuration.json.md) profile checks structure
only. It requires `issuanceDate` before `expirationDate` but never compares them
with the current time or `evaluatedAt`. Expired and future credentials therefore
parse. DIF treats entries as independent, so evaluate each period with your own
clock and skip only the affected entry. Compare `credentialSubject.origin` with
the retrieval origin and verify signatures separately.

### Identity and public keys

Use the specific profile for untrusted identity documents. Generic JSON parsing
alone preserves arbitrary data including secrets. Jwks additionally accepts
application/jwk-set+json. DidWeb also accepts application/did+json and
application/did+ld+json. The latter requires `@context`. When present, the
context must be or start with `https://www.w3.org/ns/did/v1`. No context,
service, key, certificate or method reference is fetched.

```php
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Wire\IdentityMatch;
use Alianet\WellKnown\Wire\JsonDocumentParser;

$result = (new JsonDocumentParser(Standard::OpenId))->parse($bytes, $context);
$match = IdentityMatch::compare(Standard::OpenId, $result->value(), $expectedIssuer);
```

Pass the same standard and an independent expected identifier. Comparison
uses the decoded issuer, resource or DID id exactly, preserving case, escapes
in URLs, explicit ports and trailing slashes. A missing model, expected value
or applicable field gives `Unchecked`. A match conveys no trust.

CIBA metadata requires both the endpoint and delivery modes. No defaults
are inserted, including the default true for request_uri_parameter_supported.
Only the three nonempty compact segments and alphabet of signed_metadata
are checked. Claims are ignored. No signatures or tokens are verified.

For JWKS, RFC 7517 §5 says implementations SHOULD ignore unknown key types,
missing required key members and values outside supported ranges. Core retains
all nodes in the lossless `JsonValue` model and excludes unsuccessful per-key
assessments from `ParseResult::jwkSet()->keys()`, with literal warnings.
The assessed list preserves source order, which does not imply preference.
Missing/non-array `keys` or non-object entries invalidate the document.
Empty and entirely skipped sets parse successfully with an empty assessed list;
applications must explicitly handle the absence of usable candidates.
DID embedded JWKs retain their previous strict failure behavior.

```php
$result = (new JsonDocumentParser(Standard::Jwks))->parse($bytes, $context);
$assessed = $result->jwkSet(); // null on failure or for other document profiles
if ($assessed === null || $assessed->keys() === []) {
    throw new RuntimeException('No assessed key candidates.');
}
$raw = $result->value(); // still includes skipped keys and extensions
foreach ($assessed->keys() as $candidate) {
    // Apply trusted issuer, algorithm, purpose and key selection policy here.
    // Pass selected candidates to an established cryptographic library.
}
```

This view records the existing structural profile checks only: it does not prove
key strength, valid curve points, certificate trust, authenticity or suitability
for a particular operation. Do not iterate raw `keys` as if all had passed.
Unknown extensions are preserved and are not assessed as key parameters. Recognized private
JWK parameters, symmetric keys, private key fields and PEM private key markers
invalidate the whole document, including nested keys in extensions.
Multibase support covers the public formats in the matrix below, in base58btc.
Other encodings and unknown prefixes yield no model. Opaque extensions and
mislabeled bytes cannot be guaranteed secret-free. Checks cover the stated
wire size and structure; they do not establish mathematical key validity,
curve membership, canonical point coordinates, subgroup order, certificate
validity or correspondence, key usability, JSON-LD semantics or control of a DID.
No key is selected. Keep all model data out of logs.


### Multikey format scope

This is the actual offline parser scope, independent of publisher capabilities.
The [multicodec registry](https://github.com/multiformats/multicodec/blob/78028759a26d0650fe20e7a7963f6e712b426f9e/table.csv)
assigns all codes below as draft key codecs (reviewed 2026-12-27). Lengths
refer to material **after** the minimally encoded unsigned-varint prefix.
All listed prefixes take two bytes; the multibase `z` is outside those bytes.

| Code | Registered format / supported representation | Material bytes | Format source |
| --- | --- | --- | --- |
| `0xe7` | secp256k1-pub, compressed point | fixed 33 | [SEC 1 v2 §2.3.3][sec1], [SEC 2 v2 §2.4.1][sec2] |
| `0xea` | bls12_381-g1-pub, compressed point | fixed 48 | [BLS serialization][bls] |
| `0xeb` | bls12_381-g2-pub, compressed point | fixed 96 | [BLS serialization][bls] |
| `0xec` | x25519-pub, u coordinate | fixed 32 | [RFC 7748 §5][rfc7748] |
| `0xed` | ed25519-pub, encoded point | fixed 32 | [RFC 8032 §5.1.5][rfc8032] |
| `0xee` | bls12_381-g1g2-pub, G1 then G2 | fixed 144 | [Registration #185][bls-pair], [BLS serialization][bls] |
| `0xef` | sr25519-pub, compressed Ristretto | fixed 32 | [Schnorrkel PUBLIC_KEY_LENGTH / PublicKey::to_bytes][sr25519] |
| `0x1200` | p256-pub, compressed point | fixed 33 | [SEC 1 §2.3.3][sec1], [SEC 2 §2.4.2][sec2] |
| `0x1201` | p384-pub, compressed point | fixed 49 | [SEC 1 §2.3.3][sec1], [SEC 2 §2.5.1][sec2] |
| `0x1202` | p521-pub, compressed point | fixed 67 | [SEC 1 §2.3.3][sec1], [SEC 2 §2.6.1][sec2] |
| `0x1203` | ed448-pub, encoded point | fixed 57 | [RFC 8032 §5.2.5][rfc8032] |
| `0x1204` | x448-pub, u coordinate | fixed 56 | [RFC 7748 §5][rfc7748] |
| `0x1205` | rsa-pub, DER RSAPublicKey | variable, bounded by text ceiling | [RFC 8017 A.1.1][rsa], [X.690 §§8.1.3, 8.3, 10.1][der] |
| `0x1206` | sm2-pub, compressed point | fixed 33 | [RFC 8998 §3.2.1][sm2], [SEC 1 §2.3.3][sec1], registry compressed representation |
| `0x120b` | mlkem-512-pub, encapsulation key | fixed 800 | [FIPS 203 Table 3][mlkem] |
| `0x120c` | mlkem-768-pub, encapsulation key | fixed 1184 | [FIPS 203 Table 3][mlkem] |
| `0x120d` | mlkem-1024-pub, encapsulation key | fixed 1568 | [FIPS 203 Table 3][mlkem] |
| `0x120e` | mlkem-768-x25519-pub, X-Wing public key | fixed 1216 | [X-Wing draft-11 §5][xwing] |
| `0x1210` | mldsa-44-pub, encoded public key | fixed 1312 | [FIPS 204 Table 2 / pkEncode][mldsa] |
| `0x1211` | mldsa-65-pub, encoded public key | fixed 1952 | [FIPS 204 Table 2 / pkEncode][mldsa] |
| `0x1212` | mldsa-87-pub, encoded public key | fixed 2592 | [FIPS 204 Table 2 / pkEncode][mldsa] |
| `0x130c` | bls12_381-g1-pub-share, Cryptid raw KeyData | fixed 96 | [Registration #345][shares-registration], [author reference implementation][shares] |
| `0x130d` | bls12_381-g2-pub-share, Cryptid raw KeyData | fixed 48 | [Registration #345][shares-registration], [author reference implementation][shares] |

The share codes use the author's reference `KeyData` representation: scheme G1
has a compressed G2 public point, and scheme G2 has a compressed G1 public point.
The registry descriptions alone do not define this framing. These rows explicitly
select that reference profile, rather than deriving size from the codec name.
Share identifiers, threshold and participant limits live in separate attributes
in Cryptid's container; Core neither parses that container nor validates threshold
semantics. No identifier or container bytes may be appended to the raw point.

Fixed formats enforce exact size. SEC 1 compressed point forms also require a
`02` or `03` leading octet. Other point/packed formats receive a size check,
not full point or coefficient decoding. RSA requires exactly one DER SEQUENCE
of two positive, minimally encoded INTEGERs, with definite minimal lengths,
no trailing bytes and no extra members. No modulus bit-size, exponent policy,
primality, field reduction or cryptographic suitability is assessed.

The text ceiling is **3544 ASCII characters including `z`**:
`1 + ceil((2592 + 2) * log(256) / log(58))`. The maximum fixed representation
is ML-DSA-87; encoding its prefix and 2592 `ff` octets attains this ceiling.
RSA has no protocol-wide fixed maximum; Core applies the same local resource
ceiling to its variable DER representation (at most 2592 material bytes with
this two-byte prefix). The document ceiling remains 262144 bytes, alongside
the shared decoder work budget. A single supported largest key fits both.
Text above the ceiling is unsupported before conversion; an in-range known
format with wrong material size or structure is invalid. All failures have no
model. Limits and structural checks apply identically to Strict, Development
and Testing; development acceptance does not imply protocol compliance.

[Base58btc][base58] leading `1` characters preserve zero octets; they are not
silently dropped. A leading zero byte cannot be a supported key prefix.
[Unsigned varints][varint] must terminate within nine bytes and use minimal
encoding. Prefix scanning never shifts attacker-controlled large integers:
canonical unknown codes are unsupported; truncated, oversized and overlong
encodings are invalid. Recognized private prefixes remain invalid, including
private shares. These checks do not detect secrets mislabeled as public bytes.

[sec1]: https://www.secg.org/sec1-v2.pdf
[sec2]: https://www.secg.org/sec2-v2.pdf
[bls]: https://docs.rs/bls12_381/0.8.0/bls12_381/notes/serialization/index.html
[bls-pair]: https://github.com/multiformats/multicodec/pull/185
[rfc7748]: https://www.rfc-editor.org/rfc/rfc7748.html
[rfc8032]: https://www.rfc-editor.org/rfc/rfc8032.html
[sr25519]: https://docs.rs/schnorrkel/0.11.5/src/schnorrkel/keys.rs.html
[rsa]: https://www.rfc-editor.org/rfc/rfc8017.html#appendix-A.1.1
[der]: https://www.itu.int/rec/T-REC-X.690-202102-I/en
[sm2]: https://www.rfc-editor.org/rfc/rfc8998.html#section-3.2.1
[mlkem]: https://nvlpubs.nist.gov/nistpubs/FIPS/NIST.FIPS.203.pdf
[mldsa]: https://nvlpubs.nist.gov/nistpubs/FIPS/NIST.FIPS.204.pdf
[xwing]: https://datatracker.ietf.org/doc/html/draft-connolly-cfrg-xwing-kem-11
[shares-registration]: https://github.com/multiformats/multicodec/pull/345
[shares]: https://github.com/cryptidtech/multi-key/blob/85bdef2178a53795cb047911e22ebf858b6c28f0/src/views/bls12381.rs
[base58]: https://datatracker.ietf.org/doc/html/draft-msporny-base58-03
[varint]: https://github.com/multiformats/unsigned-varint/blob/master/README.md

## Text files

```php
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Wire\ParseContext;
use Alianet\WellKnown\Wire\TextParser;

$context = new ParseContext(new DateTimeImmutable('@0'), 'RFC 9116', 1);
$result = (new TextParser(Standard::Security))->parse($bytes, $context);
$contacts = $result->value()?->values('Contact');
// Untrusted strings for display as text; parsing does not authorize links.
```

Select the standard explicitly. The parser accepts absent MIME or text/plain
(UTF-8 or US-ASCII declaration). AT Protocol does not require MIME matching.
Text must be UTF-8 without a BOM or embedded control characters other than
tabs. The v1 byte ceiling applies before splitting. Each physical line counts
towards `maxElements`, including comments, blank lines and armor. Large
publisher outputs can exceed these consumer limits, particularly Tor files.

`TextDocument::bytes()` returns the exact input. `entries()` returns ordered
`TextEntry` objects with one-based line numbers, kind, original field name
where applicable and logical value. Blank lines and armor remain in the bytes.
`values()` returns effective known fields, excluding extensions and ignored
duplicates. List items have kind `Item`. Never follow links or expand templates
on the strength of a parse result.

A syntactically valid security.txt `Contact` is **not permission to render an
active link**. This receiver accepts absolute URI syntax beyond the publisher's
contact subset, including schemes that an application must never activate and
HTTPS URIs containing userinfo. The consuming application owns its scheme
allowlist, userinfo rejection and contextual output escaping. Prefer escaped
plain text until that policy succeeds. Do not fetch a contact, create an HTML
link or launch a handler solely because the document parsed. These duties apply
in Strict, Development and Testing. See the [security.txt consumer boundary](standards/security.txt.md#wire-consumption).

| Standard | Wire profile |
| --- | --- |
| [Security](https://www.rfc-editor.org/rfc/rfc9116.html#section-4), [Probing](https://www.rfc-editor.org/rfc/rfc9511.html#section-2.2) | LF or CRLF including the last line. Case-insensitive fields, ordered contacts, one Expires, at most one Preferred-Languages. Preserve comments, repeated URIs, probing descriptions and unknown fields. `hasOpenPgpEnvelope` detects framing only. |
| [MtaSts](https://www.rfc-editor.org/rfc/rfc8461.html#section-3.2) | LF or CRLF, optional final terminator. Case-sensitive STSv1. Keep all mx values, use the first singleton and retain ignored records and extensions. |
| [Trust](https://journallist.net/reference-document-for-trust-txt-specifications) | CR, LF or CRLF. Split at the first equals sign. Preserve comments and unknown declarations. This profile rejects repeated controlledby or datatrainingallowed. |
| [Csvm](https://www.w3.org/TR/tabular-data-model/#default-locations-and-site-wide-location-configuration), [ReputeTemplate](https://www.rfc-editor.org/rfc/rfc7072.html#section-3.2) | Ordered RFC 6570 templates including duplicates and unknown variables. Repute requires CRLF separators and a literal scheme. |
| [IcDomains](https://docs.internetcomputer.org/guides/frontends/custom-domains/), [Funding](https://fundingjson.org/#wellknown) | One multi-label ASCII domain or HTTP(S) URL per line. Keep repetitions. |
| [Atproto](https://atproto.com/specs/handle#https-well-known-method) | One did:plc or hostname-level did:web with surrounding ASCII spaces, tabs or line endings tolerated. |
| [TorRelayRsa and TorRelayEd25519](https://spec.torproject.org/proposals/326-tor-relay-well-known-uri-rfc8615.html) | Preserve # comments. Reject duplicate identifiers, comparing RSA hex without regard to case. Require unpadded canonical Base64 for public keys. |

Where unspecified above, accept LF or CRLF and an optional final terminator.
List formats have no field-extension mechanism. URI checks are lexical. Preferred-Languages and localized OAuth resource
metadata use [RFC 5646](https://www.rfc-editor.org/rfc/rfc5646.html#section-2.1)
syntax, including private use and grandfathered tags. Repeated variants and
extension singletons are rejected. No language registry lookup is performed. Expiry accepts fractional seconds without rounding and excludes
leap seconds. Evaluate freshness, canonical matching and trust separately.
The optional second constructor argument defaults to `ValidationProfile::Strict`.
Development and testing allow HTTP preview canonical paths and localhost
did:web identifiers. These exceptions grant no network access.

## Opaque files

Use `Alianet\WellKnown\Wire\OpaqueFile::retain($bytes, $limits)` for vendor
proofs, OpenID Federation JWTs, both Apple Pay association paths and dnt-policy.txt. It returns null
over the byte limit. Otherwise `bytes()` yields the unchanged input, including
any line endings or binary data. No fields are interpreted, signatures checked,
ownership established or policy commitments inferred. These files stay outside
the parser contract.

### Identity decoder work ceiling

Each parse of OpenID, OAuth server/resource metadata, JWKS or DID Web shares
one base58 work budget across all nested extensions: 1,000,000 units. Each
base58 digit costs one unit, and each block of at most three digits costs
one unit per existing 13-bit limb updated. Cost is reserved before conversion.
The ceiling is unchanged from the byte-wise decoder; units now measure the
actual block conversion work. The largest supported value fits in one budget
(at most 946,080 units); two such values exhaust it. Conversion remains
quadratic, bounded across the document. Intermediates are at most
`58^3 * 8192 - 1 = 1,598,357,503`, within signed 32-bit integers.

Exhaustion stops further base58 decoding and profile assessment, returns
`limit_exceeded` with `decoder_work_limit`, and never returns a model.
The lightweight recursive secret scan continues, so detected private material
still produces diagnostics. Limit exhaustion takes precedence over invalid
or unsupported results, regardless of secret order. Budgets reset on every
parse. These security limits apply equally in all validation profiles.
PEM detection uses a case-insensitive search for `PRIVATE KEY-----`, including
in decoded member names and string values throughout nested extensions,
consistent with `JsonObjectFile`'s publication checks. JSON escapes do not bypass
this scan. The existing private and symmetric JWK checks remain in force.
This heuristic is not a guarantee that arbitrary data contains no secrets;
opaque or disguised secret material may remain undetected. Diagnostics include
fixed codes and source locations, never input names or values.

For bounded diagnostic measurements (not acceptance timing assertions), run
from the package directory with dependencies installed:

```sh
timeout 20s php -d pcre.jit=0 tools/benchmark-wire-cpu.php
timeout 20s php -d pcre.jit=1 tools/benchmark-wire-cpu.php
```

The benchmark uses synthetic documents up to 256 KiB and prints PHP version,
PCRE JIT setting, memory ceiling, integer width, OS, input sizes and outcomes.
The timeout must wrap each process. Measurements depend on hardware and load;
regression tests assert work budgets and outcomes instead of milliseconds.

### DID URL identifier roles

The DidWeb reader follows [DID Core 1.0 Recommendation (19 July 2022),
§§3.1–3.2 and 5.3–5.4](https://www.w3.org/TR/2022/REC-did-core-20220719/)
and [did:web, pinned revision ea423c1](https://github.com/w3c-ccg/did-method-web/blob/ea423c114e6f2537498ee6f94e8d794c64f60c18/index.html).
Verification method identifiers and relationship references must be absolute
DID URLs, including methods other than `web`. RFC 3986 path, query and fragment
syntax is checked; malformed percent escapes, whitespace and empty fragments
are rejected. An absent fragment and an empty query are allowed. Empty fragments
and percent-encoded control bytes are rejected by the Core safety profile.
Service identifiers retain the distinct absolute URI rule (for example HTTPS or
URN); they are not restricted to the DID scheme.

DID Core describes relative DID URL resolution, but did:web's Key Material and
Document Handling section requires absolute DID URLs inside the document.
Core therefore rejects all relative method identifiers, relationship references
and service identifiers, including `#key`, paths and query-only references.
There is no tolerant mode. Strict, Development and Testing enforce the same
structural rules; transport exceptions do not affect them. Earlier acceptance
of fragment-only references and non-DID method identifiers was a reader defect.
Accepted strings are preserved exactly, without resolution, normalization or
network access. Unknown extension values are retained without semantic DID URL
validation; this is a bounded reader profile, not full document conformance.

The publisher already requires absolute local method IDs with nonempty simple
fragments and exact references to declared methods. That deliberately narrower
publication profile remains unchanged. DID Core 1.1 Candidate Recommendation
Draft (16 December 2026) is not adopted by this profile.

### DID definition uniqueness

Following [DID Core 1.0 §5.4](https://www.w3.org/TR/2022/REC-did-core-20220719/#services),
repeated service IDs are errors even when the entries contain identical data.
Method IDs must be unique within each `verificationMethod` or relationship
collection. Duplicate references within one relationship are also rejected;
sharing a reference across different relationships is allowed.

DID Core §§5.2.2–5.3 permits embedding and referencing methods and associates
usage with each explicit relationship. Core allows an identical definition to
appear in different collections, including multiple relationships, provided all
properties agree. Different definitions with the same ID are rejected across
`verificationMethod` and all five supported relationship collections. This
conflict check is a Core safety policy, not a blanket specification prohibition
on repeated embedded definitions. Identical means equal decoded JSON kinds and
values, ignoring object member order and source locations; array order and
number lexemes remain significant, including in extension data. This does not
perform JSON-LD expansion or compare cryptographic key equivalence.

IDs are compared as exact decoded strings, without case folding, percent
decoding or URI normalization. Relative IDs remain invalid under the N2 profile.
Service and method IDs have separate indexes. These checks apply equally in
Strict, Development and Testing. Collisions produce `Invalid`, `duplicate_field`
and no model; diagnostics contain no identifier values. Accepted models retain
their original representation. No identifiers are dereferenced.


### did:web authorities and local profiles

The document `id` requires a DNS authority in every profile. IPv4, IPv6,
ambiguous numeric host spellings and encoded IP authorities are rejected.
Only `%3A` (case insensitive) is decoded in the authority, once, as the port
separator; percent-encoded hostnames are outside this reader profile.
Ports must be decimal 1–65535 without leading zeros. Root and path DIDs
retain their exact original strings, including host and escape case.

Strict reuses the publisher's syntactic production hostname policy: a dotted
DNS name outside `alt`, `arpa`, `example`, `internal`, `invalid`, `local`,
`localhost`, `onion` and `test`. Development and Testing also accept `localhost`,
Docker service names and those local suffixes, with optional encoded ports.
These are environmental exceptions, not production compliance. Custom ports
on public DNS names are allowed in Strict by the did:web method; AT Protocol
has a separate, narrower rule allowing ports only on localhost in local profiles.

This offline check does not verify DNS, domain control, certificates, TLS,
or the requested identifier against a fetched document. Generic `Origin`
continues to accept HTTP, IP literals and ports for other standards. Generic
DID controllers and DID URL references retain their separate syntax contracts;
these authority and path policies apply to the did:web document `id`.

### did:web path segments

Literal colons delimit nonempty path segments. Each segment accepts DID Core
`idchar` (ASCII letters, digits, `.`, `_`, `-`, or a complete `%HH` escape).
For structural inspection only, Core decodes each segment exactly once. It
rejects decoded `.` and `..`, slash, backslash, query/fragment delimiters,
ASCII controls/DEL, and any remaining percent sign. Thus `%2F`, `%5C`, mixed
encoded dots and all `%25` double-encoding forms are rejected regardless of
escape case. Development and Testing retain these structural rules.
Encoded unreserved characters, UTF-8 bytes, spaces and colon within a segment
remain accepted; original spelling and escapes are preserved in the model.
No recursive decoding or URL normalization takes place.

Following the [did:web resolution algorithm](https://w3c-ccg.github.io/did-method-web/#read-resolve),
`did:web:example.org%3A8443:user:alice` maps to
`https://example.org:8443/user/alice/did.json`; the root DID maps to
`/.well-known/did.json`. Path escapes stay encoded in the URL; only the
port separator is decoded during URL construction. Core does not construct
or fetch that URL. Rejecting ambiguous segments is a Core safety restriction,
not a claim that the method specification explicitly enumerates these bans.

Client resolver follow-up: validate before constructing a URL, preserve segment
boundaries and escapes without repeated decoding, enforce HTTPS/TLS and exact
resolved-document ID matching, apply SSRF/address policy to DNS results and
every redirect, and bound redirects, time and response size. Local parsing
acceptance grants no network permission. DNS rebinding protection and transport
validation belong to the resolver, independently of the parser profile.

### WebAuthn and GPC receiver interpretation

WebAuthn consumption requires an `origins` array of strings. Empty arrays and
arrays with only skipped strings remain parsed; non-string elements invalidate
the document. An entry failing the existing absolute URI lexical profile emits
`skipped_origin` as a warning without invalidating adjacent entries. Raw entries
remain in `value()`. Parsed does not mean authorized: this offline profile does
not implement the WHATWG URL parser, effective-domain/registrable-label checks,
label quotas, caller-origin comparison, RP ID authorization or network retrieval.
HTTP, URL paths and local hosts do not themselves invalidate this receiver tree.
Publication retains its separate strict origin policy and shared URL validation.

GPC consumption exposes `$result->gpc()`: `support` is `true`, `false`, or `null`
(unknown), while `lastUpdate` is a validated original string or `null` (unknown).
Missing or invalid members produce independent `unknown_gpc_support` and
`unknown_gpc_date` warnings. Consumers must read this assessment rather than
interpreting raw `lastUpdate` as validated. `value()` preserves the original
members, including wrong types and extensions. Invalid JSON, duplicate members,
non-object roots and resource limits still prevent a model.

The date profile accepts Gregorian full dates and RFC 3339 date-times with
seconds 00–59, explicit offsets, case-insensitive T/Z and arbitrary fractional
precision within the input budget. It does not normalize time zones or roll
invalid calendar dates forward. Leap seconds and year 0000 remain outside this
existing calendar profile and yield an unknown date warning. These receiver
rules are identical in Strict, Development and Testing and do not relax authoring.

### Diagnostic codes and missing fields

`Diagnostic::message` identifies missing Core schema members and text fields
using a finite map of constant messages (for example `Missing required member:
origins.` or `Missing required field: contact.`). It never interpolates a name
or value from the input. Unrecognized helper names use the generic missing-field
message. Alternatives and semantic requirements have fixed descriptions: Apple
service alternatives, a link in `linkset`, or a supported schema link in `links`.
Empty list formats report `Expected at least one entry.` rather than inventing
a field name. Missing JSON members retain the containing object's line; missing
text fields retain line 1 because no source field exists. JWKS skipped-key
warnings retain the known missing member and original object line. Their
severity and the assessed-view semantics are unchanged.

Read `diagnostics` explicitly when presenting these Core messages. The more
restrictive `safeDiagnostics()` logging view still derives messages solely from
codes and omits field details: public `Diagnostic` constructors can contain
caller-supplied text. Do not log arbitrary diagnostic objects as a substitute.
Codes, rather than message wording, are the stable machine-readable identifiers.

The following inventory records the built-in Wire v1 emission paths. Warning
codes do not by themselves invalidate a model. JWKS may downgrade per-key
missing, invalid or unsupported diagnostics to warnings when skipping a key;
global secret checks and resource limits remain fatal.

| Code | Emission path and trigger |
| --- | --- |
| `unassessed_service` | JsonProfile: structurally valid Terraform service outside login.v1. |
| `unassessed_grant` | JsonProfile: unassessed Terraform login grant. |
| `skipped_origin` | JsonProfile: WebAuthn string outside the URI lexical profile. |
| `unknown_gpc_date` | JsonProfile: absent or invalid GPC lastUpdate. |
| `unknown_gpc_support` | JsonProfile: absent or invalid GPC gpc. |
| `invalid_utf8` | JsonReader or TextReader: invalid UTF-8. |
| `unexpected_bom` | JsonReader or TextReader: leading BOM. |
| `invalid_json` | JsonReader: invalid JSON syntax. |
| `duplicate_member` | JsonReader: repeated decoded object member. |
| `invalid_text` | TextReader: separators, final line ending or control characters. |
| `invalid_shape` | JsonProfile: unexpected kind/structure; TextReader: malformed OpenPGP envelope. |
| `missing_field` | JsonProfile and its DID/metadata/NodeInfo/JWK helpers, or TextReader: absent required field/entry. |
| `invalid_field` | JSON profile rules or TextReader: invalid member, field or list entry. |
| `duplicate_field` | DID/Agent Card uniqueness rules or TextReader singleton/identifier duplication. |
| `unsupported_version` | All parser entry points: Wire version; JSON/text profile rules: unsupported protocol version. |
| `unsupported_extension` | JsonProfile: unsupported Digital Asset Links target namespace. |
| `unsupported_representation` | Parser entry points: unsupported standard or media type/charset. |
| `unsupported_key_type` | JwkProfile: unassessed key type, curve, algorithm or multikey format. |
| `private_key` | JwkProfile: private parameters, multikey prefix or PEM marker. |
| `symmetric_key` | JwkProfile: symmetric JWK type or material. |
| `decoder_work_limit` | JwkProfile → JsonProfile: shared base58 conversion work ceiling. |
| `input_bytes_limit` | All parser entry points: entire input exceeds maxBytes. |
| `depth_limit` | JsonReader: container nesting exceeds maxDepth. |
| `element_limit` | JsonReader: total object members and array entries exceeds maxElements; root excluded. |
| `line_count_limit` | TextReader: physical lines exceed maxElements; final terminator adds no extra line. |
| `line_bytes_limit` | Reserved API case; no built-in emitter in Wire v1. |

There is **no independent line-length limit**. One text line may occupy the
entire `maxBytes` allowance; adding a byte emits `input_bytes_limit`, not
`line_bytes_limit`. The reserved enum case is retained to avoid breaking callers
that reference it or enumerate cases. Its presence does not promise enforcement
of a separate ceiling. No new limit is introduced. Text line counts, JSON element
counts and whole-input bytes remain separate diagnostics, even though text and
JSON share the `maxElements` configuration property. All limits apply equally in
Strict, Development and Testing. Boundaries are inclusive: the ceiling is
accepted by that budget, and the next unit emits its active limit code; other
syntax or profile rules may independently reject the representation.

### Internal profile organization

Application, discovery and policy assessments delegate to internal profile families;
`JsonProfile` retains result and diagnostic ordering. Shared Android, certificate
fingerprint and NIP-05 patterns use the same grammar for authoring and consumption.
The shared service-reference policy used by Terraform and the ORD consumer does
not replace ORD's distinct publication URL policy. These helpers are internal.
`SensitiveParameter` hides annotated arguments in PHP exception traces; it does
not sanitize logging, stored values or explicitly exported data.

## Consumer checklist

Keep transport, header assessment, parsing and authorization as distinct results.
A parsed document can contain warnings and unassessed data. In particular,
take JWKS candidates from `jwkSet()->keys()` instead of raw `keys` and GPC
decisions from `gpc()` instead of raw members. A generic success flag cannot replace
those assessments. Callers must still apply their own trust and usage policy.

Header consumers implementing their own comparison must honor each rule's
`comparison`, including custom rules; splitting values correctly is separate
from checking alternatives or complete token containment. Check syntax,
presence and ambiguity before calling `matchesValues()`.
Handle nullable context metadata and additive diagnostic codes without assuming
that a human-readable message is a stable identifier. Test integrations with
mixed supported/future keys, incomplete keys, empty assessed sets and custom
header rules. These are integration requirements, not claims
that a separately distributed client already implements them.
