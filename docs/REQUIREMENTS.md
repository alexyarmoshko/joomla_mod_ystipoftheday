# Yak Shaver Tip of the Day (mod_ystipoftheday) — Requirements

Status: **planning** (exploration completed 2026-07-03).
Original concept: [idea.md](idea.md). Selected visual design: **Ocean Banner** (see §2).

## 1. Overview

**Yak Shaver Tip of the Day** (`mod_ystipoftheday`) is an installable Joomla 5.x+ module that shows one message ("tip") at a time from a configurable data file, rendered as a horizontal strip spanning the page width. On the site it was designed for (Helix Ultimate template) it sits between the breadcrumbs line and the main content; the actual placement is a normal Joomla module position, configurable per template.

The module is for **logged-in (registered) users only** — enforced via the standard Joomla module access level. Consequence: Joomla's page cache (guest-only) never applies to pages where the module renders, so per-user server-side rendering is safe.

Terminology: "tip" and "message" are used interchangeably; a *category* is a group of tips sharing priority, visibility window, and colors.

## 2. Selected design (Ocean Banner)

- Full-width strip with a 3-stop horizontal gradient background and configurable text color (per category, see §4).
- Left to right: bulb toggle (dark translucent circle), back chevron, tip text (left-aligned), forward chevron, "show all" list icon.
- No "Tip of the day" label. The n/NN counter from the original idea is **dropped completely** (2026-07-03) — it appears neither in the banner nor in the popup, and is not a configuration option.
- **ON icon**: filled lightbulb (looks switched on). **OFF icon**: outline lightbulb with a slash.
- **Collapsed state**: the strip occupies zero vertical height — content below moves up. Only a small rounded tab with the OFF bulb remains, overlaying the top-left corner of the content at the far-left page edge. The tab uses the color scheme of the message that would be shown when expanded.
- **"Show all" popup**: centered dialog listing all *visible* tips as a plain unordered list — no numbers or markers in front, in the same order as the banner rotation (JSON file order within priority). Scrollable, current tip highlighted, click a tip to jump to it. Dismissed via ×, click outside, or Escape. The page behind is NOT dimmed.
- Tip text change uses a short fade animation.

### Default color schemes

`color` format: `[text, gradient-left, gradient-middle, gradient-right]`.

| Use | Text | Gradient |
| --- | --- | --- |
| Normal tips (default) | `#FFFFFF` | `#0b4f6c` → `#14789f` → `#1d94b8` (teal) |
| High-priority warnings | `#FFE066` | `#7A0C0C` → `#B3200E` → `#D95F02` (storm red → burnt orange) |

## 3. Data source

A JSON file (a sample ships with the module, installed as `media/mod_ystipoftheday/data/tips.sample.json`), path configurable in module settings. The file is a single object with a `categories` array; each category groups tips that share a priority, an optional visibility window, and an optional color scheme:

```json
{
  "categories": [
    {
      "priority": 0,
      "tips": ["Smallcraft Warning!"],
      "from": "2026-07-01 00:00:00",
      "to": "2026-07-01 23:59:59",
      "description": "Time-limited high-priority warning, shown before everything else.",
      "color": ["#FFE066", "#7A0C0C", "#B3200E", "#D95F02"]
    },
    {
      "priority": 1,
      "tips": [
        "Always check the weather forecast!",
        "Read the <a href=\"/documents/safety-guidelines\">safety guidelines</a> before your first trip."
      ]
    },
    {
      "priority": -1,
      "tips": ["A retired tip kept in the file for later reuse."]
    }
  ]
}
```

- `priority` (required): `-1` = hidden everywhere (banner and popup); `0` = shown first, `1` = second, etc. Multiple categories may share a priority; file order is kept within a priority level. Priority only impacts order, visibility, and colour — it does not change the rotation mechanics.
- `tips` (required): one or more strings, each a single banner message, rotated in file order within the category. Entries may contain a limited subset of formatting HTML — **v1: only `<a>` elements referring to internal documents**, enforced server-side per the contract below.
- `from` / `to` (optional, `YYYY-MM-DD HH:MM:SS`): visibility window for the whole category, evaluated in the **server timezone**; either bound may be given alone.
- `description` (optional): free-text note for file maintainers; ignored by the module.
- `color` (optional): text color + three gradient stops (see §2); falls back to the default teal scheme.

