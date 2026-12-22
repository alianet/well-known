# EFF Do Not Track policy

Publishing this file commits the domain to the [EFF Do Not Track policy](https://www.eff.org/dnt-policy). Confirm compliance before enabling it.

Path `/.well-known/dnt-policy.txt`. **Core level L1**. Static and dynamic publication is opt-in.

Supply the [original EFF 1.0 file](https://raw.githubusercontent.com/EFForg/dnt-policy/master/dnt-policy-1.0.txt) as the **value** of `content`. Preserve spaces, LF line endings and the example domain. A filename or URL will fail validation. Core checks SHA-256 against the [EFF list](https://github.com/EFForg/dnt-policy/blob/master/dnt-policies.json) and rejects unlisted edits, unknown versions and private keys. It accepts the original 1.0 file (10,551 bytes), its three listed variants (CRLF, no final newline or no trailing spaces), and the historical preliminary, 0.1 and 0.2 files. Each match is exact. Use the original 1.0 file for new deployments. The local input limit is 64 KiB.

Serve over HTTPS with `text/plain`. Development and testing allow HTTP previews with a warning and apply the same byte checks. Leave the endpoint disabled until ready.

```json
{
  "endpoints": {
    "dnt-policy.txt": {
      "enabled": false,
      "mode": "static",
      "content": ""
    }
  }
}
```

Load the reviewed local copy without trimming or converting it.

```php
$fields = ['content' => file_get_contents('dnt-policy-1.0.txt')];
$document = \Alianet\WellKnown\Document\Standard::DntPolicy->provide($fields);
$endpoint = \Alianet\WellKnown\Http\Endpoint::discovery($document, 'https://example.com');
```

For [static publication](../static-publishing.md), set the same content in the endpoint configuration and enable it. Dynamic GET returns the original bytes, HEAD returns headers only and other methods receive 405.

The [implementation guide, §12](https://github.com/EFForg/dnt-guide) recommends the latest policy. The original 1.0 SHA-256 is `a7368d30d95931c08ae2b7d92a0f69b5044edefc9794ee13d7d02c0bf8626be1`. Operators remain responsible for actual tracking practices, notice and public reaffirmation at least every 12 months (requirements 1–5).
