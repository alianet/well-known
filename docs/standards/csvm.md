# CSV metadata locations

Path `/.well-known/csvm`. **Core level L2**. Disabled by default.

[W3C CSVW Model §5.3](https://www.w3.org/TR/tabular-data-model/#default-locations-and-site-wide-location-configuration) lets CSV readers try metadata locations in order. The example lists the defaults readers use after a 4xx or 5xx response. A custom list replaces both defaults. Keep them at the end if you want them as fallbacks.

```json
{
  "endpoints": {
    "csvm": {
      "enabled": false,
      "mode": "static",
      "templates": [
        "{+url}-metadata.json",
        "csv-metadata.json"
      ]
    }
  }
}
```

Set `enabled` to true to publish. Supply at least one [RFC 6570](https://www.rfc-editor.org/rfc/rfc6570.html#section-2) template per list, one per item. The reader binds only `url` to the requested CSV URL without its fragment. Use `{+url}` to preserve reserved characters or `/csvm?file={url}` to encode the URL as a parameter. A literal relative location resolves against the CSV URL. Core checks syntax and preserves order and duplicates. It never expands templates, retrieves metadata or checks which tables it describes. Review destinations to avoid leaking CSV URLs. Keep credentials and keys out of public templates.

HTTP and HTTPS are supported in all profiles. Core serves up to 256 KiB as `text/plain; charset=utf-8` with LF between templates and no trailing separator. GET and HEAD use `Cache-Control: no-store`. Other methods return 405. These HTTP choices are local policy.
