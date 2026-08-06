# Yak Shaver Tip of the Day (mod_ystipoftheday)

A Joomla 5.x site module that displays one configurable safety or club tip at a time as a horizontal full-width strip, intended to sit between the breadcrumbs line and the main content. Tips rotate on a daily/weekly cadence, support priority-ordered categories with per-category color schemes (e.g. red/orange for warnings), and can be collapsed by the user to a minimal tab.

**Status: released — v0.1.0.** All phases complete: the module loads/validates/sanitizes a JSON data file (PHP), rotates client-side with localStorage state (daily/weekly cadence advance, collapse/expand, show-all popup, change-driven reset, no-flash initial paint), and ships the full Ocean Banner front end. Verified by unit, server-E2E, and browser-E2E test layers. See the [execution plan](docs/execution_plan.md) and [release notes](docs/RELEASE.md).

## Requirements

- Joomla 5.x (developed and tested against 5.4.x)
- PHP 8.1+
- Access restricted to registered users (assign the module to a registered/special access level)

## Installation

1. Download the `mod_ystipoftheday-vX-Y-Z.zip` asset from the [latest release](https://github.com/alexyarmoshko/joomla_mod_ystipoftheday/releases/latest).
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

## Building

Packages are **reproducible**: the ZIP bytes depend only on the packaged files and one timestamp — nothing about the machine that built it — so a release can be rebuilt from its tag and still hash to the `sha256` the update descriptor claims. Needs `make`, `git`, `php` and `node` — no Composer, no `zip` binary; the packager is the vendored `tools/jzip.php`.

One caveat on that claim: packages are deflated (`ZIP_LEVEL=9`), so the compressed bytes come from zlib. That is stable across zlib *versions*, but not guaranteed across *implementations* — zlib-ng, shipped as the zlib provider by some distributions, deflates differently. Build with `make dist_release ZIP_LEVEL=0` if a third party has to re-derive the checksum with no assumption about the compressor; it stores rather than deflates, costs about 2.9× in size, and is reproducible by construction.

| Target | What it does |
| --- | --- |
| `make info` | Shows the version, the packaged file list, and the output paths. |
| `make test` | Runs all three standalone harnesses (PHP helper, PHP template, JS rotation). |
| `make lint` | Syntax-checks every shipped PHP/JS file and both XML files. |
| `make release` | Validates (clean tree, unused tag, test, lint) and tags the manifest `<version>`. |
| `make dist_release` | Packages **that tag** into `installation/release/`, and writes the update descriptor beside it. |
| `make dist_dev` | Packages the **working tree** into `installation/dev/` for a test site; strips `<updateservers>` so the test install cannot update over itself. |
| `make clean` | Removes `build/` and both package directories. |

What ships is one explicit list (`PACKAGE_FILES` in the [Makefile](Makefile)) — never a directory, so a stray file cannot be published by accident. The trade is that a new module file is **silently left out** until it is added to that list; the build only fails the other way round, when a listed file is missing. Check `make info` after adding one.

To cut a release: bump `<version>` in `mod_ystipoftheday.xml` and in `mod_ystipoftheday.update.xml`, add the section to [docs/RELEASE.md](docs/RELEASE.md), commit, then `make release && make dist_release`. Upload **that exact ZIP** as the release asset, then publish the generated `installation/release/mod_ystipoftheday.update.xml` to the update-server repository — in that order, since a descriptor published before its asset announces a download that 404s.

The tracked `mod_ystipoftheday.update.xml` is a **template**: its `<sha256>` is a 64-zero placeholder and the build refuses to run without it. The real checksum only exists once the package is built, so the published descriptor is a build artifact and is never committed here.

## Documentation

- [docs/idea.md](docs/idea.md) — the original concept.
- [docs/REQUIREMENTS.md](docs/REQUIREMENTS.md) — the selected design (Ocean Banner), data format, rotation/collapse behavior, and all decisions (every open question is resolved).
- [docs/execution_plan.md](docs/execution_plan.md) — phased plan towards the installable Joomla module ([changelog](docs/execution_plan_changelog.md)).

The module's input format (priority categories, visibility windows, color schemes) is specified in REQUIREMENTS.md §3; a sample data file ships with the module and installs as `media/mod_ystipoftheday/data/tips.sample.json`.

## Selected design

The **Ocean Banner**: a full-width strip with a 3-stop gradient background; bulb ON/OFF toggle on the left (filled bulb = on), back/forward chevrons flanking the left-aligned tip text, and a "show all" popup listing every visible tip. Collapsed, it takes no vertical space — only a small colored tab overlays the far-left content edge, tinted per the pending message's category. If no tips are visible (priority/date filtering), the module renders nothing.

Key decisions: registered-users-only access, rotation state kept client-side in localStorage (no database changes), rotation continues from the tip the user last navigated to, and detected data/list changes reset the rotation.
