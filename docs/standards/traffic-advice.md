# Traffic advice for prefetch proxies

Path `/.well-known/traffic-advice`. **Core level L2**. Disabled by default.

[Traffic Advice](https://buettner.github.io/private-prefetch-proxy/traffic-advice.html) is a provisional proposal dated 12 May 2022. This example asks prefetch proxies to send half their traffic and asks a specific agent to stop. Agents decide whether to comply. Serve the UTF-8 array directly with `application/trafficadvice+json` and no redirect.

```json
{
  "endpoints": {
    "traffic-advice": {
      "enabled": false,
      "mode": "static",
      "entries": [
        {"user_agent": "prefetch-proxy", "fraction": 0.5},
        {"user_agent": "ExampleProxy", "disallow": true}
      ]
    }
  }
}
```

Replace the example selectors and set `enabled` to true. Core publishes only the `entries` array, in order. Each entry requires a case-sensitive `user_agent` string. Agents prefer their brand over `prefetch-proxy` and finally `*`. A brand entry with no other fields restores the defaults of `disallow` false and `fraction` 1. A numeric fraction from 0 to 1 inclusive specifies the share to allow.

Sections 6–7 describe a tolerant reader. Core requires a nonempty list, nonblank selectors without control characters and known fields only. It rejects duplicate selectors because only the first would apply. Omit `fraction` when `disallow` is true because the agent would ignore it. The 256 KiB limit includes the final LF.

Use HTTPS. Strict mode also accepts HTTP on loopback IPs and localhost names, assuming local resolution. Development and testing allow other HTTP origins with a warning. A proxy may still reject them.

GET returns 200 with `Cache-Control: public, max-age=1800`. HEAD omits the body. Other methods return 405. Agents may apply their own freshness bounds. Check the deployed MIME type and cache policy before relying on changes.
