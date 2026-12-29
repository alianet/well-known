# Supported publication profiles in Core 0.2.0

Core has 39 document profiles, four standalone routes, 14 HTTP services,
nine external services and one historical catalog entry. All consumer levels
remain C0. Each guide explains the supported operations and their limits.

The [coverage report](capabilities.md#iana-coverage) counts 58 of 108 IANA
suffixes as handled. It includes external services. Both `matrix` and
`tor-relay` have two profiles under a single registration. The default
[registry](registry.md) also contains six vendor and convention entries.

## Profile matrix

This snapshot lists each resource in `ResourceCatalog::all()`. External services
run outside Core. The historical Apple entry has no publication mode.

Publication modes describe how Core serves a resource. Applications remain
responsible for protocol checks beyond each guide’s documented scope.

- `appspecific` checks file names and publication constraints. Chrome DevTools
  integrations must validate the workspace root and UUID.
- `mud` checks the JSON object and file constraints. Applications must validate
  the MUD YANG model.
- `privacy-sandbox-attestations.json` checks metadata, policy and platform
  structure. Applications must validate individual API declarations.

| Resource and guide | Level | Handling | Publication modes | Specification baseline |
| --- | --- | --- | --- | --- |
| [`acme-challenge`](standards/acme-challenge.md) | L3 | Service | Dynamic, Redirect | RFC 8555 §§8.1, 8.3 |
| [`agent-card.json`](standards/agent-card.json.md) | L2 | Document | Static, Dynamic | A2A v1.0.1 §§4.4, 8.2, 14.3 |
| [`api-catalog`](standards/api-catalog.md) | L2 | Document | Static, Dynamic | RFC 9727 §§2–4 and RFC 9264 §4.2 |
| [`apple-app-site-association`](standards/apple-app-site-association.md) | L2 | Document | Static, Dynamic | Apple Associated Domains living docs and TN3155 |
| [`apple-developer-domain-association.txt`](standards/apple-developer-domain-association.txt.md) | L0 | Catalog only | — | Apple Sign in with Apple account help, living |
| [`apple-developer-merchantid-domain-association`](standards/apple-developer-merchantid-domain-association.md) | L1 | Proof | Static, Dynamic | Apple Web Merchant Registration living docs |
| [`apple-developer-merchantid-domain-association.txt`](standards/apple-developer-merchantid-domain-association.txt.md) | L1 | Proof | Static, Dynamic | Apple TN3103 living docs |
| [`appspecific`](standards/appspecific.md) | L3 | Service | Dynamic, Redirect | Application-specific purposes, 2021-05-25, Usage 1–5 |
| [`ashrae`](standards/ashrae.md) | L0 | External service | — | ANSI/ASHRAE 135-2012 Addendum am (2016), W.2 |
| [`assetlinks.json`](standards/assetlinks.json.md) | L2 | Document | Static, Dynamic | Google DAL and Android App Links living docs |
| [`atproto-did`](standards/atproto-did.md) | L2 | Document | Static, Dynamic | AT Protocol Handle and DID living specs |
| [`brski`](standards/brski.md) | L3 | Service | Dynamic, Redirect | RFC 8995 §5 and BRSKI-PRM draft 23 §7 |
| [`caldav`](standards/caldav.md) | L3 | Route | Redirect | RFC 6764 §§3, 5–7 |
| [`carddav`](standards/carddav.md) | L3 | Route | Redirect | RFC 6764 §§4–7 |
| [`change-password`](standards/change-password.md) | L3 | Route | Redirect | W3C WD 2024-06-03 §2 |
| [`cmp`](standards/cmp.md) | L3 | Service | Dynamic, Redirect | RFC 9811 §3 |
| [`coap`](standards/coap.md) | L0 | External service | — | RFC 8323 §§4, 8.3–8.4 |
| [`coap-eap`](standards/coap-eap.md) | L0 | External service | — | RFC 9820 §§3.2, 4, 9.3–9.6 |
| [`csvm`](standards/csvm.md) | L2 | Document | Static, Dynamic | W3C CSVW Model §5.3 |
| [`cyclic-trigger`](standards/cyclic-trigger.md) | L3 | Service | Dynamic | SmartStandards 2026-06-23 |
| [`did.json`](standards/did.json.md) | L2 | Document | Static, Dynamic | did:web living method and DID Core 1.0 |
| [`dnt-policy.txt`](standards/dnt-policy.txt.md) | L1 | Proof | Static, Dynamic | EFF DNT Policy 1.0 and listed drafts |
| [`dots`](standards/dots.md) | L0 | External service | — | RFC 9132 §§4.2, 4.4–4.7, 10.2–10.4 |
| [`edhoc`](standards/edhoc.md) | L0 | External service | — | RFC 9528 §§3.9, 10.7–10.10, A.2 |
| [`est`](standards/est.md) | L3 | Service | Dynamic, Redirect | RFC 7030 §§3–4, RFC 8951 and RFC 9908 |
| [`funding-manifest-urls`](standards/funding-manifest-urls.md) | L2 | Document | Static, Dynamic | Funding Manifest v1.1.0 discovery |
| [`genid`](standards/genid.md) | L3 | Service | Dynamic, Redirect | RDF 1.1 Concepts §3.5 |
| [`gpc.json`](standards/gpc.json.md) | L2 | Document | Static, Dynamic | W3C WD 2026-09-24 |
| [`hoba`](standards/hoba.md) | L3 | Service | Dynamic, Redirect | RFC 7486 §6 |
| [`http-opportunistic`](standards/http-opportunistic.md) | L2 | Document | Static, Dynamic | RFC 8164 §2.3 (Historic) |
| [`ic-domains`](standards/ic-domains.md) | L2 | Document | Static, Dynamic | ICP Custom domains, steps 2–3 |
| [`idp-proxy`](standards/idp-proxy.md) | L3 | Service | Dynamic, Redirect | RFC 8827 §7.5 |
| [`jwks.json`](standards/jwks.json.md) | L2 | Document | Static, Dynamic | RFC 7517 §§4–5 and algorithm-specific JWA; path is local |
| [`looking-glass`](standards/looking-glass.md) | L3 | Service | Dynamic, Redirect | RFC 8522 §2 |
| [`masque`](standards/masque.md) | L0 | External service | — | RFC 9298, RFC 9484 and RFC 9931 |
| [`matrix/client`](standards/matrix-client.md) | L2 | Document | Static, Dynamic | Matrix v1.19 Client-Server discovery |
| [`matrix/server`](standards/matrix-server.md) | L2 | Document | Static, Dynamic | Matrix v1.19 Server-Server delegation |
| [`mercure`](standards/mercure.md) | L0 | External service | — | Mercure draft-08 §§3, 5, 9.1 |
| [`microsoft-identity-association.json`](standards/microsoft-identity-association.json.md) | L2 | Document | Static, Dynamic | Microsoft Entra publisher-domain living docs |
| [`mta-sts.txt`](standards/mta-sts.txt.md) | L2 | Document | Static, Dynamic | RFC 8461 §§3, 5 |
| [`mud`](standards/mud.md) | L2 | Document | Static, Dynamic | IANA mud (obsoleted 2021-12-28) |
| [`ni`](standards/ni.md) | L3 | Service | Dynamic, Redirect | RFC 6920 §§3–4 |
| [`nodeinfo`](standards/nodeinfo.md) | L2 | Document | Static, Dynamic | NodeInfo protocol 2.1 discovery |
| [`nostr.json`](standards/nostr.json.md) | L2 | Document | Static, Dynamic | NIP-05 living specification |
| [`oauth-authorization-server`](standards/oauth-authorization-server.md) | L2 | Document | Static, Dynamic | RFC 8414 §§2–3 and applicable registered metadata |
| [`oauth-protected-resource`](standards/oauth-protected-resource.md) | L2 | Document | Static, Dynamic | RFC 9728 §§2–5 |
| [`ohttp-gateway`](standards/ohttp-gateway.md) | L3 | Service | Dynamic, Redirect | RFC 9540 §§5–6, RFC 9458 |
| [`open-resource-discovery`](standards/open-resource-discovery.md) | L2 | Document | Static, Dynamic | Open Resource Discovery 1.18.0 |
| [`openid-configuration`](standards/openid-configuration.md) | L2 | Document | Static, Dynamic | OIDC Discovery 1.0 errata set 2 §§3–4 |
| [`pki-validation`](standards/pki-validation.md) | L3 | Service | Dynamic, Redirect | CA/B Forum TLS BR 2.3.2 §3.2.2.4.18 |
| [`privacy-sandbox-attestations.json`](standards/privacy-sandbox-attestations.json.md) | L2 | Document | Static, Dynamic | Privacy Sandbox attestation (archived 2026-04-04) |
| [`probing.txt`](standards/probing.txt.md) | L2 | Document | Static, Dynamic | RFC 9511 §2.2 |
| [`rd`](standards/rd.md) | L0 | External service | — | RFC 9176 §§4, 5, 5.1, 9.6 |
| [`related-website-set.json`](standards/related-website-set.json.md) | L2 | Document | Static, Dynamic | Related Website Sets (archived 2025-11-24) |
| [`repute-template`](standards/repute-template.md) | L2 | Document | Static, Dynamic | RFC 7072 §§3.2–3.3 |
| [`security.txt`](standards/security.txt.md) | L2 | Document | Static, Dynamic | RFC 9116 §§2–3 |
| [`stun-key`](standards/stun-key.md) | L3 | Service | Dynamic | RFC 7635 §4.1.1 |
| [`tdmrep.json`](standards/tdmrep.json.md) | L2 | Document | Static, Dynamic | TDMRep v3 Final CG Report 2024-05-10 §6.1 |
| [`terraform.json`](standards/terraform.json.md) | L2 | Document | Static, Dynamic | Terraform v1.17.x Remote Service Discovery and Login |
| [`thread`](standards/thread.md) | L0 | External service | — | Thread Group 1.4.1 (registration only) |
| [`tor-relay/ed25519-master-pubkey.txt`](standards/tor-relay.md) | L2 | Document | Static, Dynamic | Tor proposal 326, ed25519-master-pubkey.txt |
| [`tor-relay/rsa-fingerprint.txt`](standards/tor-relay.md) | L2 | Document | Static, Dynamic | Tor proposal 326, rsa-fingerprint.txt |
| [`tpcd/grace-period.json`](standards/tpcd.md) | L2 | Document | Static, Dynamic | TPCD grace period (2026-01-22) |
| [`traffic-advice`](standards/traffic-advice.md) | L2 | Document | Static, Dynamic | Traffic Advice draft, 12 May 2022 |
| [`trust.txt`](standards/trust.txt.md) | L2 | Document | Static, Dynamic | JournalList trust.txt 1.5 |
| [`webauthn`](standards/webauthn.md) | L2 | Document | Static, Dynamic | WebAuthn L3 Rec 2026-08-25 §5.11; L4 draft tracked |
| [`webfinger`](standards/webfinger.md) | L3 | Route | Dynamic | RFC 7033 §§4–5, 9 |

## Deployment responsibilities

All endpoints start disabled. Use [strict validation](validation-profiles.md)
for production and [assess publication](publication-assessment.md) against the
intended origin and mode. Static hosts must apply the supplied response headers
and keep private state outside the public root. HTTP adapters supply trusted
origins, preserve raw paths and queries, and emit the returned responses.
Applications own authorization, credentials and protocol state.

Core performs no remote discovery. Local checks, including digest comparisons,
cannot establish ownership or vendor acceptance. Apple Pay support remains
limited to the documented local hex proof profile.

See [HTTP integration](http.md), [static publication](static-publishing.md)
and the [security policy](../SECURITY.md).
