# ADR 0043: Install declarative theme bundle extensions

## Context
Studio installation can handle validated theme data. The extension runtime already recognizes the `theme.provide` capability. An installable bundle needs one catalog identity and consistent registration of all the palettes it provides.

## Decision
Store installed palette bundles as declarative extension records. Each bundle receives `theme.provide`. Its palettes and registry record commit in one transaction through separate extension and theme application contracts. The remote catalog uses the existing deployment-pinned HTTPS policy.

## Alternatives and constraints
Executable extensions continue using the container registry and typed hooks. Declarative bundles describe compatible palettes with stable identifiers.

## Consequences
Both kinds of extension appear in Studio diagnostics. Theme selection uses the existing Theme catalog. An exact bundle replay preserves the installed palettes.

## Migration impact
An additive registry table stores installed bundle manifests. Existing executable providers and page layout identifiers keep their current contracts.

## Verification
Check bundle validation, rollback on palette conflicts, replay, authorization, and catalog installation in Studio.