### Tip HTML contract (v1 security boundary)

Sanitization is applied server-side (PHP) before output and covers every place tip text renders (banner and popup). Joomla's built-in sanitization is checked during implementation, but the module enforces this contract itself:

- Allowed tag: `<a>` only.
- Allowed attributes: `href`, and optionally `title`. Everything else — event handlers, `style`, `target`, `class`, `data-*` — is stripped.
- Allowed `href` values: site-root-relative internal URLs only — must start with `/` and not `//`. Anything with a scheme (`javascript:`, `data:`, `http(s)://`), protocol-relative URLs, and external absolute URLs is rejected.
- Any other tag, disallowed attribute, or rejected `href`: the tag is stripped and its text content kept — the tip itself still displays.

### Data validation

Applied by PHP when loading the file; problems are logged to the Joomla log and never surface to visitors:

- `priority` must be an integer; otherwise the category is skipped.
- `tips` must be a non-empty array of non-empty strings; invalid entries are skipped, and a category left with no valid tips is skipped.
- `from` / `to` must parse as `YYYY-MM-DD HH:MM:SS`; a category with an unparseable date is skipped (fail closed — a mis-typed window must not make a warning show at the wrong time).
- `color` must be exactly four valid CSS hex colors (`#RGB` or `#RRGGBB`); anything else discards the whole `color` value and the default teal scheme applies. Color values reach CSS (custom properties) only after this validation — nothing else from the data file is ever emitted into styles, so there is no CSS injection surface.
- Unknown extra fields are ignored.

### File location and fresh-install behavior

The file path is a module configuration parameter; the default location follows the Joomla module assets convention (module media folder: `media/mod_ystipoftheday/data/tips.json`). In v1 the file is uploaded/changed manually.

**Fresh install (decision 2026-07-03): the module renders nothing until configured.** The package ships a format example only — package path `media/data/tips.sample.json`, installed under the Joomla root as `media/mod_ystipoftheday/data/tips.sample.json` once the manifest's media destination is applied; no file is installed at the default data path. A missing or unreadable data file behaves like an empty visible list (§4.1.3) — no output, no error shown to visitors. To evaluate the module, point the data-path parameter at the installed sample (`media/mod_ystipoftheday/data/tips.sample.json`) or upload a real file.

## 4. Behavior requirements

- 4.1. Visibility and ordering
  - 4.1.1. A tip is visible iff its category priority ≥ 0 **and** the current time is within the category's `from`/`to` window (when present). Windows are evaluated in the **server timezone**.
  - 4.1.2. Visible tips are ordered by category priority ascending, keeping file order within a category.
  - 4.1.3. If there are **no visible tips, the module renders nothing at all** (no strip, no tab).

- 4.2. Rotation
  - 4.2.1. Cadence is configurable: **daily or weekly**. At each cadence boundary the "current" tip advances to the next visible tip. Cadence boundaries are evaluated in the **server timezone**: PHP computes the current period identifier at render time (daily → `YYYY-MM-DD`, weekly → ISO week `YYYY-Www`) and embeds it in the page. JS never derives periods from the browser clock — it only compares the embedded period with the stored one, so users in different timezones all rotate on the server's boundary. Consequence: rotation is evaluated on page load; an already-open page does not rotate mid-session.
  - 4.2.2. Rotation **continues from the currently shown tip** — if the user navigated back/forward, the next rotation continues from where the user left the pointer, not from a computed schedule position.
  - 4.2.3. Rotation simply walks the visible list in its priority order: after the last visible tip of a priority level, it proceeds to the next lower-priority (higher number) level; e.g. once a warning was shown it rotates to the next warning, or to the next lower-priority message. Priority only impacts order, visibility, and colour (when provided) — it does not change the rotation mechanics.
  - 4.2.4. **A rotation reset is triggered when either of two detection values changes** — the pointer returns to the first visible tip and "seen" tracking is cleared:
    - `fp`, the cheap whole-file fingerprint: **mtime + size**. No whole-file content hash is computed.
    - `listFp`, the visible-list signature (§4.5.1): a content signature of the *rendered* visible list, so it also catches changes the file fingerprint misses — a `from`/`to` window opening or closing with no file change, and same-size mtime-preserving edits to currently visible tips or colors.

    Accepted blind spot (decision 2026-07-03): a same-size, mtime-preserving edit that does **not** affect the current visible list (e.g. to a hidden or windowed-out category) goes undetected until it affects the visible list, if ever — harmless, since it changes nothing that renders; re-uploading or touching the file forces detection.
  - 4.2.5. **Missed periods advance once** (decision 2026-07-03): if one or more cadence boundaries pass between a user's visits, the pointer advances a single step on the next page load — there is no catch-up by the number of elapsed periods. A returning user sees one new tip, and no tips are silently skipped.

