# Automatic linked draft synchronization

## Status
Implemented

## Problem
An editor serially updating a shared section must choose the combined refresh action on every save. Some library sections should consistently propagate to their linked drafts.

## Goals
- Let editors opt in to automatic refresh per library section variant.
- Apply the saved policy to subsequent section saves while protecting the open Studio canvas.
- Preserve the existing bounded refresh report and independent publication workflow.

## Non-goals
- Background processing beyond the bounded refresh batch, automatic publication, and propagation between different section variants.

## Actors and permissions
Editors change the policy through the existing authenticated and CSRF-protected library update.

## User and system flows
1. An editor enables or disables automatic refresh for a library section. Studio persists the selection when saving a new library version.
2. A save with the policy enabled refreshes up to 50 linked saved drafts. Studio includes the open page's ID so the batch skips it.
3. The editor sees the refresh report and can inspect any remaining links in section usages. The one-time refresh is also available.

## Contracts
`PUT /api/v1/admin/sections/{id}` accepts the optional boolean `autoSyncLinkedDrafts`. Omitting it preserves the saved value. Omitting `syncLinkedDrafts`, or sending it with `mode: inherit`, uses the saved policy. Sending it with `mode: once`, or with no mode, requests the existing one-time refresh. The catalog and update responses include `autoSyncLinkedDrafts` when enabled.

## Data and invariants
Each section variant has its own policy, off by default. The policy and the new section version are written together with the section's existing optimistic lock. Draft refresh reuses existing materialization and stores new page revisions. Independent copies and public snapshots keep their contents.

## Failure modes
An invalid policy or mode returns 422. A stale section version returns 409 before modifying the policy or any page. Draft conflicts or interrupted propagation are surfaced in the existing refresh report.

## Security and privacy
The policy affects authored linked drafts only. Permission, CSRF, language matching, and block validation use the same boundaries as the manual operation.

## Acceptance criteria
- [x] New and existing sections start with automatic refresh off. A selected policy survives reload and is independent per variant.
- [x] An ordinary Studio save refreshes linked saved drafts when the flag is on and excludes the open canvas. Published HTML and API continue serving their existing snapshots.
- [x] Turning the flag off restores manual refresh. A one-time refresh remains available.
- [x] Malformed and stale updates leave the policy and drafts intact.

## Verification plan
The [section tests](../../back/tests/Content/Application/ReusableSectionTest.php) cover policy and mode transitions, exclusion, validation, and optimistic conflicts. The [repository tests](../../back/tests/Content/Infrastructure/Persistence/DoctrineReusableSectionRepositoryTest.php) cover the additive migration and variant independence. The [production Chromium journey](../../front/e2e/critical-journey.spec.ts) verifies the saved setting across reloads and checks the draft and public snapshots.

## Rollout and migration
An additive column defaults to false. Existing section saves preserve their behavior until an editor enables the policy.
