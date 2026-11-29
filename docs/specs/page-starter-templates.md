# Page starter templates

## Status
Implemented

## Problem
Editors who need several pages with the same layout and block order must reconstruct each canvas individually.

## Goals
- Capture a named, saved draft composition from the page editor.
- Create a new draft with that composition through Studio or the admin API.
- Keep subsequent editing and publication of each page independent.

## Non-goals
Updating and deleting catalog entries, retroactive application, cross-site transfer, and synchronizing changes across pages created from a template.

## Actors and permissions
Authenticated editors and owners can browse templates, save templates, and create page drafts. Mutations require a valid CSRF token.

## User and system flows
1. Save the source draft. Open **Save as page template**, enter a name, and confirm.
2. In the new page form, open **Choose page template** to load the catalog. Select a template and enter the new page title, slug, and language.
3. Create the draft and edit its blocks using the regular canvas. The existing preview, revision, and publication flows apply.

## Contracts
- `GET /api/v1/admin/page-templates` returns `{items}` with names, source locales, block counts, theme/layout identifiers, and creation times. The catalog returns metadata only.
- `POST /api/v1/admin/page-templates` accepts `{name,sourcePageId,sourceVersion}` and returns the captured template summary. The input name has at most 120 characters. The stored name is trimmed and nonempty.
- `POST /api/v1/admin/pages` accepts an optional `templateId` alongside its existing fields. The `locale` and explicit `translationGroupId` fields continue to control the new draft.

## Data and invariants
- Templates store ordered block data and theme/layout identifiers from the current saved source revision. An empty canvas can serve as a layout preset.
- Template creation rechecks the source version at the write boundary. Source updates and deletion serialize with capture on MariaDB.
- A new draft has version 1 and fresh block IDs. Its SEO and navigation use the new-draft defaults. Linked sections become independent blocks. The source title, slug, translation group, review, and publication data are excluded from capture.
- Referenced media assets retain their existing access rules and count as in use while a template refers to them.
- See [ADR 0044](../adr/0044-materialized-page-starter-templates.md) for the copy semantics.

## Failure modes
A missing source or selected template returns 404. A stale source revision or duplicate template name returns 409. Invalid inputs return 422. Studio keeps the user's input on errors so they can retry or select another starter.

## Security and privacy
The catalog stays behind the admin session and editor authorization. Selecting a template creates an unpublished draft. Public HTML and public API continue to read publication snapshots.

## Acceptance criteria
- [x] A saved draft can be captured, and a stale revision is rejected.
- [x] The picker loads on demand and supports creating a draft from a template through Studio.
- [x] Block order and data round-trip with new identifiers, on the initial revision.
- [x] The new page can use a different locale and keeps its independent publication state.
- [x] Template references retain media after the original page is removed.

## Verification plan
Run the [template controller tests](../../back/tests/Content/Presentation/Http/PageTemplatesControllerTest.php), frontend checks, and the [Chromium template journey](../../front/e2e/page-starter-templates.spec.ts) against the Compose production image. Run the [draft-link regression](../../front/e2e/admin-draft-links.spec.ts) against Vite with React Strict Mode to check on-demand catalog loading.

## Rollout and migration
An additive migration creates the template catalog. Existing drafts and delivery snapshots continue using their existing storage and API shapes.