- 4.3. Collapse / expand
  - 4.3.1. The bulb icon toggles collapse/expand and reflects the state (filled = ON/expanded, slashed outline = OFF/collapsed).
  - 4.3.2. Collapsed state persists for the user across visits.
  - 4.3.3. When a **new** tip arrives (cadence rotation or file change), a collapsed banner automatically turns back ON (expands). This auto-expand is configurable On/Off.
  - 4.3.4. Once **all** visible messages have been shown to a user and the user has switched the banner OFF, it stays OFF until a file change / rotation reset introduces something new.
- 4.4. Navigation
  - 4.4.1. Back/forward controls step through visible tips (wrap-around), positioned to the left/right of the tip text.
  - 4.4.2. "Show all" opens the popup described in §2; hidden tips never appear in it. Items are shown without numbering, in the JSON/priority order.

- 4.5. State tracking
  - 4.5.1. **Decision (2026-07-03): localStorage.** A single JSON entry per module instance under the key **`mod_ystipoftheday:<moduleId>`** (the Joomla module id, rendered into the template — multiple instances never share state), no server-side state, no database. PHP embeds the visible tip list, the data-file fingerprint, the visible-list signature, the current cadence period (§4.2.1), and config; JS owns the state lifecycle. State shape:

    ```json
    {
      "fp": "1719936000-4821",   // data-file fingerprint (mtime + size), §4.2.4
      "listFp": "a1b2c3d4",      // visible-list signature (see below)
      "idx": 4,                  // current pointer (survives back/forward clicks)
      "collapsed": true,
      "seen": [0, 1, 2, 4],      // indices shown so far
      "period": "2026-W27"       // last cadence period applied
    }
    ```

    The **visible-list signature** (`listFp`) is computed by PHP from the ordered visible tips plus their presentation metadata (per-category colors), *after* validation (§3), HTML sanitization, and color fallback — it signs exactly what renders. Because `idx` and `seen` are indices into the visible list, they are only meaningful while that list is unchanged — and visibility windows can change the list without any file change (a windowed warning appears at noon and shifts every index; an expired category drops out and leaves `idx` dangling). Any `listFp` mismatch therefore triggers the same reset as a file change (§4.2.4).

    Lifecycle (in this order):

    1. **Empty visible list** → the module renders nothing (§4.1.3); stored state is left untouched.
    2. **Initialization / reset** — no stored state, unparseable stored JSON, `fp` mismatch, or `listFp` mismatch → `idx = 0`, `seen = [0]`, `period` = the embedded period; `collapsed` = `false` when auto-expand is ON, otherwise the previously stored `collapsed` value (or `false` if none) — per §4.3.3 a reset counts as a new tip arriving.
    3. **Cadence advance** — applied only to a state accepted as valid in step 2: embedded period ≠ stored `period` → advance the pointer **once** (§4.2.5), mark it seen, auto-expand (§4.3.3), store the embedded period.
    4. **Stay hidden** — `seen` covers the whole visible list + collapsed → stays hidden until a reset introduces something new (§4.3.4).

    Accepted trade-offs: state is per browser/device (a member's phone and laptop rotate independently); clearing site data resets the state. The JS persistence functions should be kept swappable so a later move to per-account storage (`#__user_profiles` via com_ajax) stays cheap.

  - 4.5.2. The initial banner state must be decided before first paint (early inline script or render-hidden-then-show) so a collapsed banner does not flash open on load.

## 5. Module configuration (Joomla params)

Confirmed 2026-07-03:

- Data file path (default: the module media folder per Joomla convention, `media/mod_ystipoftheday/data/tips.json`); the file is uploaded/changed manually in v1 and is **not** created at install — a fresh install renders nothing until the file exists or the path is re-pointed (see §3).
- Rotation cadence: daily / weekly (default: **daily**).
- Auto-expand on new tip: on / off (default: **ON**).
- Standard Joomla: module position, published state, access level, menu assignment.

The n/NN counter is not a parameter — the feature was dropped (see §2).

## 6. Non-functional

- Joomla 5.x+ (production site runs **Joomla 5.4.6**), PHP 8.1+; follow the Joomla 5 module structure (namespaced, service provider).
- No database schema changes.
- Must behave sensibly with Joomla page caching (interacts with the state-tracking decision — likely client-side rendering of state-dependent parts).
- Accessibility: buttons with titles/aria labels, `aria-expanded` on the toggle, keyboard-dismissable popup.
- Assets (CSS/JS) served via Joomla Web Asset Manager; styles must not leak into the template (`ystip-` prefix).

## 7. Open questions

1. ~~Shown/not-shown state tracking mechanism~~ — **resolved 2026-07-03: localStorage** (see §4.5.1). Alternatives considered: compact cookie (server-readable), `#__user_profiles` key/value via com_ajax (per-account, cross-device). Persistence layer to be kept swappable.
2. ~~Where rotation is computed~~ — **resolved 2026-07-03: client-side (JS)**, following from (1). PHP only loads/filters/embeds data, fingerprint, visible-list signature, current cadence period, and config.
3. ~~Timezone~~ — **resolved 2026-07-03: server timezone** (not client) for both `from`/`to` windows and cadence boundaries. PHP computes and embeds the current period identifier; JS never uses the browser clock for periods (§4.2.1).
4. ~~Allowed HTML subset~~ — **resolved 2026-07-03: only `<a>` elements referring to internal documents**, with the exact validation contract specified in §3 (Tip HTML contract). What Joomla sanitizes automatically is still checked during implementation, but the module enforces the contract itself.
5. ~~Cadence vs priorities~~ — **resolved 2026-07-03: priority only impacts order, visibility, and colour (when provided); it does not impact rotation as such.** Rotation simply walks the visible, priority-ordered list (§4.2.3).
6. ~~Editing workflow~~ — **resolved 2026-07-03 for v1: the file path is provided in the module configuration**, defaulting to the conventional Joomla module assets location (module media folder). The file may be uploaded/changed manually. Admin UI remains out of scope for v1.
7. ~~Fingerprint contract~~ (execution plan review v1 finding 3; wording reconciled per review v3 finding 1) — **resolved 2026-07-03**: the whole-file `fp` is **mtime + size** (no whole-file content hash); the `listFp` content signature of the rendered visible list catches what `fp` misses, so the only accepted blind spot is an edit that never affects the visible list (§4.2.4).
8. ~~Fresh-install behavior~~ (execution plan review v1, finding 4) — **resolved 2026-07-03: render nothing until configured**; only `tips.sample.json` ships, nothing is installed at the default data path (§3).
9. ~~State-lifecycle edge cases and input validation~~ (execution plan review v2) — **resolved 2026-07-03**: visible-list signature `listFp` guards index-based state against window-driven list changes (§4.5.1); explicit initialization/reset path before any cadence logic (§4.5.1); missed cadence periods advance once, no catch-up (§4.2.5); localStorage key `mod_ystipoftheday:<moduleId>` (§4.5.1); data-validation contract incl. strict 4×hex color validation (§3).
