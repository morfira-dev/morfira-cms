# Schedule approved page revisions

## Status
Implemented

## Problem
A page can have an approved revision ready for release and a newer working draft. Owners need to schedule the approved revision without interrupting authoring.

## Goals
- Let owners select a future release time for an approved revision from the review queue or history.
- Execute the scheduled release against the revision recorded on that review.
- Keep the same schedule slot and cancellation controls in the page editor.

## Non-goals
- Multiple pending releases per page and automatic rollback.

## Actors and permissions
Only an owner can create a schedule from an approved review. Existing page scheduling and cancellation permissions govern the shared page schedule slot.

## User and system flows
1. An owner opens an approved review and confirms a future publication time in Studio.
2. The system creates or replaces the schedule for that page and records the approved review and its source revision.
3. The worker resolves the approval again when the schedule is due. It uses the same snapshot publication rules as immediate release from a review.

## Contracts
`PUT /api/v1/admin/page-reviews/{id}/schedule` accepts `scheduledAt` in RFC 3339 and returns a pending `PublicationSchedule`. A reviewed schedule exposes `pageReviewId` on this response and through the existing page schedule endpoint.

## Data and invariants
The nullable review identifier distinguishes reviewed releases from ordinary schedules. A reviewed schedule keeps its revision and review attribution through completion, cancellation, or failure. The worker checks that the review matches the stored page and revision. Publication must preserve any newer active snapshot.

Cancelling or replacing a schedule updates its pending slot. A release the worker has already started can finish. Its outcome applies only to the schedule version the worker picked up.

## Failure modes
Missing reviews or revisions return 404, unapproved reviews return 409, and invalid or past dates return 422. At execution, an unavailable review, an unavailable revision, or a newer active snapshot results in a failed schedule with a reason.

## Security and privacy
Creating a reviewed schedule uses the admin session, owner authorization, and CSRF protection. Public delivery reads the resulting snapshot. Review metadata remains in the admin surface.

## Acceptance criteria
- [x] An owner can schedule an approved earlier revision from Studio after saving a newer draft.
- [x] A pending or rejected review and a non-owner request cannot create a reviewed schedule.
- [x] The worker publishes the reviewed revision and preserves the newer draft. A newer active public revision is protected from downgrade.
- [x] The existing page schedule endpoint exposes and cancels the reviewed schedule. Legacy schedules retain their behavior.

## Verification plan
The [scheduling tests](../../back/tests/Publishing/Application/ScheduledPublishingTest.php) cover snapshot and schedule transitions. The [Chromium journey](../../front/e2e/critical-journey.spec.ts) creates the reviewed schedule through Studio, then the production worker can be run against that fixture to verify its public HTML and API.

## Rollout and migration
An additive nullable column preserves existing schedules as ordinary schedules.
