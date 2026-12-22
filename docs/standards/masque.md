# MASQUE proxy

Disabled by default. Use `Masque::paths()` in the Core HTTP namespace to
list the two default HTTPS paths for an external owner.

| Protocol | Template | Example suffix |
| --- | --- | --- |
| connect-udp | `/.well-known/masque/udp/{target_host}/{target_port}/` | `udp/example.org/443/` |
| connect-ip | `/.well-known/masque/ip/{target}/{ipproto}/` | `ip/%2A/%2A/` |

The bare prefix has no document, MIME type or Core route. Configure the
external service in the adapter. Core rejects document and handler settings.
Strict requires HTTPS. Development and testing accept HTTP with a transport
warning for local checks only.

[UDP §§2–3](https://www.rfc-editor.org/rfc/rfc9298.html#section-2)
requires a host and port 1–65535. [IP §§3–4](https://www.rfc-editor.org/rfc/rfc9484.html#section-3)
allows optional scope variables. Both slots must be populated in this
default path. Use a host or network prefix and protocol number 0–255.
Encode IPv6 colons as `%3A`, prefix slashes as `%2F` and either wildcard
as `%2A` per [erratum 8444](https://www.rfc-editor.org/eid8444/).

Path matching filters syntax for delegation only. It accepts a limited ASCII
host alphabet, at most 253 raw host bytes and canonical UDP port numbers.
The external server must validate addresses, DNS, prefix lengths, host bits
and protocol scope, authenticate clients, enforce destination policies
after resolution and limit traffic. Core never resolves or connects to a target.

HTTP/1.1 uses GET, Host, Connection Upgrade and the corresponding Upgrade
token. Wait for 101 before sending packets
([RFC 9931 §6](https://www.rfc-editor.org/rfc/rfc9931.html#section-6)).
HTTP/2 and HTTP/3 use extended CONNECT with the matching `:protocol`,
HTTPS scheme, authority and expanded path, followed by a successful 2xx.
The server owns HTTP Datagrams, capsules and all tunnel state.
