# Install declarative themes in Studio

## Status
Implemented

## Problem
Site owners need to introduce a visual theme from Studio. The design needs to preserve the existing trusted renderer and the appearance of already published snapshots.

## Goals
- Install a local JSON theme manifest through Studio and select it for page layouts.
- Store a versioned name and a four-color palette with the theme ID.
- Deliver installed palettes through the existing public renderer and keep layout identifiers available to headless clients.

## Non-goals
- Theme updates under an existing identifier, archive extraction, and custom template or code uploads. [Remote catalog installation](install-themes-from-remote-catalog.md) reuses this manifest format.

## Actors and permissions
Owners install themes using the existing admin session and CSRF controls. Editors can select installed themes when editing pages.

## User and system flows
1. The owner selects a JSON file in Studio Settings and confirms installation.
2. Studio submits the manifest. The server validates and registers the theme.
3. The theme appears in the Pages layout selector with the Standard and Wide templates. A published page uses its chosen palette.

## Contracts
`POST /api/v1/admin/themes/install` accepts a version 1 manifest up to 16 KiB and returns a Theme. An exact replay returns the existing theme. The existing theme catalog includes installed manifests.

```json
{
  "formatVersion": 1,
  "id": "terracotta",
  "name": "Terracotta",
  "version": "1.0.0",
  "palette": {
    "background": "#f9f1e7",
    "surface": "#ebd4bf",
    "text": "#2d2119",
    "accent": "#8d361f"
  }
}
```

## Data and invariants
An installed ID identifies one immutable manifest. Installed themes and the built-in catalog share the theme namespace. Manifest palettes are validated hexadecimal colors. The renderer and template paths come from Morfira's trusted code. Published snapshots keep theme and template identifiers.

## Failure modes
An invalid manifest returns 422. A manifest over 16 KiB returns 413. A reserved or conflicting ID returns 409. The owner can install a revised palette with a new ID.

## Security and privacy
The manifest accepts data fields only. Authorization and CSRF checks run server-side before registration. Theme names render as text; the four CSS values use the validated color format.

## Acceptance criteria
- [x] An owner installs a valid manifest from Studio. The installed theme appears in the page editor and affects public HTML when published.
- [x] Headless delivery exposes the selected theme and template in the page layout.
- [x] Editor writes, missing CSRF, invalid manifests, and ID collisions are rejected. An exact replay returns the same theme.
- [x] The built-in themes and their existing layout identifiers continue working.

## Verification plan
The [installation tests](../../back/tests/Theme/Presentation/Http/InstallThemeControllerTest.php) cover persistence, manifest validation, replay, and conflicts. The [authorization tests](../../back/tests/Theme/Presentation/Http/InstallThemeAuthorizationTest.php) exercise the owner role and CSRF boundary. The [production Chromium journey](../../front/e2e/critical-journey.spec.ts) installs a file through Studio, selects the theme, and checks public HTML, computed styling, and the headless layout.

## Rollout and migration
An additive table stores installed theme manifests. Built-in themes are available on existing sites.
