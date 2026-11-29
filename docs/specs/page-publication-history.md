# Page publication history

## Status
Implemented

## Problem
Editors can inspect draft revisions and the latest publication schedule, but they need to see the revisions that actually reached public delivery.

## Goals
- Show the current live revision and previously published snapshots from the page editor.
- Preserve published snapshot history after the page is unpublished.
- Distinguish the active public URL from historical paths.

## Non-goals
- Publication rollback, snapshot diffing, and a log of every activation or attempted publication.

## Actors and permissions
Owners and editors can read the publication history in Studio and via the authenticated admin API.

## User and system flows
1. An editor opens Publication History on a saved page.
2. Studio displays the active snapshot first, followed by earlier snapshots. The editor can browse more snapshots or open the live public URL.
3. After unpublishing, previously published snapshots remain visible with an inactive status.

## Contracts
`GET /api/v1/admin/pages/{id}/publication-history` returns `{items, hasMore}`. The limit is 1–100 with a default of 25, and the offset defaults to 0. A valid page ID with no published snapshots returns an empty list. The items contain snapshot metadata and its active status.

## Data and invariants
One entry represents one immutable `(page_id, source_revision)` snapshot. An idempotent publication replay preserves its original timestamp. Active status comes from the current Publishing route. The order is active first, first publication time descending, and snapshot ID ascending.

## Failure modes
Invalid identifiers or pagination return 422. An unauthenticated request returns 401. Studio can retry a failed read.

## Security and privacy
The existing editor-only admin boundary controls access to historical metadata. Public routes continue reading the active snapshot.

## Acceptance criteria
- [x] Studio loads the history on demand and shows the active snapshot and previously published revisions.
- [x] Unpublishing leaves history intact and clears the active marker.
- [x] Repeated publication of a revision yields one history entry, and pagination is stable for unchanged data.
- [x] The API rejects anonymous reads and invalid parameters.

## Verification plan
The [backend tests](../../back/tests/Publishing/Presentation/Http/PagePublicationHistoryControllerTest.php) cover snapshot replay, ordering, pagination, and validation. The [production Chromium journey](../../front/e2e/critical-journey.spec.ts) verifies access to the active page and persistence after unpublishing. The [draft navigation test](../../front/e2e/admin-draft-links.spec.ts) checks request counts in Vite with React Strict Mode.

## Rollout and migration
The history reads existing snapshots and active routes. Existing snapshots become visible after deploying the endpoint.
