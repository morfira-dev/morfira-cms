# ADR 0042: Pin the deployment-configured theme catalog

## Context
Remote palette discovery introduces an outbound request and a changeable manifest source. Theme installation must preserve deployment control over that source and the immutability guaranteed by [ADR 0041](0041-immutable-installed-theme-palettes.md).

## Decision
Configure one HTTPS origin and the raw catalog document's SHA-256 at deployment. Verify the response before validating its manifests. The admin API transfers a theme ID and a digest of the selected canonical manifest. Installation checks the selection and uses the existing immutable theme registry.

## Alternatives and constraints
Each installation supplies its own curated catalog URL and digest. The source uses public HTTPS and a bounded JSON document. Studio is the interface for selection and installation.

## Consequences
Reviewing and rotating a catalog version are deployment operations. Previously installed themes can render independently of the remote source.

## Migration impact
The feature is off by default and uses the existing installed theme table.

## Verification
Check URL and address validation, digest verification, bounded decoding, owner authorization, stale selections, replay, and optional-source behavior.
