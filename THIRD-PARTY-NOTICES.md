# Third-party material

The MIT license in LICENSE applies to owner-controlled code and documentation.
It does not replace third-party terms or claim ownership of upstream material.

The offline IANA registry snapshot under `resources/iana/` includes upstream CSV
and XML and derived registry data. Source URLs and hashes are preserved in
`resources/iana/provenance.json`; upstream references and attribution remain
unchanged. The [IANA/IETF statement of 2021-11-10](https://www.iana.org/help/licensing-terms)
applies [CC0 1.0](https://creativecommons.org/publicdomain/zero/1.0/legalcode)
to their applicable rights in protocol registry data. This permits redistribution
of this snapshot and derived registry data. The redistribution finding was closed
on 2026-12-03; these data are not relicensed as Alianet-owned MIT material.
Linked documents, including RFCs, are outside that statement's scope. CC0's
limitations and disclaimers remain applicable.

Composer dependencies retain their own licenses and notices. Dependency vendor
trees are excluded from the package archive. Any distribution bundling dependencies
must retain the notices applicable to its exact dependency resolution.
Before release, verify licenses and required notices for the final dependency
graph and inspect the actual delivery archives for LICENSE, this notice,
registry provenance and consistent Composer metadata. Closing the IANA finding
does not replace those distribution checks.

## Material inventory

[Material provenance](docs/provenance.md) distinguishes original IANA bytes,
derived catalog facts, owner-controlled presentation, vendor reference metadata,
synthetic examples and fixtures. References to RFCs, Apple, Microsoft, AT Protocol
and other specifications do not bundle or relicense those works. No vendor-issued
signed proof, upstream SDK, image, formal grammar or third-party test corpus was
identified in the tracked Core material. Vendor names retain their owners' rights;
no endorsement is implied. Preserve this notice and the snapshot source records.

The material inventory was reviewed on 2026-12-03. Actual release archives and final dependency notices
remain separate distribution checks; a new bundled upstream artifact requires
its own rights review.
