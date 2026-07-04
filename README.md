# Yak Shaver Tip of the Day (mod_ystipoftheday)

A Joomla 5.x site module that displays one configurable safety or club tip at a time as a horizontal full-width strip, intended to sit between the breadcrumbs line and the main content. Tips rotate on a daily/weekly cadence, support priority-ordered categories with per-category color schemes (e.g. red/orange for warnings), and can be collapsed by the user to a minimal tab.

**Status: in development** — the Joomla module skeleton is scaffolded and install-verified, the PHP data layer is implemented and verified (JSON loading/validation, HTML sanitization, visibility filtering, fingerprints), and the client-side rotation and localStorage state machine is implemented and tested (daily/weekly cadence advance, collapse/expand, show-all popup, change-driven reset, no-flash initial paint); Phase 5 front-end styling is next. See the [execution plan](docs/execution_plan.md).

## Documentation

- [docs/idea.md](docs/idea.md) — the original concept.
- [docs/REQUIREMENTS.md](docs/REQUIREMENTS.md) — the selected design (Ocean Banner), data format, rotation/collapse behavior, and all decisions (every open question is resolved).
- [docs/execution_plan.md](docs/execution_plan.md) — phased plan towards the installable Joomla module ([changelog](docs/execution_plan_changelog.md)).

The module's input format (priority categories, visibility windows, color schemes) is specified in REQUIREMENTS.md §3; a sample data file ships with the module and installs as `media/mod_ystipoftheday/data/tips.sample.json`.

## Selected design

The **Ocean Banner**: a full-width strip with a 3-stop gradient background; bulb ON/OFF toggle on the left (filled bulb = on), back/forward chevrons flanking the left-aligned tip text, and a "show all" popup listing every visible tip. Collapsed, it takes no vertical space — only a small colored tab overlays the far-left content edge, tinted per the pending message's category. If no tips are visible (priority/date filtering), the module renders nothing.

Key decisions so far: registered-users-only access, rotation state kept client-side in localStorage (no database changes), rotation continues from the tip the user last navigated to, and detected data/list changes reset the rotation.
