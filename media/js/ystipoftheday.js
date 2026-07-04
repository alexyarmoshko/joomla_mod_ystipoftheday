/**
 * mod_ystipoftheday — rotation and state (Phase 4).
 *
 * Implements the client-side rotation and the localStorage state lifecycle
 * described in REQUIREMENTS.md §4.2 and §4.5.1. PHP loads, validates and
 * filters the data and embeds an options payload (visible tip list, file
 * fingerprint `fp`, visible-list signature `listFp`, the server-computed
 * cadence `period`, and config); this script owns the state machine.
 *
 * The state machine is kept pure and free of the DOM (resolveState /
 * isValidStored / sanitizeSeen) so it can be unit-tested under Node
 * (tests/test_rotation.js) — the DOM wiring only runs in a browser.
 *
 * The browser clock is never used to derive periods (§4.2.1): the script only
 * compares the embedded `period` against the stored one, so users in any
 * timezone rotate on the server's boundary.
 *
 * Persistence is isolated behind createStorage() so a later move to
 * per-account storage (com_ajax) stays cheap (§4.5.1).
 */
(function (global) {
    'use strict';

    var KEY_PREFIX = 'mod_ystipoftheday:';

    // -- state machine (pure, DOM-free) --------------------------------------

    /**
     * A stored state is usable only if every field has the expected type and
     * `idx` is a valid index into the current visible list — a dangling index
     * (e.g. from a shrunk list) forces a reset. Any listFp change is caught by
     * the caller, but this guards the shape and range regardless.
     */
    function isValidStored(state, count) {
        return !!state && typeof state === 'object'
            && typeof state.fp === 'string'
            && typeof state.listFp === 'string'
            && typeof state.period === 'string'
            && typeof state.collapsed === 'boolean'
            && typeof state.idx === 'number' && state.idx === Math.floor(state.idx)
            && state.idx >= 0 && state.idx < count
            && Array.isArray(state.seen);
    }

    /**
     * Reduces a stored `seen` array to unique, in-range integer indices, so a
     * tampered or stale entry can never dangle or double-count.
     */
    function sanitizeSeen(seen, count) {
        var out = [];

        if (Array.isArray(seen)) {
            for (var i = 0; i < seen.length; i++) {
                var v = seen[i];

                if (typeof v === 'number' && v === Math.floor(v)
                    && v >= 0 && v < count && out.indexOf(v) === -1) {
                    out.push(v);
                }
            }
        }

        return out;
    }

    /**
     * The §4.5.1 lifecycle, in order. Returns the live state plus a `changed`
     * flag telling the caller whether it must be persisted.
     *
     * 1. Empty visible list is handled before we get here (no JS runs).
     * 2. Initialization / reset — no/invalid stored state or fp/listFp
     *    mismatch: idx = 0, seen = [0], embedded period; collapsed honours the
     *    auto-expand setting (a reset counts as a new tip arriving, §4.3.3).
     * 3. Cadence advance — only from an accepted valid state: embedded period
     *    differs from the stored one, advance the pointer once (§4.2.5),
     *    priority-ordered wrap (§4.2.3), mark it seen, auto-expand (§4.3.3).
     * 4. Stay hidden — "all seen + OFF stays OFF" (§4.3.4): the carve-out that
     *    suppresses the step-3 auto-expand when everything has been seen.
     */
    function resolveState(options, stored) {
        var count      = options.tips.length;
        var autoExpand = options.autoExpand === true;

        var needsReset = !isValidStored(stored, count)
            || stored.fp !== options.fp
            || stored.listFp !== options.listFp;

        if (needsReset) {
            var prevCollapsed = (stored && typeof stored.collapsed === 'boolean')
                ? stored.collapsed
                : false;

            return {
                state: {
                    fp:        options.fp,
                    listFp:    options.listFp,
                    idx:       0,
                    collapsed: autoExpand ? false : prevCollapsed,
                    seen:      [0],
                    period:    options.period
                },
                changed: true
            };
        }

        var seen = sanitizeSeen(stored.seen, count);

        var state = {
            fp:        stored.fp,
            listFp:    stored.listFp,
            idx:       stored.idx,
            collapsed: stored.collapsed,
            seen:      seen,
            period:    stored.period
        };

        // A valid state whose seen array had to be cleaned (duplicates or
        // out-of-range indices, e.g. from tampering) is persisted so the
        // corruption does not linger in localStorage across loads.
        var changed = seen.length !== (Array.isArray(stored.seen) ? stored.seen.length : 0);

        if (state.period !== options.period) {
            // "all seen" must be evaluated BEFORE this advance marks the new
            // index seen, otherwise a wrap onto the last unseen tip would look
            // fully-seen and wrongly suppress its auto-expand.
            var allSeenBefore = seen.length >= count;

            state.idx = (state.idx + 1) % count;

            if (seen.indexOf(state.idx) === -1) {
                seen.push(state.idx);
            }

            state.period = options.period;

            // §4.3.3 auto-expand on a new tip, except the §4.3.4 carve-out:
            // once everything has been seen and the user switched OFF, a
            // rotation onto already-seen content leaves it OFF.
            if (autoExpand && !(allSeenBefore && state.collapsed)) {
                state.collapsed = false;
            }

            changed = true;
        }

        return { state: state, changed: changed };
    }

    // -- persistence (swappable) ---------------------------------------------

    /**
     * localStorage-backed store keyed per module instance. Falls back to an
     * in-memory map when localStorage is unavailable or throws (Safari private
     * mode, quota) so the current page still rotates — only cross-visit
     * persistence is lost in that case.
     */
    function createStorage() {
        var memory  = {};
        var backing = null;

        try {
            backing = global.localStorage;
            var probe = KEY_PREFIX + '__probe__';
            backing.setItem(probe, '1');
            backing.removeItem(probe);
        } catch (e) {
            backing = null;
        }

        return {
            read: function (moduleId) {
                var key = KEY_PREFIX + moduleId;
                var raw;

                try {
                    raw = backing ? backing.getItem(key) : memory[key];
                } catch (e) {
                    raw = memory[key];
                }

                if (raw == null) {
                    return null;
                }

                try {
                    return JSON.parse(raw);
                } catch (e) {
                    return null;
                }
            },
            write: function (moduleId, state) {
                var key = KEY_PREFIX + moduleId;
                var raw = JSON.stringify(state);

                try {
                    if (backing) {
                        backing.setItem(key, raw);
                    } else {
                        memory[key] = raw;
                    }
                } catch (e) {
                    memory[key] = raw;
                }
            }
        };
    }

    // -- DOM rendering -------------------------------------------------------

    /**
     * Applies a validated color scheme [text, grad-left, grad-mid, grad-right]
     * to the root as CSS custom properties. Values come only from the
     * PHP-validated payload (REQUIREMENTS.md §3) — no raw file data reaches CSS.
     */
    function applyColors(root, color) {
        if (!Array.isArray(color) || color.length !== 4) {
            return;
        }

        root.style.setProperty('--ystip-text', color[0]);
        root.style.setProperty('--ystip-grad-left', color[1]);
        root.style.setProperty('--ystip-grad-mid', color[2]);
        root.style.setProperty('--ystip-grad-right', color[3]);
    }

    /**
     * Reflects the collapsed flag: the banner and the corner tab are mutually
     * exclusive, and the toggle's aria-expanded tracks the state. The visual
     * polish (zero-height collapse, tab placement) is Phase 5 CSS; here the
     * hidden attribute keeps it functional.
     */
    function applyCollapsed(ui, collapsed) {
        if (ui.banner) {
            ui.banner.hidden = collapsed;
        }

        if (ui.tab) {
            ui.tab.hidden = !collapsed;
        }

        if (ui.toggle) {
            ui.toggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        }

        ui.root.classList.toggle('ystip-is-collapsed', collapsed);
    }

    /**
     * Restarts the short fade on the tip text (REQUIREMENTS.md §2). Removing the
     * class, forcing a reflow, then re-adding it retriggers the CSS animation
     * even when the same element animates back-to-back. CSS gates the animation
     * behind prefers-reduced-motion, so this is a no-op visually for users who
     * asked to reduce motion.
     */
    function fadeText(el) {
        if (!el) {
            return;
        }

        el.classList.remove('ystip-fade');
        void el.offsetWidth;
        el.classList.add('ystip-fade');
    }

    /**
     * Renders the tip at the given index: banner text, color scheme, and the
     * "current" highlight in the popup list. `animate` triggers the fade — set
     * for user navigation / jumps, left off for the initial paint so the banner
     * does not fade in on load.
     */
    function showTip(ui, idx, animate) {
        var tip = ui.options.tips[idx];

        if (!tip) {
            return;
        }

        // tip.html is already sanitized server-side (REQUIREMENTS.md §3), so it
        // is assigned as-is — the same HTML the template emits.
        ui.text.innerHTML = tip.html;
        applyColors(ui.root, tip.color);

        if (animate) {
            fadeText(ui.text);
        }

        for (var i = 0; i < ui.popupItems.length; i++) {
            var item    = ui.popupItems[i];
            var itemIdx = parseInt(item.getAttribute('data-ystip-idx'), 10);
            item.classList.toggle('ystip-current', itemIdx === idx);
        }
    }

    // -- interaction wiring --------------------------------------------------

    function initInstance(root, storage) {
        if (root.dataset.ystipInit === 'true') {
            return;
        }

        var optionsEl = root.querySelector('.ystip-options');

        if (!optionsEl) {
            return;
        }

        var options;

        try {
            options = JSON.parse(optionsEl.textContent);
        } catch (e) {
            return;
        }

        if (!options || !Array.isArray(options.tips) || options.tips.length === 0) {
            return;
        }

        root.dataset.ystipInit = 'true';

        var ui = {
            root:       root,
            options:    options,
            banner:     root.querySelector('.ystip-banner'),
            tab:        root.querySelector('.ystip-tab'),
            toggle:     root.querySelector('.ystip-toggle'),
            prev:       root.querySelector('.ystip-prev'),
            next:       root.querySelector('.ystip-next'),
            showall:    root.querySelector('.ystip-showall'),
            text:       root.querySelector('.ystip-text'),
            popup:      root.querySelector('.ystip-popup'),
            popupClose: root.querySelector('.ystip-popup-close'),
            popupItems: root.querySelectorAll('.ystip-popup-item')
        };

        var resolved = resolveState(options, storage.read(options.moduleId));
        var state    = resolved.state;

        if (resolved.changed) {
            storage.write(options.moduleId, state);
        }

        applyCollapsed(ui, state.collapsed);
        showTip(ui, state.idx);

        wireEvents(ui, state, storage);
    }

    function wireEvents(ui, state, storage) {
        var count = ui.options.tips.length;

        function persist() {
            storage.write(ui.options.moduleId, state);
        }

        function markSeen(idx) {
            if (state.seen.indexOf(idx) === -1) {
                state.seen.push(idx);
            }
        }

        // Navigation steps the visible list with wrap-around (§4.4.1); it moves
        // the pointer the next rotation continues from (§4.2.2) but never
        // touches the period or the collapsed flag.
        function step(delta) {
            state.idx = (state.idx + delta + count) % count;
            markSeen(state.idx);
            showTip(ui, state.idx, true);
            persist();
        }

        function setCollapsed(collapsed) {
            state.collapsed = collapsed;
            applyCollapsed(ui, collapsed);
            persist();

            // Keep focus on a visible control when the active one is hidden.
            if (collapsed) {
                if (ui.tab) {
                    ui.tab.focus();
                }
            } else if (ui.toggle) {
                ui.toggle.focus();
            }
        }

        if (ui.toggle) {
            ui.toggle.addEventListener('click', function () {
                setCollapsed(true);
            });
        }

        if (ui.tab) {
            ui.tab.addEventListener('click', function () {
                setCollapsed(false);
            });
        }

        if (ui.prev) {
            ui.prev.addEventListener('click', function () {
                step(-1);
            });
        }

        if (ui.next) {
            ui.next.addEventListener('click', function () {
                step(1);
            });
        }

        wirePopup(ui, state, markSeen, showTip, persist);
    }

    function wirePopup(ui, state, markSeen, render, persist) {
        if (!ui.popup) {
            return;
        }

        var onKey   = null;
        var onOuter = null;

        function close() {
            if (ui.popup.hidden) {
                return;
            }

            ui.popup.hidden = true;

            if (onKey) {
                global.document.removeEventListener('keydown', onKey);
                onKey = null;
            }

            if (onOuter) {
                global.document.removeEventListener('mousedown', onOuter);
                onOuter = null;
            }

            if (ui.showall) {
                ui.showall.setAttribute('aria-expanded', 'false');
                ui.showall.focus();
            }
        }

        function open() {
            // Idempotent: a repeat click on the trigger while the popup is open
            // must not stack a second pair of document listeners.
            if (!ui.popup.hidden) {
                return;
            }

            ui.popup.hidden = false;

            if (ui.showall) {
                ui.showall.setAttribute('aria-expanded', 'true');
            }

            if (ui.popupClose) {
                ui.popupClose.focus();
            }

            onKey = function (e) {
                if (e.key === 'Escape' || e.key === 'Esc') {
                    close();
                }
            };

            // The page behind the popup is not dimmed (§2); dismiss on any
            // click that lands outside the popup and the trigger.
            onOuter = function (e) {
                if (!ui.popup.contains(e.target)
                    && (!ui.showall || !ui.showall.contains(e.target))) {
                    close();
                }
            };

            global.document.addEventListener('keydown', onKey);

            // Defer so the click that opened the popup does not immediately
            // close it.
            global.setTimeout(function () {
                global.document.addEventListener('mousedown', onOuter);
            }, 0);
        }

        if (ui.showall) {
            ui.showall.addEventListener('click', open);
        }

        if (ui.popupClose) {
            ui.popupClose.addEventListener('click', close);
        }

        for (var i = 0; i < ui.popupItems.length; i++) {
            (function (item) {
                item.addEventListener('click', function (e) {
                    // A tip may carry an internal <a> link; let a click on the
                    // link navigate instead of hijacking it as a jump.
                    if (e.target.closest && e.target.closest('a')) {
                        return;
                    }

                    var idx = Number(item.getAttribute('data-ystip-idx'));

                    if (!Number.isInteger(idx) || idx < 0 || idx >= ui.options.tips.length) {
                        return;
                    }

                    state.idx = idx;
                    markSeen(idx);
                    render(ui, idx, true);
                    persist();
                    close();
                });
            })(ui.popupItems[i]);
        }
    }

    function boot() {
        var storage = createStorage();
        var roots   = global.document.querySelectorAll('[data-ystip-module]');

        for (var i = 0; i < roots.length; i++) {
            try {
                initInstance(roots[i], storage);
            } catch (e) {
                // A single broken instance must not take down the others.
            }
        }
    }

    // Export the pure state machine for Node tests; otherwise bootstrap in the
    // browser (the asset is loaded deferred, so the DOM is ready).
    if (typeof module !== 'undefined' && module.exports) {
        module.exports = {
            resolveState:  resolveState,
            isValidStored: isValidStored,
            sanitizeSeen:  sanitizeSeen
        };
    } else if (typeof global.document !== 'undefined') {
        if (global.document.readyState === 'loading') {
            global.document.addEventListener('DOMContentLoaded', boot);
        } else {
            boot();
        }
    }
})(typeof window !== 'undefined' ? window : this);
