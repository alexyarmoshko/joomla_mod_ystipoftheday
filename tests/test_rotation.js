/**
 * Standalone test harness for the Phase 4 rotation state machine.
 * Exercises the pure, DOM-free core of media/js/ystipoftheday.js
 * (resolveState / isValidStored / sanitizeSeen) against the §4.5.1 lifecycle.
 * Run with: node tests/test_rotation.js. No browser or Joomla is needed.
 */

'use strict';

var rotation = require('../media/js/ystipoftheday.js');
var resolveState = rotation.resolveState;
var isValidStored = rotation.isValidStored;
var sanitizeSeen = rotation.sanitizeSeen;

var failures = 0;
var checks = 0;

function check(name, ok, detail) {
    checks++;
    if (!ok) {
        failures++;
        console.log('FAIL: ' + name + (detail ? ' — ' + detail : ''));
    } else {
        console.log('ok:   ' + name);
    }
}

// n tips, all default color; only the count matters to the state machine.
function opts(overrides) {
    var count = overrides && typeof overrides.count === 'number' ? overrides.count : 3;
    var tips = [];
    for (var i = 0; i < count; i++) {
        tips.push({ html: 'tip ' + i, color: ['#FFFFFF', '#0b4f6c', '#14789f', '#1d94b8'] });
    }
    var o = {
        moduleId: 152,
        cadence: 'daily',
        autoExpand: true,
        fp: '1000-500',
        listFp: 'aaaaaaaaaaaaaaaa',
        period: '2026-07-04',
        tips: tips
    };
    if (overrides) {
        for (var k in overrides) {
            if (k !== 'count') { o[k] = overrides[k]; }
        }
    }
    return o;
}

function stored(overrides) {
    var s = {
        fp: '1000-500',
        listFp: 'aaaaaaaaaaaaaaaa',
        idx: 1,
        collapsed: false,
        seen: [0, 1],
        period: '2026-07-04'
    };
    if (overrides) {
        for (var k in overrides) { s[k] = overrides[k]; }
    }
    return s;
}

function js(v) { return JSON.stringify(v); }

// --- isValidStored -----------------------------------------------------------

check('valid stored accepted', isValidStored(stored(), 3) === true);
check('idx out of range rejected', isValidStored(stored({ idx: 3 }), 3) === false);
check('negative idx rejected', isValidStored(stored({ idx: -1 }), 3) === false);
check('non-integer idx rejected', isValidStored(stored({ idx: 1.5 }), 3) === false);
check('missing collapsed rejected', isValidStored({ fp: 'a', listFp: 'b', period: 'p', idx: 0, seen: [] }, 3) === false);
check('seen not array rejected', isValidStored(stored({ seen: 'nope' }), 3) === false);
check('null rejected', isValidStored(null, 3) === false);

// --- sanitizeSeen ------------------------------------------------------------

check('sanitizeSeen dedupes + drops out-of-range', js(sanitizeSeen([0, 0, 1, 5, -1, 2.5, 2], 3)) === js([0, 1, 2]));
check('sanitizeSeen of garbage -> empty', js(sanitizeSeen('x', 3)) === js([]));

// --- 1. first visit (no stored) -> reset, auto-expand ON ---------------------

var r = resolveState(opts(), null);
check('first visit resets to idx 0', r.state.idx === 0 && js(r.state.seen) === js([0]));
check('first visit adopts embedded period', r.state.period === '2026-07-04');
check('first visit expands (auto-expand ON)', r.state.collapsed === false);
check('first visit marked changed', r.changed === true);

// --- 2. first visit, auto-expand OFF, no prior collapsed ---------------------

r = resolveState(opts({ autoExpand: false }), null);
check('first visit off + no prior -> expanded default', r.state.collapsed === false);

// --- 3. valid state, same period -> no change --------------------------------

r = resolveState(opts(), stored({ idx: 2, collapsed: true, seen: [0, 1, 2] }));
check('unchanged: idx preserved', r.state.idx === 2);
check('unchanged: collapsed preserved', r.state.collapsed === true);
check('unchanged: not flagged changed', r.changed === false);

// --- 4. fp mismatch -> reset -------------------------------------------------

