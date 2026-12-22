# Internet Computer custom domains

Path `/.well-known/ic-domains`. **Core level L2**. Disabled by default.

[ICP Custom domains, steps 2 and 3](https://docs.internetcomputer.org/guides/frontends/custom-domains/) describe a public ownership file with one custom domain per line. Replace the examples with domains you control. Serve the file at the canister origin, which can differ from the listed domains. Verify the deployed file before registering. DNS setup, deployment, registration and TLS provisioning are separate steps.

```json
{
  "endpoints": {
    "ic-domains": {
      "enabled": false,
      "mode": "static",
      "domains": [
        "app.example.com",
        "www.example.com"
      ]
    }
  }
}
```

Set `enabled` to true to publish. Supply a non-empty list of multi-label ASCII DNS names without a trailing dot. Use Punycode A-labels for internationalized names. Core checks hostname syntax only. It rejects duplicates ignoring case, IP addresses, URLs, paths, ports, whitespace and embedded line breaks. It preserves order and lowercases each name.

The guide does not specify IDN encoding, duplicate handling, MIME type or a final newline. Core uses the same rules in all profiles, accepts HTTP and HTTPS origins and writes LF after every name. The 256 KiB limit includes these separators. GET and HEAD use `text/plain; charset=utf-8` and `Cache-Control: no-store`. Other methods return 405.
