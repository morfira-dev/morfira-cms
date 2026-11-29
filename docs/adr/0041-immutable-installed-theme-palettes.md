# ADR 0041: Install immutable theme palettes through Studio

## Context
The deployment catalog serves trusted Twig resources. Studio installation also needs a format that can enter through an authenticated request and preserve published layouts.

## Decision
Register versioned JSON palettes under immutable theme identifiers. An installed palette selects templates in the existing renderer. The application validates its four color values before storage or CSS rendering.

## Alternatives and constraints
Deployment-installed templates remain available under ADR 0028. Studio installation uses a data-only manifest with a bounded size and a fixed renderer.

## Consequences
The same palette can be selected in multiple page drafts. A different palette is installed under a new identifier, preserving the original identifier for published pages and revisions.

## Migration impact
An additive table stores installed palettes beside the built-in catalog. Public layout identifiers already have the required form.

## Verification
Check manifest conflicts, the owner and CSRF boundary, legacy catalog access, and published HTML and API layout delivery.