r = resolveState(opts(), stored({ fp: 'OLD', idx: 2, seen: [0, 1, 2] }));
check('fp mismatch resets pointer', r.state.idx === 0 && js(r.state.seen) === js([0]) && r.changed === true);

// fp mismatch + auto-expand OFF keeps the prior collapsed value
r = resolveState(opts({ autoExpand: false }), stored({ fp: 'OLD', collapsed: true }));
check('reset off keeps prior collapsed', r.state.collapsed === true);

// fp mismatch + auto-expand ON re-expands (reset = new tip, §4.3.3)
r = resolveState(opts(), stored({ fp: 'OLD', collapsed: true }));
check('reset on re-expands', r.state.collapsed === false);

// --- 5. listFp mismatch -> reset ---------------------------------------------

r = resolveState(opts(), stored({ listFp: 'OLD', idx: 2, seen: [0, 1, 2] }));
check('listFp mismatch resets', r.state.idx === 0 && r.changed === true);

// --- 6. cadence advance (once) -----------------------------------------------

r = resolveState(opts({ period: '2026-07-05' }), stored({ idx: 1, seen: [0, 1] }));
check('advance steps idx +1', r.state.idx === 2);
check('advance marks new idx seen', js(r.state.seen) === js([0, 1, 2]));
check('advance adopts new period', r.state.period === '2026-07-05');
check('advance flagged changed', r.changed === true);

// --- 7. advance wraps priority-ordered list ----------------------------------

r = resolveState(opts({ period: '2026-07-05' }), stored({ idx: 2, seen: [0, 1, 2] }));
check('advance wraps last -> first', r.state.idx === 0);

// --- 8. missed periods advance only once (§4.2.5) ----------------------------

r = resolveState(opts({ period: '2026-07-20' }), stored({ idx: 0, period: '2026-07-01', seen: [0] }));
check('many missed periods -> single step', r.state.idx === 1);

// --- 9. all-seen + OFF stays OFF on advance (§4.3.4) --------------------------

r = resolveState(opts({ period: '2026-07-05' }), stored({ idx: 2, collapsed: true, seen: [0, 1, 2] }));
check('all-seen + OFF stays OFF', r.state.collapsed === true);
check('all-seen + OFF still rotates idx', r.state.idx === 0);

// --- 10. not-all-seen + OFF + auto-expand ON -> expands -----------------------

r = resolveState(opts({ period: '2026-07-05' }), stored({ idx: 0, collapsed: true, seen: [0] }));
check('unseen remaining re-expands on advance', r.state.collapsed === false);

// advancing onto the LAST unseen tip still expands ("all seen" is evaluated
// before this step marks it seen)
r = resolveState(opts({ period: '2026-07-05' }), stored({ idx: 1, collapsed: true, seen: [0, 1] }));
check('advance onto last unseen expands', r.state.collapsed === false && js(r.state.seen) === js([0, 1, 2]));

// --- 11. advance with auto-expand OFF keeps collapsed ------------------------

r = resolveState(opts({ autoExpand: false, period: '2026-07-05' }), stored({ idx: 0, collapsed: true, seen: [0] }));
check('advance off keeps collapsed', r.state.collapsed === true && r.state.idx === 1);

// --- 12. invalid / dangling stored state -> reset ----------------------------

r = resolveState(opts(), { garbage: true });
check('garbage stored -> reset', r.state.idx === 0 && js(r.state.seen) === js([0]) && r.changed === true);

r = resolveState(opts({ count: 2 }), stored({ idx: 4, seen: [0, 1] }));
check('dangling idx (list shrank) -> reset', r.state.idx === 0 && r.changed === true);

// --- 13. seen is sanitized when a valid state passes through -----------------

r = resolveState(opts(), stored({ idx: 1, seen: [0, 0, 1, 9, 1] }));
check('seen sanitized on valid passthrough', js(r.state.seen) === js([0, 1]));
check('sanitized seen forces a persist', r.changed === true);

// a clean valid state is NOT rewritten (no needless localStorage churn)
r = resolveState(opts(), stored({ idx: 1, seen: [0, 1] }));
check('clean seen -> no persist', r.changed === false);

console.log('\n' + checks + ' checks, ' + failures + ' failures');
process.exit(failures === 0 ? 0 : 1);
