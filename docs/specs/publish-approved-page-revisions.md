# Publish approved page revisions

## Status
Implemented

## Problem
A page can have a reviewed revision and a newer working draft. Owners need to release the reviewed revision directly from Studio.

## Goals
- Publish the exact saved revision of an approved review as a public snapshot.
- Retain newer authoring work and protect the currently published revision from an accidental downgrade.

## Non-goals
- [Installation-wide approval policy](page-publication-approval-policy.md), [scheduled reviewed releases](schedule-approved-page-revisions.md), and history rollback.

## Actors and permissions
Site owners can publish approved reviews. Editors can open the review and preview the revision. Review publication uses the existing admin session and CSRF protections.

## User and system flows
1. An owner opens an approved review in the queue or page history.
2. The owner confirms publication. The system validates the saved revision for public delivery and activates its immutable snapshot.
3. Studio reports the published revision and links to its public URL. The working draft keeps its current revision.

## Contracts
`POST /api/v1/admin/page-reviews/{id}/publish` takes the review ID and returns `PublishedPage` on success. The review record supplies the page and revision identifiers. Public HTML and the headless API use the same active snapshot.

## Data and invariants
An approved review refers to one immutable saved revision. Existing published snapshots are reused on replay. The activation transaction rejects an approved revision older than the current active snapshot, including replays of previously published revisions.

## Failure modes
Invalid or unknown review identifiers and unavailable revisions return 404. An unapproved review, newer active revision, or occupied public URL returns 409. An unexpected request body or unsupported public media and theme configuration returns 422.

## Security and privacy
Only owners can activate a snapshot from a review. Publication runs the same public-media and theme checks as direct publication. Review comments and actor identifiers stay in admin delivery.

## Acceptance criteria
- [x] An owner can publish the exact approved revision after a newer draft is saved, and both public delivery surfaces serve the approved content.
- [x] Editors cannot publish from a review. A pending or rejected review cannot be published.
- [x] Replaying the publication returns the same snapshot while it is active. Publishing a newer revision protects it against a later attempt to publish an older approval.

## Verification plan
The [backend tests](../../back/tests/Content/Presentation/Http/PageReviewControllerTest.php) cover approval and authorization rules. The [production Chromium journey](../../front/e2e/critical-journey.spec.ts) exercises Studio confirmation, CSRF, snapshot replay, and conflict protection on the public route.

## Rollout and migration
The additive endpoint reuses existing review and snapshot records. Direct and scheduled publication use their current endpoints and contracts.
