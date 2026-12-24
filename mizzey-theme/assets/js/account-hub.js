/**
 * The phone's section links (specs/069 slice 2): the rail scrolls sideways, so the current pill is brought into view
 * when the page opens, and a pill that takes the keyboard focus while partly hidden is scrolled whole into view.
 * Without script the rail still scrolls by hand. Reached in place (specs/071 FR-025) the layer puts the new page's rail
 * where the last one was scrolled to, with its current pill in view, before it is drawn (navigation/swap.js). From one
 * section to another it is the same rail to the eye, so there it glides to the pill from where it stood (specs/086 FR-016).
 *
 * Where the rail runs past the edge, the edge cuts a pill's words, so that it reads as one that can be swiped (specs/086
 * FR-015): the pills' side padding is the one of PADS that does it in the most sections. It stands on the root element, so
 * every section's rail and the loading state's (navigation.css) have the same one, and the pills stand still between them.
 */
(() => {
const RAIL = '.mizzey-account-nav__links';
const PROPERTY = '--mizzey-nav-pad';
const PADS = [16, 14, 18, 12, 20];
/** So much of the words shows: the first before the second, where both cut in as many sections. */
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
    // Without the way the links still have to go inside the rail (account-morph.js).
    const { m41 } = new DOMMatrix(getComputedStyle(rail.firstElementChild).transform);
    const left = its.left - m41 - box.left - pad;
    const by = left < 0 ? left : Math.max(its.right - m41 - box.right + pad, 0);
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

const root = document.documentElement;
/** The rail that the padding was chosen for: its width and its words. */
let chosen = '';
/** The width of every link then, or in the rail opened since: other letters have others, and the padding chosen for those is not kept. */
let wide = '';
const widths = (rail) => [...rail.querySelectorAll('li')].map((item) => item.getBoundingClientRect().width).join();
let fresh = true;

/** The padding for this rail or the loading state's, from the widths of its words: the one there is while they stay the same. */
function padding(rail) {
    const items = [...(rail.matches(RAIL) ? rail.querySelectorAll('li') : rail.children)].filter((item) => item.getClientRects().length);
    const has = parseFloat(root.style.getPropertyValue(PROPERTY));
    const edge = rail.getBoundingClientRect().width;
    const its = [edge, ...items.map((item) => item.textContent.trim())].join();
    if (its === chosen && has) { return has; }
    chosen = its;
    if (!items.length || matchMedia('(min-width: 1024px)').matches) { return PADS[0]; }
    // The item's own width: a pressed pill is drawn smaller than it is.
    const words = items.map((item) => item.getBoundingClientRect().width - 2 * parseFloat(getComputedStyle(item.querySelector('a') || item).paddingInlineStart));
    const gap = parseFloat(getComputedStyle(items[0].parentElement).columnGap) || 0;
    const start = parseFloat(getComputedStyle(rail).paddingInlineStart);
    if (words.reduce((sum, width) => sum + width + 2 * PADS[0] + gap, 2 * start - gap) <= edge) { return PADS[0]; }
    // In how many sections an edge cuts a pill, where the rail rests with that section's pill whole.
    const cuts = (pad, least) => {
        let end = start - gap;
        const at = words.map((width) => {
            const from = end + gap + pad;
            end = from + width + pad;
            return [from, from + width];
        });
        return at.filter(([, to]) => {
            const rest = Math.min(Math.max(to + pad + start - edge, 0), end + start - edge);
            return at.some(([from, till]) => (from <= rest + edge - least && till >= rest + edge + HIDES) || (from <= rest - HIDES && till >= rest + least));
        }).length;
    };
    const worth = (pad) => 9 * cuts(pad, SHOWS[1]) + cuts(pad, SHOWS[0]);
    const first = fresh ? PADS[0] : has || PADS[0];
    fresh = false;
    return [first, ...PADS].reduce((best, pad) => (worth(pad) > worth(best) ? pad : best));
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
    const was = chosen;
    const pad = `${padding(rail)}px`;
    if (pad !== root.style.getPropertyValue(PROPERTY)) {
        const current = rail.querySelector('[aria-current]');
        const whole = current && !away(current, rail);
        root.style.setProperty(PROPERTY, pad);
        whole && reveal(current, true);
    }
    if (was !== chosen) { wide = widths(rail); }
}

/** The rail that the last landing opened. */
let opened;

/** A rail that is new on the page: its padding, then its current pill, before it is drawn, or gliding there. */
function open(at, glides) {
    const rail = shown();
    if (!rail) { return; }
    held = false;
    scrolled = -STILL;
    choose();
    // Another section's link is the bold one here: its widths are no sign of other letters.
    wide = widths(rail);
    at === undefined || (rail.scrollLeft = at);
    const current = rail.querySelector('[aria-current]');
    // Its padding waits until it stands still again.
    glides && (scrolled = performance.now());
    current && reveal(current, !glides);
}

/** A section's own rail, and nothing moves it: the Overview's stands elsewhere, and changes place with it (account-morph.js). */
const settled = (rail) => !!rail?.closest('.mizzey-account-nav') && !rail.getAnimations().length;
let left;
let from;
document.addEventListener('navigation:before-leave', () => {
    const rail = shown();
    left = rail?.scrollLeft;
    from = settled(rail);
});
document.addEventListener('navigation:swapped', () => {
    opened = shown();
    open(left, from && settled(opened));
});
// The first visit from a page without the rail: the loading state's has the padding before it is drawn (navigation/swap.js).
document.addEventListener('navigation:row', ({ detail }) => root.style.setProperty(PROPERTY, `${padding(detail)}px`));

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
    // Only for the keyboard: a rail that moves under a press takes the pill away from the finger.
    on(['focusin'], (event) => event.target.matches(RAIL + ' a:focus-visible') && reveal(event.target, false));
    rail && size.observe(rail);
    words.observe(document.body, { subtree: true, childList: true, characterData: true, attributes: true, attributeFilter: ['hidden'] });
    // The landing opened it, and it may still glide.
    rail && rail === opened ? choose() : open();
    // Letters that arrive after the page was drawn change every width. A rail swiped since stays where it is.
    const letters = () => {
        if (stop.signal.aborted || !rail || widths(rail) === wide) { return; }
        const current = rail.querySelector('[aria-current]');
        chosen = '';
        fresh = true;
        if (!swiped) {
            // Its own scroll is no swipe; and it rests where it would have with these letters from the first.
            scrolled = -STILL;
            rail.scrollLeft = 0;
        }
        choose();
        current && !swiped && reveal(current, true);
    };
    document.fonts?.addEventListener('loadingdone', letters, { signal: stop.signal });
    // Safari never sends that event.
    document.fonts?.status === 'loading' && document.fonts.ready.then(letters);
    return () => {
        stop.abort();
        size.disconnect();
        words.disconnect();
        clearTimeout(later);
    };
}
(window.inPlaceNavigation = window.inPlaceNavigation || []).push((navigation) => navigation.register('account-hub', { selector: RAIL, mount }));
})();
