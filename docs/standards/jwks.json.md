# Public JSON Web Key Set

Publish a set of public verification keys at a conventional URL. OAuth and OpenID Connect clients can use an advertised JWK Set URL to retrieve keys for signature verification.

Path `/.well-known/jwks.json`. **Core level L2**. Static and dynamic publication is opt-in.

## Quick start

Keep the sample disabled in shared configuration. Replace its illustrative values before enabling a real deployment.

```json
{
  "endpoints": {
    "jwks.json": {
      "enabled": false,
      "mode": "static",
      "keys": [
        {
          "kty": "OKP",
          "crv": "Ed25519",
          "x": "11qYAYKxCrfVS_7TyWQHOg7hcvPapiMlrwIaaPcHURo",
          "kid": "example-public-key"
        }
      ]
    }
  }
}
```

Pass the document fields without `enabled` or `mode` as `$fields` in the PHP example. For static files, pass the whole configuration array to the [static publication API](../static-publishing.md).

```php
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Endpoint;

$standard = Standard::Jwks;
$origin = 'https://example.com';
$profile = ValidationProfile::Strict;
$document = $standard->provide($fields);
$validation = $standard->validate($document, profile: $profile);
if (!$validation->isValid()) {
    throw new InvalidArgumentException($validation->issues[0]->message);
}
$rendered = $standard->render($document, profile: $profile);
$path = $standard->publicationPath($document, $origin, $profile);
$endpoint = Endpoint::discovery($document, $origin, $profile);
```

### Fields

Core requires at least one public key in `keys` when authoring a set in any
validation profile. [RFC 7517 §§5–5.1](https://www.rfc-editor.org/rfc/rfc7517#section-5)
requires an array without specifying a minimum length. Wire can read
`{"keys":[]}` and returns zero candidates.

RSA uses `n` and `e`, EC uses `crv`, `x` and `y`, and OKP uses `crv` and `x`. Each object requires `kty` and can supply `kid`, `use` and `alg`.

## Development and testing

Use `http://localhost:8085` with the `development` or `testing` profile for local preview. Pass the same profile to each Core API in the workflow. See [publication profiles](../validation-profiles.md) for origin rules and diagnostics.

## Example document

Served as `application/jwk-set+json`.

```json
{"keys":[{"kty":"OKP","crv":"Ed25519","x":"11qYAYKxCrfVS_7TyWQHOg7hcvPapiMlrwIaaPcHURo","kid":"example-public-key"}]}
```

## Specification and implementation

[RFC 7517 §§4–5 and 9](https://www.rfc-editor.org/rfc/rfc7517.html) defines JWKs, sets and their security considerations. [RFC 7518 §6](https://www.rfc-editor.org/rfc/rfc7518.html#section-6) and [RFC 8037 §2](https://www.rfc-editor.org/rfc/rfc8037.html#section-2) describe key parameters. `jwks.json` is a local publication convention. Advertise the deployed URL in the issuer’s `jwks_uri` metadata.

Core checks public parameter names, unpadded base64url and supported curves. It rejects symmetric keys, private members and unknown fields. Key strength, parameter lengths, curve membership, certificate chains and rotation are outside the profile. Use your actual public verification keys in production and keep all signing material private.

Serve `application/jwk-set+json` over HTTPS in strict mode. Core’s HTTP resolver serves GET and HEAD with wildcard CORS and `Cache-Control: no-store`. Configure appropriate headers on static hosting and verify that clients can fetch the advertised URL.

## Reading remote sets

The Wire consumer follows RFC 7517 §5's SHOULD for unsupported or incomplete
keys using a separate assessed view while preserving the original JSON tree.
Global recognition of private or symmetric material invalidates the entire set,
including skipped keys and extensions. Empty sets and sets with no assessed keys
are readable but supply no candidates. See [the Wire usage example](../wire.md#identity-and-public-keys).
These consumer rules do not relax publication validation or embedded DID keys.

## Related standards

[`openid-configuration`](openid-configuration.md), [`oauth-authorization-server`](oauth-authorization-server.md).
