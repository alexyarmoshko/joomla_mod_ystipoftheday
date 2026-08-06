# Release Notes

Module/product changes only, one section per version, newest first.

## v0.1.1 — 2026-08-06

No functional changes. The module's PHP, JavaScript, CSS, language files and sample data are byte-identical to v0.1.0 — nothing a site visitor or administrator interacts with has changed. This release only covers how the package is built and how updates are announced.

### Changed

- **Reproducible packaging** — the ZIP bytes now depend only on the packaged files and the tagged commit's timestamp, never on the machine that built it, so any release can be rebuilt from its tag and checked against the `sha256` its update descriptor claims. Packaging is handled by the vendored `tools/jzip.php`, so the build needs no Composer and no `zip` binary. Packages are deflated by default; `make dist_release ZIP_LEVEL=0` stores instead, for third parties re-deriving the checksum without assuming a particular zlib implementation.
- **Update server moved** — the update stream is now published from a dedicated update-system repository rather than from this repository's own `main` branch. Sites running v0.1.0 poll the old location, which is retired; see the note below.
- **Update descriptor is a build artifact** — the `mod_ystipoftheday.update.xml` tracked here is a template whose `<sha256>` is a placeholder. The real checksum exists only once a package is built, and the descriptor to publish is generated into `installation/release/`.

### Notes

- Upgrading from v0.1.0 changes no behavior, no markup, no styling and no stored state. It exists so that this and every later release can be independently verified against its published checksum.
- Sites installed from v0.1.0 carry the retired update URL in their manifest and will not see correct update information until they are on v0.1.1 or later. Reinstalling the v0.1.1 package over the top updates the URL.

## v0.1.0 — 2026-07-05

First release. A Joomla 5.x site module that displays one tip at a time as a full-width strip and rotates on a daily/weekly cadence.

### Added

- **Ocean Banner front end** — full-width 3-stop gradient strip with bulb on/off toggle, back/forward navigation, left-aligned tip text, and a non-dimming "show all" popup. Zero-height collapse to a small colored tab; per-category color schemes; `prefers-reduced-motion`-gated fade. Assets served via the Web Asset Manager; all styles `ystip-`-prefixed.
- **JSON data layer** — loads a configurable data file, validates categories/tips per the [Tip HTML contract and data-validation rules](REQUIREMENTS.md), sanitizes tip HTML to internal `<a>` links only (DOM-based re-serializer), and filters by category priority and `from`/`to` visibility windows in the server timezone. Invalid entries and malformed colors are skipped and logged (`administrator/logs/mod_ystipoftheday.log.php`); an empty visible list renders nothing.
- **Client-side rotation & state** — daily/weekly cadence advance computed against a server-embedded period id (never the browser clock), continue-from-pointer semantics with priority-ordered wrap, and per-instance localStorage state (`{fp, listFp, idx, collapsed, seen, period}`). Data/list changes reset rotation; "all seen + collapsed stays collapsed"; no-flash initial paint.
- **Configuration** — three params: data file path (default `media/mod_ystipoftheday/data/tips.json`, not created at install), cadence (daily/weekly, default daily), auto-expand on new tip (default ON). A `tips.sample.json` ships for reference.
- **Access** — registered-users-only; no database schema changes; page caching disabled for the module (state-dependent).

### Notes

- Fresh install renders nothing until a valid data file exists at the configured path — this is expected.
- Update stream published at the GitHub raw `mod_ystipoftheday.update.xml`.
