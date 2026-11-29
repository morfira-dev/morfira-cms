# ADR 0044: Materialize page starter templates at draft creation

## Context
Theme layouts govern rendering and reusable sections govern part of a canvas. Editors also need to reproduce an entire saved canvas for a new page.

## Decision
Store an immutable capture of the selected saved draft's ordered blocks and theme/layout identifiers in the Content module. At page creation, persist independent blocks with new IDs as part of the first draft revision. Use the existing draft defaults for page-specific fields such as SEO and navigation. Preserve existing translation creation rules through explicit input. Include template references in the Content media-usage port implementation.

## Alternatives and constraints
A reference to the source page would depend on its retention. A live catalog reference would need synchronization behavior and change the editorial expectations for pages created from a template. Layout identifiers rely on the existing persistent theme catalog.

## Consequences
Each page is editable and publishable in its own right. Editors can capture additional presets under distinct names. Media referenced by an immutable capture must remain available for future drafts. Stored templates duplicate composition data and have their own additive table.

## Verification
Exercise current-version capture, stale capture rejection, initial draft persistence, independent publication state, and media retention when only a template references the asset.
