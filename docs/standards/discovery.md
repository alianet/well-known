# Discovery and verification profiles

Use the document API for validation and rendering. Register an enabled document
in a static publication plan or bind it to a trusted HTTPS origin in the HTTP
resolver. The profiles cover public metadata and verification files. The
services advertised by these documents run independently.

```php
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Http\Endpoint;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResolver;

$origin = 'https://auth.example.test';
$metadata = Standard::OAuthServer->provide([
    'issuer' => $origin . '/tenant',
    'authorization_endpoint' => $origin . '/tenant/authorize',
    'token_endpoint' => $origin . '/tenant/token',
    'response_types_supported' => ['code'],
    'grant_types_supported' => ['authorization_code'],
    'code_challenge_methods_supported' => ['S256'],
]);
$resolver = new EndpointResolver([$origin => [Endpoint::discovery($metadata, $origin)]]);
$result = $resolver->resolve(new EndpointContext(
    $origin,
    'GET',
    '/.well-known/oauth-authorization-server/tenant',
));
```

For a static endpoint, put the same fields under
`endpoints[<suffix>]` in `Configuration::fromArray()` with `enabled => true`
and create a `PublicationPlan` for the expected origin. The plan reports the media
type for each file. Configure the web server to send it, including for files
without extensions. Keep the requested host and exact path and serve the
files directly over HTTPS. The file generator supports the registered document paths, including
`/.well-known/matrix/client` and `/.well-known/matrix/server`. Use the HTTP resolver when the identifier adds path segments.

## Implementation and requirements matrix

All listed paths are paths on the configured HTTPS host. A suffix in the table
stands for `/.well-known/<suffix>`. L0 denotes a catalog or analysis entry.
L1 publishes supplied proof bytes with format screening. L2 validates and renders
the documented subset. Both L1 and L2 support static files and HTTP unless
specified. HTTP uses GET and HEAD, returns 200 with the media type below,
or 405 with `Allow: GET, HEAD`, and does not redirect. Unconfigured paths
fall through. HTTP sends `Cache-Control: no-store` and uses wildcard CORS for
OAuth metadata, OIDC discovery and the public JWK Set. Static cache and CORS
headers are deployment configuration.

