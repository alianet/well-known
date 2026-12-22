# Open Resource Discovery (ORD)

Path `/.well-known/open-resource-discovery`. **Core level L2**. Disabled by default.

[ORD 1.18.0](https://github.com/open-resource-discovery/specification/blob/v1.18.0/docs/spec-v1/index.md#ord-configuration-endpoint) lets clients find ORD documents and choose how to access them. Publish only public, tenant-independent metadata. Host the referenced documents separately and verify their permissions before enabling discovery.

```json
{
  "endpoints": {
    "open-resource-discovery": {
      "enabled": false,
      "mode": "static",
      "openResourceDiscoveryV1": {
        "documents": [
          {"url": "/ord/apis.json", "accessStrategies": [{"type": "open"}]}
        ]
      }
    }
  }
}
```

Replace the example URL and set `enabled` to true. GET returns 200 with UTF-8 JSON, `application/json; charset=utf-8` and `Cache-Control: no-store`. HEAD omits the body. Other methods return 405.

## Configuration rules

Core requires at least one document. The version is the key `openResourceDiscoveryV1`. Each document requires a URL and at least one access strategy. A leading slash uses the provider origin by default. An optional top-level `baseUrl` such as `https://example.com/api` overrides that base. Omit the trailing slash. Paths like `../apis.json` are document-relative. Core preserves the references without fetching them.

Use HTTP(S) URLs or paths without user information, queries, fragments or network-path references. Prefer HTTPS. The [configuration schema](https://github.com/open-resource-discovery/specification/blob/v1.18.0/spec/v1/Configuration.schema.yaml) requires a dotted host in an explicit base URL. Development and testing also accept local names and IPv6 there.

Use `open`, `basic-auth`, a specification ID such as `example.org:auth:v1`, or `custom` with a specification ID in `customType` and an optional public `customDescription`. Never include credentials. Optional `perspective` accepts `system-type`, `system-version`, `system-instance` or `system-independent`. Check the corresponding metadata in the referenced document.

This publisher accepts a subset of ORD. It excludes selectors, schema hints, deprecated flags and control characters. The 256 KiB limit includes the final LF. The host handles authentication and error responses. Core does not implement document endpoints or verify provider compliance.
