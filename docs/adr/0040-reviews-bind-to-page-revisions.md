# ADR 0040: Bind editorial reviews to immutable page revisions

## Context
A review decision attached to a mutable page would become ambiguous after another editor saves changes.

## Decision
Store editorial review records in Content against an exact page revision. Persist the author, decision maker, and reviewed revision metadata. Permit one atomic terminal decision per review. Owners decide reviews using the current role model.

## Alternatives and constraints
A status stored on the mutable page would silently carry approval to subsequent edits. A separate revision-bound record keeps the meaning of a decision stable.

## Consequences
Editors can continue drafting while another revision is reviewed. An owner can publish an approved review as an immutable snapshot. The publication transaction prevents this action from replacing a newer active revision.

The optional site policy requires review approval of the exact source revision for direct and scheduled publication. The scheduled worker applies the policy when it attempts publication. The policy defaults to off on existing and new installations.

Reviewed releases use the existing page schedule slot and record the approving review identifier. The worker reopens that review and verifies its page and revision before activation. The scheduling migration preserves existing rows as ordinary schedules.

The private review preview resolves the revision through the review record and renders it with the existing draft preview renderer. It remains separate from the public delivery routes and from the preview of the current draft.

## Migration impact
Add the review table. Existing revisions and snapshots require no backfill.

## Verification
Check revision identity, decision concurrency, role enforcement, and unchanged public publication.