| Resource and source version | MUST or required behavior | SHOULD, MAY and profile limits |
| --- | --- | --- |
| **[OAuth authorization server](oauth-authorization-server.md)**, RFC 8414, June 2018 | **L2**, `application/json`, root-issuer static publication and root or path-issuer dynamic publication. Preserves exact issuer spelling. | Unsigned metadata with conditional endpoint requirements and JWT authentication diagnostics. See the dedicated reference for profile limits. |
| **[OAuth protected resource](oauth-protected-resource.md)**, RFC 9728, April 2025 | **L2**, `application/json`, root static and root or path-based dynamic publication. Preserves exact resource spelling. | Unsigned base metadata. See the dedicated reference for query-bearing identifiers, signed metadata and challenge limitations. |
| **[OpenID Connect Discovery](openid-configuration.md)**, 1.0 errata set 2, December 2023 | **L2**, `application/json`, root static and root or path-based dynamic publication. Preserves exact issuer spelling. | HTTPS origin in strict, HTTP previews with warnings, conditional token endpoint and documented unsigned metadata subset. |
| **[Public JWK Set](jwks.json.md)**, [RFC 7517 §§4–5, 9](https://www.rfc-editor.org/rfc/rfc7517.html), May 2015, [RFC 7518 §6](https://www.rfc-editor.org/rfc/rfc7518.html#section-6), [RFC 8037 §2](https://www.rfc-editor.org/rfc/rfc8037.html#section-2) | **L2**, `application/jwk-set+json`. A `keys` array of public RSA, EC or OKP keys. Rejects symmetric keys and known private members, including null-valued members. | `jwks.json` is a local publication convention. Advertise the actual HTTPS URL via `jwks_uri`. Supports `kid`, `use`, `alg`, and public key parameters with unpadded base64url and an allowlist of curves. Key strength, parameter lengths, curve membership, certificate chains and key rotation are outside the profile. |
| **[WebAuthn Related Origin Requests](webauthn.md)**, W3C Level 3 Recommendation, August 2026 | **L2**, `application/json`, static and dynamic at `/.well-known/webauthn`, disabled by default. | Strict requires HTTPS on effective port 443 at a public-style DNS name for the RP ID. Local previews relax only publication origin policy. Client and RP verification are outside the profile. |
| **[A2A Agent Card](agent-card.json.md)** | **L2**, `application/json`, static and dynamic, disabled by default. | Unsigned A2A 1.0 JSON-RPC profile over HTTPS with basic skills, unique skill IDs and validated media types. See the dedicated requirements and configuration reference. |
| **[API catalog](api-catalog.md)**, RFC 9727, June 2025 | **L2**, Appendix A.2 JSON Linkset with the RFC 9727 media-type profile. Dynamic GET and HEAD include the catalog Link header. | Static hosting supplies the Link header. Inline metadata, alternate formats, nested catalogs and content negotiation are outside this profile. |
| **[Digital Asset Links](assetlinks.json.md)** | **L2**, `application/json`, direct Android and web statements, static and dynamic. | Includes, relation extensions and remote verification are outside the profile. |
| **Funding manifest URLs**, [requirements and publication profile](funding-manifest-urls.md) | **L2**, static and dynamic, `text/plain`. Accepts one `url` or a non-empty `urls` list and preserves exact URL spelling, one per line. Strict requires HTTPS at the discovery origin. Development and testing accept HTTP with a warning. | Symfony delegates external mode to the operator. Manifest validation, client cross-reference checks and ownership verification occur outside Core. |
| **[did:web domain document](did.json.md)** | **L2**, `application/json`, static and dynamic at `/.well-known/did.json`, disabled by default. | Origin-bound domain DID with optional public JWK verification methods. Path DIDs, JSON-LD and live resolution are outside this profile. |
| **[security.txt](security.txt.md)**, RFC 9116, April 2022 | **L2**, static and dynamic unsigned UTF-8 text. Strict requires HTTPS. | Optional Canonical must include the exact publication URI. Development and testing accept HTTP with warnings. Signing and live verification are external. |
| **[MTA-STS](mta-sts.txt.md)**, RFC 8461 | **L2**, static and dynamic ASCII `text/plain` STSv1 policy. Strict requires HTTPS on effective port 443 at the policy host. | Local profiles allow preview. DNS TXT, TLS and sender enforcement are deployment checks. |
| **[WebFinger](webfinger.md)**, RFC 7033 | **L3**, `application/jrd+json`, dynamic GET/HEAD with a tenant-scoped provider. Strict discovery requires HTTPS. | Public JRD subset with exact URI relation filtering. Hosted redirects, private records, static publication and client behavior are outside the profile. |
| **[Matrix client discovery](matrix-client.md)** | **L2**, `application/json`, static and dynamic. Initial discovery uses HTTPS on port 443 at the Matrix server name hostname. | Optional identity server, dynamic CORS and OPTIONS. Additional keys and live validation are outside this profile. |
| **[Matrix server discovery](matrix-server.md)** | **L2**, `application/json`, static and dynamic. Initial discovery uses HTTPS on port 443 at a DNS name. | Exact `m.server` spelling, optional delegation port and IP literals. Federation and live validation are outside this profile. |
| **[Nostr NIP-05](nostr.json.md)** | **L2**, `application/json`, static and dynamic at `/.well-known/nostr.json`, disabled by default. | Both modes serve the full exact names map and optional relay hints. Client lookup and live profile verification are outside the profile. |
| **[NodeInfo](nodeinfo.md)**, protocol 2.1 | **L2**, `application/json`, static and dynamic. The discovery JRD emits the exact 2.1 relation and preserves configured schema URLs. | Schema payloads, older versions and client discovery behavior are outside the profile. |
| **[AT Protocol handle](atproto-did.md)** | **L2**, `text/plain`, exact `did:plc` or hostname-level `did:web` bytes via static or dynamic publication. | Production uses HTTPS port 443 at the handle domain. Local profiles allow preview. DNS and bidirectional DID resolution are outside this profile. |
| [**TDM reservation**](tdmrep.json.md) | **L2**, static and dynamic UTF-8 `application/json` on the content origin. | Ordered rules preserve path patterns and optional policy URLs. Agent matching, other declaration techniques and policy dereferencing are outside scope. |
| **[Apple Pay merchant registration API](apple-developer-merchantid-domain-association.md)**, [Apple Developer, Preparing merchant domains for verification](https://developer.apple.com/documentation/applepaywebmerchantregistrationapi/preparing-merchant-domains-for-verification), living documentation | **L1**, `text/plain`. Serve the issued file at `apple-developer-merchantid-domain-association` on the registered domain. Pass the original public file bytes as `content`. | The local profile accepts bounded printable hexadecimal proofs and preserves line endings. Authenticity and linkage to the integrator ID are checked by Apple. |
| **[Apple Pay merchant portal](apple-developer-merchantid-domain-association.txt.md)**, [Apple TN3103](https://developer.apple.com/documentation/technotes/tn3103-apple-pay-on-the-web-troubleshooting-guide), living technote | **L1**, `text/plain`. Serve the portal-issued file at `apple-developer-merchantid-domain-association.txt` on the registered domain. Uses the same byte-preserving `content` profile. | Apple documents a seven-day expiry from generation for this workflow. Use the proof issued for that specific host. |
| **Sign in with Apple**, [Apple Developer Account Help, living documentation](https://developer.apple.com/help/account/capabilities/configure-sign-in-with-apple-for-the-web/) | **L0 analysis only**. Current instructions register the domain in the Services ID configuration without an upload. | The legacy `apple-developer-domain-association.txt` has no publication profile. The existing [Universal Links profile](apple-app-site-association.md) is a separate workflow. |
| [**Microsoft Entra publisher domain**](microsoft-identity-association.json.md) | **L2**, static and dynamic UTF-8 `application/json`. Strict publication uses HTTPS on effective port 443 at a qualified public-style DNS name. | The ordered `associatedApplications` list preserves the exact application IDs. Live Entra verification checks the deployed publisher domain and application registration. |

OAuth identifiers use an HTTP(S) origin with no query, credentials or fragment.
Strict requires HTTPS. Path segments use ASCII unreserved characters. Dot
segments, empty interior segments and nested `.well-known` components are
rejected. Publication binds the endpoint by scheme, host and effective port.
The response preserves the original identifier, including any trailing slash.

OAuth authorization server metadata advertising `private_key_jwt` or
`client_secret_jwt` must include a nonempty
`token_endpoint_auth_signing_alg_values_supported` list. OpenID Connect
Discovery also accepts this field as optional. Both profiles reject `none`
in this list. Declare the signing algorithms enabled on the token endpoint.
[RFC 8414 §2](https://www.rfc-editor.org/rfc/rfc8414.html#section-2) and
[OpenID Connect Discovery 1.0 §3](https://openid.net/specs/openid-connect-discovery-1_0.html#ProviderMetadata)
recommend support for RS256.

Verification with a real vendor, control of the published domain, completeness
of the declared capabilities, and correctness of linked endpoints remain the
publisher's responsibility. The core library performs no network lookups.
