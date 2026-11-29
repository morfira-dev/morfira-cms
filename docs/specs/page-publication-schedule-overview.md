# Page publication schedule overview

## Status
Implemented

## Problem
Editors currently open each draft to see its schedule, which makes it easy to miss upcoming or failed releases across a site.

## Goals
- Show a site-wide list of page schedules from the Pages workspace.
- Filter by schedule status and browse successive result pages.
- Show the exact scheduled revision, release time, review attribution when present, and any recorded failure reason.
- Provide a direct way to open the page draft.

## Non-goals
- Schedule history beyond the latest slot, entry schedules, and changes to publication or cancellation.

## Actors and permissions
Authenticated editors and owners can read the overview through the same policy as individual schedules.

## User and system flows
1. An editor opens the schedule overview from Pages. Studio shows pending schedules first.
2. The editor can browse all statuses or select one status and move between result pages.
3. The editor opens a draft to inspect or manage its schedule.

## Contracts
`GET /api/v1/admin/page-publication-schedules` accepts optional `status`, `limit` (1–100, default 25), and `offset` (default 0). It returns `{items, hasMore}`. Schedules are sorted by scheduled time, then schedule ID, both ascending. Studio loads pages of 25 when the overview is open.

## Data and invariants
Each listed row represents the current schedule slot for a page. The repository filters by page target and status before applying pagination. Studio associates the existing draft title with the schedule's target identifier.

## Failure modes
Invalid filters return 422. Unauthenticated requests receive 401. Studio can reload a failed request and uses the target identifier when a draft title is unavailable.

## Security and privacy
The overview is an admin read. Review identifiers and failure reasons stay in Studio and its authenticated API.

## Acceptance criteria
- [x] Opening the overview retrieves pending page schedules on demand.
- [x] Status filters apply before pagination. Entry schedules are excluded.
- [x] A reviewed schedule shows its exact source revision and the draft link opens the intended page.
- [x] Anonymous requests are denied and invalid filters return a validation error.

## Verification plan
The [HTTP integration tests](../../back/tests/Publishing/Presentation/Http/PagePublicationSchedulesControllerTest.php) cover filtering, ordering, pagination, and invalid requests. The [production Chromium journey](../../front/e2e/critical-journey.spec.ts) verifies the overview requests and opens the current draft while the earlier reviewed revision remains scheduled.

## Rollout and migration
The overview reads existing schedule records and adds an admin endpoint.
