# Release Notes

Module/product changes only, one section per version, newest first. Documentation and planning history live in [execution_plan_changelog.md](execution_plan_changelog.md).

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
