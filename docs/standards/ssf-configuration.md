# Shared Signals Framework transmitter metadata

Path `/.well-known/ssf-configuration`. Receivers use this JSON document to discover a transmitter and its stream management endpoints.

[OpenID SSF 1.0 §7](https://openid.net/specs/openid-sharedsignals-framework-1_0.html#section-7)
requires GET and a 200 application/json response. HEAD returns headers only.
For an issuer of `https://example.com/team/`, serve `/.well-known/ssf-configuration/team`
dynamically. Keep the trailing slash in the issuer value. Static generation supports root issuers only.

```json
{
  "endpoints": {
    "ssf-configuration": {
      "enabled": false,
      "issuer": "https://example.com",
      "spec_version": "1_0",
      "jwks_uri": "https://example.com/keys",
      "delivery_methods_supported": ["urn:ietf:rfc:8935"]
    }
  }
}
```

Replace the sample values before enabling. The required issuer must match the publication
origin and the SET issuer exactly. Set `spec_version` to `1_0` for the final profile.
For an Implementer's Draft, use its numbered label, such as `1_0-ID1` or `1_0-ID2`.
Receivers assume `1_0-ID1` when the field is absent. Core preserves omission and
validates the same metadata fields for all SSF 1.0 labels. Supply `jwks_uri` when signing JWTs.

The recommended delivery list supports push (RFC 8935) and poll (RFC 8936).
This profile rejects other methods and custom authoring fields. Optional HTTPS URLs
include `configuration_endpoint`, `status_endpoint`, `add_subject_endpoint`,
`remove_subject_endpoint` and `verification_endpoint`. For authorization schemes
use objects such as `{"spec_urn":"urn:ietf:rfc:6749"}` in `authorization_schemes`.
Use `critical_subject_members` for member names and `default_subjects` for ALL or NONE.
Empty lists are omitted.

Development and testing allow HTTP issuers with warnings. Endpoint URLs still require HTTPS.
Core limits documents to 256 KiB. It does not serve the RISC alias, fetch keys, verify SETs,
manage streams or check the transmitter's signing policy.
