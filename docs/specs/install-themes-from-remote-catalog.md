# Install themes from a remote catalog

## Status
Implemented

## Problem
Owners need to browse and install curated palettes without downloading individual files. Deployments need a way to control the catalog origin and reviewed content.

## Goals
- List palettes from a deployment-configured HTTPS catalog in Studio.
- Install the exact manifest selected by an owner using the existing theme installer.
- Keep the local file workflow available and protect existing published themes.

## Non-goals
- In-app source management, automatic updates, extension installation, and executable packages.

## Actors and permissions
Deployment operators configure the catalog and its digest. Owners browse it in Studio and install themes. Installation uses the existing CSRF protection.

## User and system flows
1. An operator publishes a JSON catalog and configures its HTTPS URL and SHA-256 digest.
2. The owner opens the remote catalog in Studio Settings. Studio shows available themes, installed themes, and identifier conflicts.
3. The owner selects a theme. The server checks the selected manifest's digest against the freshly fetched catalog, then installs it.

## Contracts
The document has the shape `{"formatVersion":1,"items":[...]}`, where each item is an [installation manifest](install-declarative-themes.md). The catalog accepts at most 50 unique IDs and 256 KiB of response data.

`GET /api/v1/admin/themes/remote` returns `{configured,items}`. Each item has theme metadata, the selected manifest SHA-256, and its installation state. `POST /api/v1/admin/themes/remote` accepts `{id,sha256}` and returns the installed theme.

## Data and invariants
Installation uses existing immutable theme identifiers and storage. Exact replay preserves the existing theme. Selection is pinned to a manifest digest, and the catalog response must match the operator's digest before its contents are used.

## Failure modes
The disabled catalog returns an empty list and refuses installation. Unavailable, invalid, or unverified catalogs return 502. Missing selections return 404. An outdated selection or an identifier conflict returns 409.

## Security and privacy
The server contacts one deployment-configured HTTPS URL. The network reader rejects redirects and non-public addresses and verifies TLS. The transfer uses the remaining time from a five-second budget after address resolution. The operating system controls DNS timeouts. The install request accepts an ID and digest. The outbound request carries standard HTTP headers.

## Acceptance criteria
- [x] An owner can browse available, installed, and conflicting themes and install an exact selection.
- [x] An install rejects changed or missing selections and preserves existing installations.
- [x] Unconfigured sources, authorization failures, unsafe origins, and invalid or changed catalog payloads are handled.
- [x] The catalog remains optional. Local palette installation, page editing, and public delivery continue working.

## Verification plan
The [transport tests](../../back/tests/Theme/Infrastructure/HttpsRemoteThemeCatalogSourceTest.php) cover address and response verification. The [HTTP tests](../../back/tests/Theme/Presentation/Http/RemoteThemesControllerTest.php) cover selection revalidation, authorization, and installation. The [Chromium catalog test](../../front/e2e/remote-theme-catalog.spec.ts) uses catalog API fixtures for configured behavior. The [production journey](../../front/e2e/critical-journey.spec.ts) exercises the disabled catalog against the server and installs a local palette to verify the existing flow.

## Rollout and migration
Set `CMS_THEME_CATALOG_URL` and `CMS_THEME_CATALOG_SHA256` on the application service. Both default to empty. To calculate the digest for the exact response file, run `shasum -a 256 themes.json` and use the hexadecimal value. Updating the catalog requires deploying the new digest. Installed themes remain available when the source is disabled.
