# ADR 0038: Materialize linked section versions in page drafts

## Context
Editors need to refresh a common section across pages. ADR 0029 defines copy-on-insert and preserves historical page and publication content.

## Decision
Keep copy-on-insert as one option. A linked placement records the section ID, version, and member block IDs alongside authored page blocks. A manual refresh or an opted-in library save materializes newer blocks. Saving a page draft creates a revision and publishing promotes it using the existing snapshot pipeline.

An editor can request a bounded draft refresh as part of saving a library section or enable it for subsequent saves of that section. The section save and the optimistic page saves have separate outcomes. Studio excludes the open canvas from the batch.

## Alternatives and constraints
Render-time lookup would change published output without creating a new page revision. Bulk refresh can use the same materialization model later and needs its own concurrency and editorial controls.

## Consequences
Published delivery has no dependency on the current section catalog. Detached, deleted-source, and historical placements retain concrete blocks.

## Migration impact
Nullable draft and revision metadata columns store linked placements. An additive library policy column defaults to off. Public contracts are unchanged.

## Verification
Check placement invariants, persistence, restoration, and independent published rendering through HTML and API.
