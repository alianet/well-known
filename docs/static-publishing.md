# Static publishing

Build a plan from an explicitly enabled document configuration and a trusted
origin from deployment configuration. See [publication origin and validation
profiles](validation-profiles.md). Assign each origin its own public root
and dedicated private state directory. Both paths must already exist and be
absolute and canonical, with no symlink components. The state directory must
be outside the public root and inaccessible through web server aliases.

```php
use Alianet\WellKnown\Document\Configuration;
use Alianet\WellKnown\StaticPublishing\FilesystemGenerator;
use Alianet\WellKnown\StaticPublishing\PublicationPlan;

$plan = PublicationPlan::fromConfiguration(
    Configuration::fromArray($documentSettings),
    $trustedOrigin,
);
$generator = new FilesystemGenerator($publicRoot, $privateStateDirectory);
$changes = $generator->dryRun($plan);
```

The plan maps paths relative to the public root to rendered bytes and media
types. The web server uses these media types when serving the files. In
particular, the extensionless Apple association file requires
`application/json`. The [document profiles](documents.md) describe the source
specifications and their scope. For strict MTA-STS publication, supply the mail domain’s [HTTPS policy host](standards/mta-sts.txt.md#publication-origins) on effective port 443.
Serve [security.txt](standards/security.txt.md) with
`Content-Type: text/plain; charset=utf-8`. If it includes a Canonical field,
one entry must match the configured public URI exactly. Configure the required [API catalog Link header](standards/api-catalog.md#static-hosting)
when serving a static API catalog.

| Method | Behavior |
| --- | --- |
| `dryRun($plan)`, `diff($plan)` | Read-only preview with path, change kind, recorded/current/desired SHA-256 values, and no document body in the diff. Preview is an unlocked snapshot. |
| `check($plan)` | Returns true when the diff is empty. Invalid or unsafe state can throw `PublicationFailed`. |
| `generate($plan)` | Creates, restores or updates desired files. Existing unowned files are conflicts even when their bytes match. |
| `clean($plan)` | Removes unchanged owned files absent from the plan and forgets stale entries whose files are already missing. An empty plan cleans all eligible owned files for the origin. |

Generate and clean preflight their respective changes before applying any
document mutation. Both return their applied changes in path order and use a
persistent advisory lock in the state directory. Keep the lock file and use
the same state directory across all generator processes for the public root.
The manifest records ownership and SHA-256 hashes, bound to the canonical
public root and origin. Store it with application-controlled permissions.
Files edited outside the generator become conflicts. ACME, PKI and other
unmanaged files are preserved.

Each document and manifest update is atomic on a supported local filesystem.
The generator rechecks directories and file hashes before mutations. The
deployment must prevent concurrent changes to the directory tree by untrusted
writers. PHP path-based operations leave a race window against external
writers that ignore the lock.

The filesystem implementation supports Linux, Windows and macOS on compatible local filesystems. It requires advisory file locking, hard links and atomic file replacement. Publication roots and private state directories must use absolute, canonical paths and satisfy the filesystem safety checks.

Arbitrary network filesystems and unsupported Windows reparse types are outside
the supported filesystem scope.

If an operation fails after applying changes, `PublicationFailed::$applied`
reports the changes already applied. The manifest is checkpointed after each
change. Compare the reported paths and hashes with the manifest and files
before retrying. A file written during a failed checkpoint may require manual
reconciliation. A failed operation can also leave the lock file or the
`.well-known` directory. A process or machine crash can interrupt a checkpoint
or leave a temporary file. The batch is not a filesystem transaction.

Redirects, HTTP configuration and deployment verification are outside the
static publishing API. Configure TLS, headers and origin routing in the
serving environment.
