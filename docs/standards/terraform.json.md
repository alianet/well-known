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
