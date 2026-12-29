# Terraform remote service discovery

Path `/.well-known/terraform.json`. **Core level L2**. Disabled by default.

[Terraform discovery](https://developer.hashicorp.com/terraform/internals/remote-service-discovery) maps versioned service IDs to base URLs. Terraform resolves relative URLs against the final discovery URL after redirects. Only advertise trusted endpoints. Terraform may send credentials to them. The [login protocol](https://developer.hashicorp.com/terraform/internals/login-protocol) uses a public client ID and OAuth endpoint URLs. Never put secrets in this file.

```json
{
  "endpoints": {
    "terraform.json": {
      "enabled": false,
      "mode": "static",
      "services": {
        "modules.v1": "../modules/v1/",
        "providers.v1": "https://registry.example.com/v1/",
        "login.v1": {
          "client": "terraform-cli",
          "authz": "/oauth/authorize",
          "token": "/oauth/token",
          "ports": [10000, 10010]
        }
      }
    }
  }
}
```

Replace the examples and set `enabled` to true. Core publishes the contents of `services` directly as a JSON object. An empty map advertises no services. The supported ID format is a lowercase ASCII letter followed by letters, digits or hyphens, then `.v` and a positive decimal major version without leading zeros. Only `login.v1` accepts an object.

For login, supply `client`, `authz` and `token`. Omit `grant_types` for the default or set it to `["authz_code"]`. Optional `ports` gives two inclusive, ascending TCP port bounds from 1 through 65535. Equal bounds select one port. Prefer at least ten ports starting at 10000. No OAuth server, token handling or registry API is included.

Strict publication requires a qualified DNS host over HTTPS, preferably on port 443. Service URLs may use HTTPS or relative references. Core preserves spelling and rejects user information and fragments. Development and testing also allow HTTP and local origins for testing only. Check DNS, TLS and service ownership separately.

GET returns 200 with `application/json` and `Cache-Control: no-store`. HEAD omits the body and other methods return 405. The 256 KiB limit includes the final LF.

## Wire reading scope

The reader validates the discovery map structure and references for all service
families using the ID syntax above. Future versions (including `modules.v2`)
and unknown families are preserved with `unassessed_service` warnings. This is
not an implementation of Module Registry v1/v2, Provider Registry, or any other
service API. Only `login.v1` receives login-specific structural checks; other
service values must be URL strings, including future login versions.

For `login.v1`, absent `grant_types` means `["authz_code"]`. Both `authz` and
`token` are required for that grant, including when mixed with future grants.
An explicit array without `authz_code` (including an empty array) requires
neither endpoint. Unknown grants are retained with `unassessed_grant` warnings;
no grant flow is implemented or declared usable. Present endpoints are always
validated, as are client, port range, transport profile and credential guards.
Malformed grant arrays invalidate the document and return no model.

Publication intentionally remains narrower: it authors only the default or
explicit authorization code grant and rejects other grant lists. This prevents
advertising an unimplemented login configuration as validated publication.
Publication and reading share the service-map ID, reference and known login
structure rules within that authoring scope. Reading is lossless and does not
turn unknown protocols into supported protocols. Strict, Development and Testing
change transport policy only. Wire profileVersion remains independent of service
versions. Neither discovery nor login metadata validation verifies the remote
service, performs OAuth, follows redirects or sends credentials.
