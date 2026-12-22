# Tor relay ownership proofs

Path `/.well-known/tor-relay/rsa-fingerprint.txt` for RSA. Path `/.well-known/tor-relay/ed25519-master-pubkey.txt` for Ed25519. **Core level L2**. Both files are disabled by default.

[Tor proposal 326](https://spec.torproject.org/proposals/326-tor-relay-well-known-uri-rfc8615.html) uses these files to link a domain to its relays. Replace the examples with public identifiers from relays you operate. Enable each file independently. Never list bridges, hashed bridge fingerprints, private keys or seeds. There is no endpoint at `/.well-known/tor-relay`.

```json
{
  "endpoints": {
    "tor-relay/rsa-fingerprint.txt": {
      "enabled": false,
      "mode": "static",
      "fingerprints": ["A234567890123456789012345678901234567ABC"]
    },
    "tor-relay/ed25519-master-pubkey.txt": {
      "enabled": false,
      "mode": "static",
      "publicKeys": ["yp0fwtp4aa/VMyZJGz8vN7Km3zYet1YBZwqZEk1CwHI"]
    }
  }
}
```

Supply one or more unique values per enabled file. Use only the 40 hexadecimal digits of each RSA SHA-1 fingerprint from `fingerprint`. Core compares them case-insensitively and writes uppercase. Copy public master keys from `fingerprint-ed25519` as canonical unpadded Base64 (32 bytes, 43 case-sensitive characters). Core preserves input order and appends LF to every value. The 1,000,000-byte limit includes separators. Optional comments are omitted.

Strict publication requires HTTPS. Configure a publicly trusted certificate and allow automated retrieval without a CAPTCHA. Development and testing allow local HTTP with a warning. GET and HEAD use `text/plain; charset=utf-8` and `Cache-Control: no-store`. Other methods return 405.

Validation checks the representation only. A 32-byte seed encoded like a public key or a bridge fingerprint cannot be distinguished by syntax. Verify the source and check the reverse link from relay contact information separately. Bridge and family ID files are outside this profile.
