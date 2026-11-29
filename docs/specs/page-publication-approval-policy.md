# Page publication approval policy

## Status
Implemented

## Problem
Sites with an editorial review process need an option to require approval before a page can go live.

## Goals
- Give owners a site-wide setting for requiring approval of the exact saved page revision.
- Enforce the setting when directly publishing a page, planning publication, and executing scheduled publication.
- Keep the option off by default for existing installations.

## Non-goals
- Approval policies for entries, separate permissions by page, and new reviewer roles.

## Actors and permissions
Editors can read the policy and submit revisions. Owners can change the installation setting and approve reviews. Existing page publication permissions apply after the approval requirement is satisfied.

## User and system flows
1. An owner enables the approval requirement in Studio Settings.
2. An editor submits the saved page revision, and an owner approves it.
3. The current approved revision can be published or scheduled. Saving another revision requires a fresh approval. The review queue can publish or [schedule](schedule-approved-page-revisions.md) an approved earlier revision through its separate actions.
4. A scheduled run checks the policy at execution. An unapproved target fails the schedule and preserves the existing public snapshot.

## Contracts
`GET /api/v1/admin/settings` returns `requirePageApproval`. `PUT /api/v1/admin/settings` accepts the optional boolean and preserves the saved value when the field is omitted. A page publish or schedule request denied by the policy returns `409` with code `page_approval_required`.

## Data and invariants
The policy uses the versioned singleton site settings. Approval belongs to an immutable saved revision. Changing the policy leaves published snapshots in place, and a scheduled attempt reads the saved policy through the same publication use case as a direct request.

## Failure modes
An invalid boolean returns 422. An older settings version returns 409. A revision without approval returns 409 for direct and schedule requests while the policy applies. The scheduler records a failure reason for an affected job at execution.

## Security and privacy
The backend reads the policy and approval record. Site settings writes and review decisions retain owner authorization and CSRF protection. Public delivery remains snapshot-based.

## Acceptance criteria
- [x] The saved option defaults to off. An owner can enable and disable it in Studio. Older settings clients preserve the value.
- [x] Under the policy, a pending or different revision cannot satisfy direct or scheduled publication, and the exact approved revision can.
- [x] A scheduled attempt created before the policy was enabled fails at execution if its revision is unapproved.
- [x] Existing public snapshots and entry publication retain their behavior.

## Verification plan
The [Settings controller tests](../../back/tests/Settings/Presentation/Http/SiteSettingsControllerTest.php) cover validation, legacy requests, and optimistic locking. The [Publishing tests](../../back/tests/Publishing/Application/ScheduledPublishingTest.php) cover revision checks and in-flight schedules. The [production Chromium journey](../../front/e2e/critical-journey.spec.ts) exercises the saved switch, direct publication, and scheduling.

## Rollout and migration
An additive settings column defaults to false. An owner can turn the policy on after migrating the database.
