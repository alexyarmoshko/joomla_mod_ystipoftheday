# Yak Shaver Tip of the Day (mod_ystipoftheday)

A Joomla 5.x site module that displays one configurable safety or club tip at a time as a horizontal full-width strip, intended to sit between the breadcrumbs line and the main content. Tips rotate on a daily/weekly cadence, support priority-ordered categories with per-category color schemes (e.g. red/orange for warnings), and can be collapsed by the user to a minimal tab.

**Status: released — v0.1.0.** All phases complete: the module loads/validates/sanitizes a JSON data file (PHP), rotates client-side with localStorage state (daily/weekly cadence advance, collapse/expand, show-all popup, change-driven reset, no-flash initial paint), and ships the full Ocean Banner front end. Verified by unit, server-E2E, and browser-E2E test layers. See the [execution plan](docs/execution_plan.md) and [release notes](docs/RELEASE.md).

## Requirements

- Joomla 5.x (developed and tested against 5.4.x)
- PHP 8.1+
- Access restricted to registered users (assign the module to a registered/special access level)

## Installation

1. Download `mod_ystipoftheday-v0-1-0.zip` from the [installation](installation/) folder (or a GitHub release).
2. In the Joomla administrator, go to **System → Install → Extensions** and upload the zip.
3. Create a module instance under **Content → Site Modules → New → Yak Shaver Tip of the Day**, assign it a position (e.g. between breadcrumbs and content), set the **Access** level to a registered group, and publish it.

The module renders nothing until a valid data file exists at the configured path — this is the expected fresh-install state.

## Configuration

Module parameters (Joomla admin):

| Parameter | Default | Notes |
| --- | --- | --- |
| **Data file** | `media/mod_ystipoftheday/data/tips.json` | Site-root-relative path to the JSON tips file. Not created at install; upload/edit it manually. A sample installs at `media/mod_ystipoftheday/data/tips.sample.json` for reference. |
| **Rotation cadence** | `daily` | `daily` or `weekly`; advance is computed in the server timezone. |
| **Auto-expand on new tip** | `ON` | When ON, the banner expands automatically when a newer tip becomes current. |

Rotation state is per module instance in the visitor's browser (localStorage) — no database changes, and independent for multiple instances on a page.

## Data file

The input format (priority-ordered categories, `from`/`to` visibility windows, per-category color schemes, and the internal-link-only Tip HTML contract) is specified in [REQUIREMENTS.md §3](docs/REQUIREMENTS.md). Start from the installed `tips.sample.json`. Invalid categories/tips and malformed colors are skipped and logged (`administrator/logs/mod_ystipoftheday.log.php`) rather than breaking the page; if no tips are visible, the module renders nothing.

## Documentation

- [docs/idea.md](docs/idea.md) — the original concept.
- [docs/REQUIREMENTS.md](docs/REQUIREMENTS.md) — the selected design (Ocean Banner), data format, rotation/collapse behavior, and all decisions (every open question is resolved).
- [docs/execution_plan.md](docs/execution_plan.md) — phased plan towards the installable Joomla module ([changelog](docs/execution_plan_changelog.md)).

The module's input format (priority categories, visibility windows, color schemes) is specified in REQUIREMENTS.md §3; a sample data file ships with the module and installs as `media/mod_ystipoftheday/data/tips.sample.json`.

## Selected design

The **Ocean Banner**: a full-width strip with a 3-stop gradient background; bulb ON/OFF toggle on the left (filled bulb = on), back/forward chevrons flanking the left-aligned tip text, and a "show all" popup listing every visible tip. Collapsed, it takes no vertical space — only a small colored tab overlays the far-left content edge, tinted per the pending message's category. If no tips are visible (priority/date filtering), the module renders nothing.

Key decisions: registered-users-only access, rotation state kept client-side in localStorage (no database changes), rotation continues from the tip the user last navigated to, and detected data/list changes reset the rotation.
