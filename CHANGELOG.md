# Changelog — waffle-commons/log

All notable changes to this component are documented in this file.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and the project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).
Released in lockstep with the Waffle Commons umbrella tag.

## [Unreleased]

### Security
- S-B1-02 (MEDIUM, queue).
- S-B1-07 (LOW, queue).
- S-B1-08 (LOW, queue).
- S-A09-02 (MEDIUM, log).
- S-A03-04 (LOW, log).
- Second audit, S-A05-01 (LOW, log).
- Second audit, S-A03-01 (MEDIUM, skeleton).

### Fixed
- `StreamLogger::$stream` carries `#[WorkerSafe]`. A container now locks on every boot (D-076), and its
  dev-mode compliance scan (DIAG-02) refused the stream: a resource has no property type, so it cannot be
  `readonly`. An application that registered a `StreamLogger` instance failed to boot in development.

### Changed
- `StreamLogger` writes an invalid UTF-8 byte as `U+FFFD`. A record whose context cannot be encoded keeps its channel, level and message, with a `log_error` entry as its context: an alert set on the `critical` level no longer sees those records.
- `StreamLogger::log()` carries `#[\Override]` (M-console-ops-03).
- `StreamLogger::LEVELS` is a typed constant (`private const array`) (M-console-ops-04).
- **Breaking:** requires PHP `^8.5.14` (was `^8.5`), the security release of December 2026.
- CI: TruffleHog v3.100.1 (pinned with its `version:` input), igor-php 0.11.0 (pinned for every step of the igor job), Composer 2.11.2 and the Codecov CLI v11.3.2, each a fixed release.
- Development dependencies: PHPUnit 12.5.45, psalm 6.21.4, igor-php `^0.11.0` and mago `^1.61`. `phpunit.xml` drops `cacheResult`, the PHPUnit 12.5 default.
- `composer igor` runs `scripts/igor-pinned.sh`: igor-php 0.11.0, the release pinned there, kept in `vendor/` after its first download.
- `composer mago` runs `scripts/mago-pinned.sh`: Mago 1.61.0, the release pinned there, checked against its SHA-256 before it runs, kept in `vendor/` after its first download.
- `igor.json`: `Psr\` is back among the safe namespaces, which igor's own defaults include.

## [0.1.0-beta7] — 2026-11

### Changed
- Lockstep version bump with the Beta-7 wave. No behavioural changes in this component since `0.1.0-beta6`. Development only: the toolchain moved to mago 1.59, psalm 6.20 and igor-php 0.10.1, and `phpunit.xml` now validates against the installed PHPUnit schema.
- igor-php 0.9.7's new finding on `StreamLogger::__destruct()` is adjudicated with a method-level `#[WorkerSafe]` stating why nothing survives the request; the `mago guard` perimeter permits `IgorPhp\IgorBundle\Attribute\**` (development metadata). No behavioural change.

## [0.1.0-beta6] — 2026-09

**Theme: worker-safety audit coverage.**

### Changed
- **Worker-safety audit coverage.** This component was never audited by `wfl igor`: it had no `igor-php/igor-php` in `require-dev`, so the ecosystem runner silently skipped it for four releases. It now ships `igor.json`, the `composer igor` script, and the dev dependency, and is part of the 0-KO gate.

### Documentation
- The README now links into the central Diátaxis documentation tree (DOC-02).

## [0.1.0-beta5] — 2026-07-08

**Theme: static-analysis hardening.**

### Changed
- Enabled the Mago `cyclomatic-complexity` lint rule with a `threshold = 50` ratchet in [`mago.toml`](./mago.toml). Config-only change — no source or behavioural changes in this component since `0.1.0-beta4`.

## [0.1.0-beta4] — 2026-06-13

### Changed
- Lockstep version bump with the Beta-4 wave (security hardening, worker-mode diagnostics, and DX tooling landed in sibling components). No behavioural changes in this component since `0.1.0-beta3`.

## [0.1.0-beta3] — 2026-06-07

**Theme: identity federation & stateless persistence (ecosystem wave).**

### Changed
- Lockstep version bump; `composer.lock` refreshed with the beta-3 dependency wave.

## [0.1.0-beta2.1] — 2026-05-30

### Changed
- Lockstep re-tag of `0.1.0-beta2` (umbrella housekeeping patch) — no source changes in this component.

## [0.1.0-beta2] — 2026-05-29

### Changed
- Lockstep version bump only. No behavioural changes since `0.1.0-beta1`.
- `composer.lock` refreshed to align with the ecosystem-wide dependency wave.

## [0.1.0-beta1]

See the umbrella [CHANGELOG](../CHANGELOG.md#010-beta1) for the full Beta-1 narrative — PSR-3 `StreamLogger` (JSON) and `LogChannel` enum-style constants.
