# Security Policy

## Supported Versions

Security updates are provided for the latest patch release of the supported version series.

| Version | Supported |
| ------- | --------- |
| 0.3.x   | Yes       |
| 0.2.x   | Yes       |
| 0.1.x   | Yes       |

Users are encouraged to keep their installations up to date.

During the pre-1.0 development phase, security fixes may introduce changes to validation rules or compatibility requirements. Such changes will be documented in the changelog.

No long-term support (LTS) releases or guaranteed support periods are currently offered.

## Reporting a Vulnerability

If you discover a security vulnerability, please report it privately by email:

**[m.kaczanowski@alianet.pl](mailto:m.kaczanowski@alianet.pl)**

Please include:

- A description of the vulnerability.
- The affected package version or commit.
- Steps to reproduce the issue.
- Potential security impact.
- Relevant environment and configuration details.

Use synthetic data whenever possible. Do not include passwords, credentials, private keys or personal information.

Please do not disclose security vulnerabilities through public GitHub issues before they have been assessed.

Reports will be reviewed as soon as reasonably possible. No formal response-time SLA is provided.

## Security Boundaries

Alianet Well-Known is an offline, framework-independent library for validating, rendering and publishing well-known URI resources.

The library does not provide:

- Remote resource inspection or network discovery.
- Cryptographic signature or identity verification.
- Domain ownership verification.
- TLS or DNS security assurance.
- Third-party service or vendor acceptance guarantees.

All managed endpoints are disabled by default.

Static publication requires trusted, cooperative filesystem roots and ancestors. Protection against hostile concurrent filesystem writers is outside the supported security model.

Private publication state must be stored outside the public document root, with appropriate filesystem access restrictions.

Applications and framework integrations are responsible for trusted origin resolution, HTTP response handling and secure deployment configuration.

## Supply Chain Security

Core has no third-party runtime library dependencies. GitHub Actions dependencies
are pinned to specific commit revisions. Releases are checked through automated
CI, dependency advisory checks and distribution validation. Artifact signing and
attestations are not currently provided.

## Additional Information

- [Supported publication profiles](docs/release-scope-0.3.0.md)
- [Static publication and filesystem security](docs/static-publishing.md)
- [HTTP responsibilities](docs/http.md)
- [Validation profiles](docs/validation-profiles.md)
- [Material provenance and registry integrity](docs/provenance.md)
- [Changelog](CHANGELOG.md)