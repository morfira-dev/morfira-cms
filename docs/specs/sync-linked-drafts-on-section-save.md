# Synchronize linked drafts on section save

## Status
Implemented

## Problem
An editor can save a new library version and separately refresh usage across drafts. An explicit combined action saves steps when the editor already intends to apply the new version to those drafts.

## Goals
- Offer a save-and-refresh action for a reusable section with linked drafts.
- Protect the open canvas and report the outcomes of refreshing other saved drafts.
- Keep independent copies and public snapshots stable.

## Non-goals
- Background processing, automatic republishing, and cross-language placement changes.

## Actors and permissions
Editors use the existing authenticated and CSRF-protected section update API.

## User and system flows
1. An editor selects the combined action when updating a library section from the canvas.
2. The server saves the library version and attempts to refresh up to 50 saved linked drafts. Studio excludes the page currently open in the editor.
3. Studio reports refreshed and skipped drafts and directs the editor to usages for any remaining links.

## Contracts
`PUT /api/v1/admin/sections/{id}` accepts optional `syncLinkedDrafts` with an optional `excludePageId`. The combined action returns `draftSync` with per-draft results, `hasMore`, and an interruption flag when relevant. Requests without the option follow the [saved policy](automatic-linked-draft-synchronization.md), which defaults to off.

## Data and invariants
The operation uses existing linked placements and optimistic saves. Each changed draft receives a normal revision. Existing review and publication records remain attached to the revisions they already identify. A localized section stays within its own variant. The section save and individual draft saves have independent outcomes.

## Failure modes
An invalid synchronization option returns 422. Stale section versions fail before writes. Concurrent draft edits are reported as conflicts. If synchronization is interrupted after saving the section, the response still confirms the saved version and identifies the interruption.

## Security and privacy
The server loads the saved section and materializes its blocks through the existing authoring path. Synchronization results stay in the admin API.

## Acceptance criteria
- [x] Editors can choose save-and-refresh from Studio. Normal section saves use the saved policy.
- [x] The action refreshes linked drafts in its batch and excludes the open canvas. Published HTML and the API keep their existing snapshot.
- [x] A stale section write is rejected and per-draft conflicts preserve concurrent edits.
- [x] A partial or limited run reports its outcome so the editor can continue from usages.

## Verification plan
The [section tests](../../back/tests/Content/Application/ReusableSectionTest.php) cover legacy updates, optimistic conflicts, the batch limit, and interruption after a saved section. The [Chromium journey](../../front/e2e/critical-journey.spec.ts) exercises the combined action with unsaved canvas changes and verifies the linked draft, independent copy, and public HTML and API.

## Rollout and migration
The operation reuses existing section, page revision, and placement records.
