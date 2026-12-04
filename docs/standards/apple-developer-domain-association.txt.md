# Apple developer domain association

`apple-developer-domain-association.txt` is a historical Sign in with Apple
vendor suffix. Core catalogs it at L0. Apple’s current web setup instructions
state that registering domains and subdomains requires no file upload.
The [Apple account help](https://developer.apple.com/help/account/capabilities/configure-sign-in-with-apple-for-the-web)
and [environment guide](https://developer.apple.com/documentation/signinwithapple/configuring-your-environment-for-sign-in-with-apple)
are unversioned and were reviewed on 2026-12-01. The environment guide refers
to domain verification generally and specifies HTTPS for return URLs.
The [IANA registry](https://www.iana.org/assignments/well-known-uris/)
has no entry for this suffix. No public versioned specification or errata
for this file were located.

| Level | Requirement or finding | Scope |
| --- | --- | --- |
| Apple setup | Configure a Services ID associated with a Sign in with Apple-enabled primary app and register the website domains and return URLs. | Apple Developer account configuration. |
| Apple setup | Current domain and subdomain registration requires no verification file upload. | Core exposes catalog metadata only. |
| Historical | Earlier setup used `https://<registered-domain>/.well-known/apple-developer-domain-association.txt` and an Apple-issued file. | Historical URI for identification. Current Apple guidance leaves the file's HTTP method, parameters, status, MIME type, redirects, CORS, caching, TLS deployment and payload format unspecified. [SendGrid integration instructions](https://www.twilio.com/docs/sendgrid/ui/account-and-settings/configuring-sign-in-with-apple) |
| MUST (Core policy) | Catalog metadata must not enable static, dynamic, redirect or external publication. | Core regression tests cover rejection of endpoint configuration and absence of static and dynamic publication for strict and development origins. |
| SHOULD (deployment guidance) | Keep a legacy verification artifact byte-for-byte if an existing deployment explicitly requires it. Use only the artifact supplied for that domain. | Externally managed. Never publish a Sign in with Apple private key or client secret at this URI. |
| MAY | Discover the historical suffix through Core's registry or CLI `describe`. | Catalog only, with no IANA status. |

Omit this suffix from endpoint configuration. CLI templates and schemas
derive from publishable definitions, so they omit it as well. If a
deployment has an explicit legacy requirement, manage the file at the
web server and confirm the requirements for that deployment with Apple.

Consumers that previously supplied this suffix as a custom registry entry
must remove that entry when using the bundled registry. The registry rejects
duplicate suffixes.

The Apple Pay merchant association files and the Associated Domains
document have separate filenames and workflows.
