# Release Notes

## Unreleased

Exploration and planning stage — no installable module yet.

### Added

- Selected the Ocean Banner design after exploring three design candidates over a saved copy of the live site; the design is documented in `REQUIREMENTS.md` §2.
- Categorized JSON data format for tips (priority ordering, hidden categories, visibility windows, per-category color schemes) — specified in `REQUIREMENTS.md` §3.
- Requirements document (`REQUIREMENTS.md`) capturing design, rotation/collapse behavior, and decisions: registered-users-only access, localStorage rotation state, client-side rotation.
- Execution plan (`execution_plan.md`) for building the installable Joomla 5.4+ module.

### Changed

- Requirements hardened following two execution-plan reviews (`execution_plan_review.v1.md`, `execution_plan_review.v2.md`): server-computed cadence periods (no browser clock), an explicit tip-HTML sanitization contract, a data-validation contract (including strict color validation), mtime+size file fingerprint, fresh installs render nothing until configured, and a fully specified localStorage lifecycle (visible-list signature, initialization/reset path, advance-once missed-period policy, per-instance storage key).

Note: from implementation onwards, release notes track module/product changes only; documentation-stage history lives in `execution_plan_changelog.md`.
