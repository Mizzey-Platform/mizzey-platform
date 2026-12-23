/**
 * The phone's section links (specs/069 slice 2): the rail scrolls sideways, so the current pill is brought into view
 * when the page opens, and a pill that takes the keyboard focus while partly hidden is scrolled whole into view.
 * Without script the rail still scrolls by hand. Reached in place (specs/071 FR-025) the layer puts the new page's rail
 * where the last one was scrolled to, with its current pill in view, before it is drawn (navigation/swap.js).
 *
 * Where the rail runs past the edge, the edge cuts a pill's words, so that it reads as one that can be swiped (specs/086
 * FR-015): the pills' side padding is the first of PADS that does it, or stays as drawn.
 */
(() => {
const RAIL = '.mizzey-account-nav__links';
const PADS = [16, 14, 18, 12, 20];
/** So much of the words shows; where no padding gives the first, the second (the current pill's heavier letters take a few px). */
const SHOWS = [24, 20];
const HIDES = 8;
/** How long the rail stands still, in ms, before its padding may change. */
const STILL = 200;

/** The rail on the screen: the Overview has a second one, hidden. */
const shown = () => [...document.querySelectorAll(RAIL)].find((rail) => rail.getClientRects().length);

/** How far the rail has to scroll (only the rail, never the page) so the whole pill shows, with the rail's own padding. */
function away(pill, rail) {
    const box = rail.getBoundingClientRect();
    const its = pill.getBoundingClientRect();
    const pad = parseFloat(getComputedStyle(rail).scrollPaddingInlineStart) || 0;
    const left = its.left - box.left - pad;
    const by = left < 0 ? left : Math.max(its.right - box.right + pad, 0);
    return Math.abs(by) < 1 ? 0 : by;
}

function reveal(pill, instant) {
    const rail = pill.closest(RAIL);
    const by = away(pill, rail);
    if (by) {
        const still = instant || matchMedia('(prefers-reduced-motion: reduce)').matches;
        rail.scrollBy({ left: by, behavior: still ? 'instant' : 'smooth' });
    }
}

/** The padding for this rail, from the widths of its words: '' where it fits, is not a phone's, or none cuts a pill. */
function padding(rail) {
    const pills = [...rail.querySelectorAll('a')].filter((pill) => pill.getClientRects().length);
    if (!pills.length || matchMedia('(min-width: 1024px)').matches) { return ''; }
    // The item's own width: a pressed pill is drawn smaller than it is.
    const words = pills.map((pill) => parseFloat(getComputedStyle(pill.parentElement).width) - 2 * parseFloat(getComputedStyle(pill).paddingInlineStart));
    const gap = parseFloat(getComputedStyle(rail.firstElementChild).columnGap) || 0;
    const start = parseFloat(getComputedStyle(rail).paddingInlineStart);
    const edge = rail.getBoundingClientRect().width;
    if (words.reduce((sum, width) => sum + width + 2 * PADS[0] + gap, 2 * start - gap) <= edge) { return ''; }
    const cut = (pad, least) => {
        let from = start + pad;
        return words.findIndex((width) => {
            const shows = edge - from;
            from += width + 2 * pad + gap;
            return shows >= least && width - shows >= HIDES;
        });
    };
    // The current pill shows whole at rest, so the pill that is cut is one after it; where none is, the rail rests
    // scrolled, and its start is what the padding is for.
    const current = pills.findIndex((pill) => pill.matches('[aria-current]'));
    const first = (least) => PADS.find((pad) => cut(pad, least) > current) ?? PADS.find((pad) => cut(pad, least) >= 0);
    const pad = first(SHOWS[0]) ?? first(SHOWS[1]) ?? PADS[0];
    return pad === PADS[0] ? '' : `${pad}px`;
}

let held = false;
let scrolled = 0;
let later = 0;

/** Set it, unless the rail is under a finger, scrolls or moves (account-morph.js, going.js): then once it stands still. */
function choose() {
    const rail = shown();
    clearTimeout(later);
    if (!rail) { return; }
    if (held || performance.now() - scrolled < STILL || rail.getAnimations().length || rail.querySelector('.is-moving')) {
        later = setTimeout(choose, STILL);
        return;
    }
    const pad = padding(rail);
    if (pad === rail.style.getPropertyValue('--mizzey-nav-pad')) { return; }
    const current = rail.querySelector('[aria-current]');
    const whole = current && !away(current, rail);
    rail.style.setProperty('--mizzey-nav-pad', pad);
    whole && reveal(current, true);
}

/** A rail that is new on the page: its padding, then its current pill, before it is drawn. */
function open(at) {
    const rail = shown();
    if (!rail) { return; }
    held = false;
    scrolled = -STILL;
    choose();
    at === undefined || (rail.scrollLeft = at);
    const current = rail.querySelector('[aria-current]');
    current && reveal(current, true);
}

let left;
document.addEventListener('navigation:before-leave', () => { left = shown()?.scrollLeft; });
document.addEventListener('navigation:swapped', () => open(left));

function mount() {
    const stop = new AbortController();
    const on = (types, does) => types.forEach((type) => document.addEventListener(type, (event) => event.target.closest?.(RAIL) && does(event), { signal: stop.signal, capture: true, passive: true }));
    let rail = shown();
    let swiped = false;
    let width;
    const size = new ResizeObserver(() => {
        const now = rail?.clientWidth;
        now && now !== width && choose();
        width = now || width;
    });
    // A count that comes or goes, and Profile's own answer in place (account.js), which puts a new rail on the page.
    const words = new MutationObserver((changes) => {
        const now = shown();
        if (now && now !== rail) {
            size.disconnect();
            size.observe(rail = now);
            open(now.scrollLeft);
        } else if (changes.some(({ target }) => rail?.contains(target))) {
            choose();
        }
    });
    on(['touchstart'], () => { held = swiped = true; });
    on(['wheel'], () => { swiped = true; });
    on(['touchend', 'touchcancel'], () => { held = false; });
    on(['scroll'], () => { scrolled = performance.now(); });
    on(['focusin'], (event) => event.target.matches(RAIL + ' a') && reveal(event.target, false));
    rail && size.observe(rail);
    words.observe(document.body, { subtree: true, childList: true, characterData: true, attributes: true, attributeFilter: ['hidden'] });
    open();
    // Letters that arrive after the page was drawn change every width. A rail swiped since stays where it is.
    document.fonts?.addEventListener('loadingdone', () => {
        const current = rail?.querySelector('[aria-current]');
        choose();
        current && !swiped && reveal(current, true);
    }, { signal: stop.signal });
    return () => {
        stop.abort();
        size.disconnect();
        words.disconnect();
        clearTimeout(later);
    };
}
(window.inPlaceNavigation = window.inPlaceNavigation || []).push((navigation) => navigation.register('account-hub', { selector: RAIL, mount }));
})();
