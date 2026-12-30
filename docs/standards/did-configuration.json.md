# DID Configuration

Path `/.well-known/did-configuration.json`. A domain publishes signed credentials linking its origin to one or more decentralized identifiers.

The example signature is fictional. Replace the entire credential with a signed credential for your exact origin before enabling publication. Keep private keys offline. Core checks structure and dates only. Verify signatures independently and rotate credentials before expiry.

```json
{
  "endpoints": {
    "did-configuration.json": {
      "enabled": false,
      "@context": "https://identity.foundation/.well-known/did-configuration/v1",
      "linked_dids": [
        {
          "@context": [
            "https://www.w3.org/2018/credentials/v1",
            "https://identity.foundation/.well-known/did-configuration/v1"
          ],
          "type": [
            "VerifiableCredential",
            "DomainLinkageCredential"
          ],
          "issuer": "did:example:alice",
          "issuanceDate": "2025-01-01T00:00:00Z",
          "expirationDate": "2099-01-01T00:00:00Z",
          "credentialSubject": {
            "id": "did:example:alice",
            "origin": "https://example.com"
          },
          "proof": {
            "type": "Ed25519Signature2020",
            "created": "2025-01-01T00:00:00Z",
            "verificationMethod": "did:example:alice#key-1",
            "proofPurpose": "assertionMethod",
            "proofValue": "zExampleOnly"
          }
        }
      ]
    }
  }
}
```

[DIF 1.0.0](https://identity.foundation/well-known-did-configuration/resources/did-configuration/v1.0.0/) and the [full text](https://identity.foundation/well-known-did-configuration/resources/did-configuration/) specify HTTPS GET and JSON. Core serves `application/json` with `no-store`, supports HEAD and rejects other methods with 405. A dynamic endpoint returns 503 without a body from the moment the first credential expires, including when it is rebuilt after that time. Other endpoints stay available. Static deployments must configure equivalent headers and regenerate before expiration. Development and testing allow HTTP with warnings.

Supply only the v1 context and a non-empty ordered `linked_dids` array. Within each credential, put `https://www.w3.org/2018/credentials/v1` first and include the DIF context shown above. Additional distinct context URIs such as `https://w3id.org/security/suites/jws-2020/v1` are allowed. Core does not fetch contexts or accept inline context objects. Include both `VerifiableCredential` and `DomainLinkageCredential` in any order. Additional types are allowed. Core preserves list order in objects and leaves JWTs intact. See [VC Data Model 1.1 §§4.1 and 4.3](https://www.w3.org/TR/vc-data-model-1.1/#contexts).

The 256 KiB profile requires a DID string issuer equal to the subject, RFC 3339 dates and a single assertion proof with proofValue or detached jws. Extra fields are rejected. The validity interval includes issuance and excludes expiration. Validation reports `expired` after that time and `invalid_validity` for a future or reversed interval. The [offline reader](../wire.md#did-configuration-validity-and-binding) leaves the current time to the caller.

Alternatively supply a compact JWT string in the same list. Keep the original token intact. Use only `alg` and `kid` in the header, matching `iss` and `sub`, and the same credential without proof in `vc`. Optional integer `nbf` and `exp` must match the credential timestamps. Supported algorithm names cover EdDSA, Ed25519, Ed448, ES256K and ES/RS/PS with 256, 384 or 512. The library does not sign, resolve DIDs, expand JSON-LD or establish control. A verifier must resolve the DID and verify the signature against assertionMethod.
