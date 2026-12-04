# A2A Agent Card

Advertise an Agent-to-Agent service’s interfaces, capabilities and basic skills. Clients can use the card to locate a compatible JSON-RPC interface.

Path `/.well-known/agent-card.json`. **Core level L2**. Static and dynamic publication is opt-in.

## Quick start

Keep the sample disabled in shared configuration. Replace its illustrative values before enabling a real deployment.

```json
{
  "endpoints": {
    "agent-card.json": {
      "enabled": false,
      "mode": "static",
      "name": "Echo service",
      "description": "Echoes text input.",
      "version": "1.0.0",
      "supportedInterfaces": [
        {
          "url": "https://agent.example.com/rpc",
          "protocolBinding": "JSONRPC",
          "protocolVersion": "1.0"
        }
      ],
      "defaultInputModes": [
        "text/plain"
      ],
      "defaultOutputModes": [
        "text/plain"
      ],
      "skills": [
        {
          "id": "echo",
          "name": "Echo",
          "description": "Echoes supplied text.",
          "tags": [
            "echo"
          ]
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

$standard = Standard::AgentCard;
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

Set `name`, `description`, `version`, `supportedInterfaces`, `defaultInputModes`, `defaultOutputModes` and `skills`. This profile advertises A2A 1.0 JSON-RPC interfaces.

## Development and testing

Use `http://localhost:8085` with the `development` or `testing` profile for local preview. Pass the same profile to each Core API in the workflow. See [publication profiles](../validation-profiles.md) for origin rules and diagnostics.

## Example document

Served as `application/json`.

```json
{"name":"Echo service","description":"Echoes text input.","version":"1.0.0","supportedInterfaces":[{"url":"https://agent.example.com/rpc","protocolBinding":"JSONRPC","protocolVersion":"1.0"}],"capabilities":{},"defaultInputModes":["text/plain"],"defaultOutputModes":["text/plain"],"skills":[{"id":"echo","name":"Echo","description":"Echoes supplied text.","tags":["echo"]}]}
```

## Specification and coverage

The public discovery resource is registered as permanent by IANA on
2025-08-01. This profile was checked on 2026-12-01 against the A2A Project's
stable specification v1.0.1 (changelog dated 2026-05-26). The patch release
updates HTTP binding guidance, transcoding errors and task statuses. The
card declares protocol version `1.0` in each interface under §3.6.
[IANA registry](https://www.iana.org/assignments/well-known-uris/)
[A2A specification v1.0.1](https://a2a-protocol.org/v1.0.1/specification/)
[v1.0.1 release notes](https://github.com/a2aproject/A2A/releases/tag/v1.0.1)

## Requirements and coverage

| Level | Specification requirement | Publication profile |
| --- | --- | --- |
| MUST, §§4.4.1, 5.5, 14.3 | Return an AgentCard JSON object with the required fields in the JSON field naming convention. | Both publishers use the same renderer. The required `capabilities` member is emitted as an empty JSON object. Tested by `DiscoveryTest`. |
| MUST, §§4.4.6, 8.3 | Declare the actual transport and URL of each interface. HTTP-based interfaces require absolute HTTPS URLs in production. | Core validates HTTPS URL syntax and accepts A2A 1.0 JSON-RPC interfaces in the supplied order. The operator verifies service reachability and accuracy. |
| Required fields, §§4.4.1, 4.4.5 | Default modes are media types. Skill IDs identify skills uniquely and skills carry names, descriptions and tags. | Tests cover concrete and parameterized media types, invalid modes and duplicate IDs. Core checks syntax using RFC 6838 names and RFC 9110 parameter syntax. It does not look up registrations. |
| SHOULD / MAY, §8.3 | List supported interfaces in preference order. Multiple transports can share a URL. | The operator supplies preference order. This profile supports one binding type. |
| SHOULD, §14.3 | Use HTTPS and keep sensitive material out of public cards. | HTTPS origin configuration, exact host routing, rejection of URL user info, a closed field set, and rejection of private-key markers. The operator must review free text and interface URLs for credentials and private details. |
| SHOULD / MAY, §8.6 | Provide appropriate freshness and an ETag. Last-Modified is optional. | Core sends `Cache-Control: no-store` in HTTP mode. Freshness, validators and conditional responses can be configured at the serving layer. |
| MAY, §8.4 | Sign cards using JWS over the canonicalized payload. | The structured profile serves unsigned cards. Signing, verification and canonicalization are outside scope. |

## Publication

L2 supports structured static and dynamic publication, disabled by default.
An external resource can be managed by the deployment without a library route.
Serve the card directly at `https://<agent-server-host>/.well-known/agent-card.json`
over HTTPS. The discovery request needs no query parameters or A2A operation
headers. Core serves GET with status 200 and `application/json`, supports
HEAD, and returns 405 for unsupported methods. Core matches the configured
origin and exact path. It adds neither a redirect nor CORS headers. Configure
TLS, the static server MIME type, and any deployment-specific cache or browser
access policy in the serving layer.

The profile covers the public card only. Optional provider and icon metadata,
skill overrides and examples, interface tenants, other bindings and protocol
versions, authentication declarations, extensions, extended cards, and agent
operations are outside its configuration schema.

## Configuration example

Core and CLI accept the fields in the [quick start](#quick-start). Replace example values with the
public details of a real service before enabling this configuration.

The required data keys are exactly those shown below `mode`. Lists must be
non-empty. Interfaces and skills accept the keys shown in the example, and
Core supplies `capabilities`. The CLI `ai` profile generates a disabled
starter entry. In Symfony, put the document keys under
`well_known.endpoints.agent-card.json.fields`, set the matching
`well_known.origin`, and select `mode: dynamic` for HTTP routing.

## Related standards

[`api-catalog`](api-catalog.md).
