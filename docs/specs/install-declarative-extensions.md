# Install declarative extensions from a remote catalog

## Status
Implemented

## Problem
Studio owners need a way to install curated extension bundles. Theme palettes already have a validated format and stable identifiers.

## Goals
- Browse and install declarative theme bundles from a deployment-configured catalog.
- Make the bundle's palettes available in Pages and show the installed bundle in Extensions.
- Preserve the existing execution boundary for container-registered extension code.

## Non-goals
- Downloading executable packages, running remote hooks, arbitrary dependencies, and automatic upgrades.

## Actors and permissions
Operators configure the HTTPS source and digest. Owners browse the catalog and install a selected manifest. Installations use the admin session and CSRF protection.

## User and system flows
1. An operator configures a pinned catalog document.
2. The owner opens the catalog in Studio Extensions and chooses a theme bundle.
3. The server verifies the selection and installs the bundle's palettes as a single transaction.
4. The bundle appears in Extensions and its palettes become selectable for page layouts.

## Contracts
`GET /api/v1/admin/extensions/remote` returns `{configured,items}`. Each item has `extension`, `sha256`, and `state`. `POST /api/v1/admin/extensions/remote` accepts `{id,sha256}` and returns an Extension.

The upstream document has `formatVersion: 1` and an `items` list of at most 50 entries. Each entry has `id`, `name`, `version`, `provider`, `apiVersion: 1`, and `themes`. The `themes` list contains one to eight distinct [theme manifests](install-declarative-themes.md). Each bundle has the server-derived `theme.provide` capability.

## Data and invariants
The catalog and chosen entry are checked by digest. An installed bundle's identifier and manifests are immutable. Identical replay succeeds, and its registry entry and palette writes commit together. The installer can reuse an existing identical palette and rejects a different palette under that ID.

## Failure modes
An unavailable, unsafe, or invalid catalog returns 502. A disabled source refuses installation with 503. A missing entry returns 404. A stale selection or ID conflict returns 409, and an invalid request returns 422.

## Security and privacy
The catalog reuses the pinned HTTPS loader. The contract accepts declarative theme data. Existing registered subscribers retain the execution permissions defined in [ADR 0030](../adr/0030-trusted-extension-runtime.md).

## Acceptance criteria
- [x] The owner can install an exact declared theme bundle and see it in the installed list.
- [x] The palette catalog exposes the bundle's themes, and a conflict preserves prior data without partial installation.
- [x] Replayed manifests, stale selections, invalid source data, disabled catalog, and authorization have explicit outcomes.
- [x] Existing deployment-provided extensions remain visible and retain their execution behavior.

## Verification plan
The [transport tests](../../back/tests/Extensions/Infrastructure/HttpsRemoteExtensionCatalogSourceTest.php) cover the pinned HTTPS policy. The [controller tests](../../back/tests/Extensions/Presentation/Http/RemoteExtensionsControllerTest.php) exercise digest checks, registry writes, and rollback. The [Chromium catalog test](../../front/e2e/remote-extension-catalog.spec.ts) uses catalog API fixtures. The [production journey](../../front/e2e/critical-journey.spec.ts) checks the disabled catalog and existing extension diagnostics against the server.

## Rollout and migration
An additive table stores installed extension bundles. Configure `CMS_EXTENSION_CATALOG_URL` and the exact document digest `CMS_EXTENSION_CATALOG_SHA256` to enable browsing. Installed bundles and palettes stay available when the catalog is disabled.
