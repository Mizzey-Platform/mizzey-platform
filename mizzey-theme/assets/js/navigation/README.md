# In-place navigation

A link between two pages of the site changes the content region in place, without a page load, while the
persistent parts (the header, the tab bar, the mini cart) stay. The page asked for is the same page a browser loads,
fetched with the visitor's cookies from this origin: no endpoint is added and nothing private goes in an address.
Where the server does not run it, or where anything goes wrong, a link loads in full, as it would without it.

Spec: `specs/071-in-place-navigation` (FR-001 to FR-017). Configuration and enqueue: `mizzey-theme/inc/navigation.php`.

## The files

| File | Loaded | What it does |
|---|---|---|
| `index.js` (`in-place-navigation`) | every front-end page | The public entry: the configuration, `register`, `go`, `halt`, the page scripts queued before it |
| `lifecycle.js` | with index | The registry: mounts and unmounts the page scripts |
| `events.js` | with index | The four events |
| `progress.js` | on idle or the first change | The loading look: its timing, the line, the skeleton's stylesheet (the theme's `assets/css/navigation.css`) |
| `router.js` | where pages change in place | Which links change in place, the fetch, history, scroll, the loading state |
| `swap.js` | after the page, on idle (at most two seconds after it, or at the first change) | Fetches and checks the page, puts it on screen (region, head, scripts, styles, Interactivity, focus, transition), and draws the region's skeleton. Asks for the Interactivity runtime's own calls: without them, or with any one missing, it sets `router.off` before a page is touched, and links load in full |
| `prefetch.js` | after the page, on idle (at most two seconds after it) | Intent and idle prefetch, speculation rules |
| `cache.js` | with prefetch | The memory cache, and `router.load`, the fetch of a page into it |

Only index, lifecycle, events and the router count towards the first load; the rest come after it. A first change made
before then asks for swap and progress together, and waits for both before starting its request; its
300 ms clock starts with that request.

## Page scripts

A script that works on a page's content registers once; it is mounted on every page that has what it needs and
unmounted before that page leaves, whether the page was loaded in full or reached in place.

```
navigation.register( name, { selector, mount( root, context ) { ...; return unmount; } } )
```

- `name`: unique; registering a name again unmounts and replaces the earlier script.
- `selector` (optional): mount only when the new part holds it (or is it). Without one, mount on every page.
- `mount( root, context )`: `root` is what is new (the body on a full load, the content region after a change);
  `context` is `{ url, first }`, `first` true on the page as it was loaded in full. Return a function that undoes
  everything mount did (listeners, observers, timers). An error in one script stops neither the others nor the page.

A script reaches `navigation` through the global queue, which works whether it runs before or after the entry, and
from a classic script as from a module:

<!-- example -->
```js
// A clock in every element with data-clock, on the pages that have one.
( window.inPlaceNavigation = window.inPlaceNavigation || [] ).push( ( navigation ) => {
	navigation.register( 'clock', {
		selector: '[data-clock]',
		mount( root ) {
			const tick = () => root.querySelectorAll( '[data-clock]' ).forEach( ( el ) => ( el.textContent = new Date().toLocaleTimeString() ) );
			tick();
			const timer = setInterval( tick, 1000 );
			return () => clearInterval( timer );
		},
	} );
} );
```
<!-- /example -->

The test t147 runs this example as it stands.

A script that puts the focus in its content while it mounts keeps it: the router then leaves the heading alone. A
script first loaded by a change listens on the document after the router does, so a link it answers there itself
(one that opens a dialog) carries `data-navigation="off"`.

## Events

Sent on `document`, each with a `detail`:

| Event | When | detail |
|---|---|---|
| `navigation:before-leave` | the page is about to be replaced, before the unmounts | `{ root, url }` (the page leaving) |
| `navigation:fading` | the page left starts to fade out, where the change is drawn on the region (`config.transition`) and no skeleton stands; between two pages of the panel's row (`config.progress.panel`), where it stays until the new one shows, as the new page is about to come in | `{ url }` (the page leaving) |
| `navigation:row` | the skeleton's row of links (`config.progress.panel.row`) is in the page and not drawn yet, and once more when its letters are here: a page's script may size it | the row |
| `navigation:swapped` | the new region is in, the persistent parts marked, before its scripts run | `{ root, url }` |
| `navigation:ready` | the page is on screen, its scripts mounted; also once on a full load | `{ root, url, title }` |
| `navigation:failed` | a change could not be made in place. `full`: its address loads in full next, and until it is here the state stays `loading` with the look of the change; `router.cancel()`, a newer change (it stops that load through `router.halt`, below) or `timeout` ms end it | `{ url, reason, full }` |
| `navigation:waiting` | an action's answer (`feedback`) is not back `wait` ms after its request started: the page draws its own skeletons | `{ url }` |

## go

`navigation.go( url, { push = true, scroll = null } )` changes to an address as a link would (in full where the
router does not run). `push: false` replaces nothing in history: the entry is already there.

For an action on the current page, `go(url, { delay: 300, scroll: scrollY, feedback })` uses the same fetch,
validation, history, lifecycle and full-region swap. Every call immediately aborts its predecessor, including one
waiting for `delay` (milliseconds); only the last call starts a request after that rest. It revalidates with the
server rather than taking the memory cache. A superseded response cannot commit after waiting for styles.

`feedback` is `{ focus, announce, attribute, focusVisible }`: CSS selectors for the control to refocus and the
source of its polite announcement, an optional attribute to read instead of that source's text, and whether focus
should show its keyboard ring. This mode suppresses page dimming, page transitions and the title announcement;
the loading line follows the same rule as a change of page (counted from the request, after `delay`), and
`navigation:waiting` tells the caller to draw its own skeletons. The listing keeps them across pending requests and
clears them on unmount. Feedback belongs to the action; Back and Forward are page changes, use eligible memory, and
restore heading focus and the title announcement. An unsuccessful request, non-HTML answer or timeout still loads
the requested address in full.

The listing uses this mode (spec 071 slice 3). Its phone drawer keeps staging choices and requesting its preview
count until Show products applies them. The theme's `mizzey-leave` event accepts either its original URL string or
`{ go }`; overlay-motion invokes `go` after removing the overlay history entry and closing it. This keeps an
apply in place instead of the overlay performing a full load. The router sends every in-place link through the same
event; overlay-motion cancels it only while an overlay holds a history entry, so Back and Forward skip that entry.
A link to a part of the page shown (`#main`) is the browser's own, also at an address the page's script set with
`pushState`: nothing is fetched, then, on Back or on Forward (its history entry carries the Interactivity runtime's
own mark, or that runtime would load the page again). While Back or Forward loads, the address is another entry's, so such
a link does not make it the page shown and never stops the load. A hash set by a script with no link pressed is not covered.

Overlay-motion's popstate listener runs after the router's (a static module listens before a dynamic import), which
this relies on. After an option changes the page's address, the page's own entry still counts as the page shown.
Known limit: until an overlay steps back, the router's idea of the page shown keeps the address from before an
option changed it, so a link to a part of the page at the new address loads that page in place instead of only
scrolling (rare; the home scripts budget had no room for the fix). Full server-region swaps keep the filter counts,
controls, results, chips, paging, head and persistent cart/account marks on the same render. The listing restores
expanded filter groups and price fields, and the router restores scroll and control focus. It remembers each
group's open or closed state across renders that omit the group; unseen groups keep their server default.
The price enhancement is `listing-price.js`, imported on pointerdown, focusin or touchstart on the price group
(also on pointerover). Native handles are focusable before it loads. The range line opens and focuses its fields
synchronously; an ongoing drag and typed changes or Enter are retained until the module mounts. Once fetched,
the module mounts synchronously during intent capture on later listing renders.


## Configuration

One JSON object, printed by the server as the module's data and changed with one filter,
`in_place_navigation_config` (`navigation.php`). Read from `navigation.config`. A value that starts with `--` is a CSS
custom property, read as the page computes it.

| Key | Default | Meaning |
|---|---|---|
| `region` | `main` | The content region that changes |
| `persist` | `header` | The persistent parts whose current item follows the page; with the toolbar shown, the toolbar is added |
| `hold` | `''` | Parts of the region at work (a press still being answered): a quiet refresh waits until none matches and then asks for the page again, a newer change ends the wait |
| `sync` | `''` | Parts of the persistent parts copied from the new page (counts, the account; the toolbar's menus, matched by id) |
| `form` (site) | none | `{ root, prefix, part, needs, without, beside }`: a persistent part drawn in a form of its own on some pages. `root` takes the new page's class starting with `prefix`, and gains or loses `part`; the element itself, its state and its other classes stay. A root printed without the control `needs` takes the form named `without` for a form that has it |
| `links` | `''` | Links outside the region whose address is copied from the new page (the language switch), matched by class and `hreflang` |
| `head` | meta, canonical, alternates | What of the head changes with the page |
| `pressed` | `is-pressed` | The class of the tapped link while its page loads |
| `hidden` | `screen-reader-text` | The class of the live region that says the new title |
| `wait` | `300` | ms before a slow change shows the skeleton of the page it goes to |
| `timeout` | `15000` | ms before a change gives up and loads in full |
| `transition` | `{}` | Durations and easings where a view transition cannot be used |
| `progress` | `{ class, fade, style, label, types, shapes, bone, parts, panel }` | The loading look (see below): the class on the root while loading, the durations of its fade, the skeleton stylesheet, the word said while loading, the page types, their shapes, the classes every shape takes, the panel some types share |
| `analytics` | `null` | The name of a window function told of each page view |
| `fullLoad` | see below | What always loads in full |
| `prefetch` | `{ hover: 65, concurrent: 2, idle: '', bytes: 400000, exclude: [] }` | Rest before a hover prefetch, requests at once, links prefetched on idle, bytes of them a page, the paths never prefetched (a private page that changes in place) |
| `cache` | `{ entries: 10, ttl: 300000, fresh: 0, once: 10000, private: 'logged-in', who: '', clear: [] }` | Pages kept, how long, age before a refresh, how long a page that may not be kept can be used once, the body class of a private page, the part that names who is signed in, by its `data-who`, else its words (a page drawn for someone else loads in full; give it the mark where a service in front of the site may rewrite the words, as Cloudflare does an email address), the events that empty it |
| `speculation` | `{ eagerness: 'moderate', exclude: [] }` | Rules for the links that load in full; `null` for a signed-in visitor |
| `modules` (not printed) | `[]` | Script modules a page reached in place may load, named in the import map from the start |

A page changes in place only where the server runs the router: `in_place_navigation_runs` (this site leaves the
checkout, the cart and the signed-out account pages out).

## The parts around the region

`form.beside` names the parts next to the header that some pages print and others do not (Mizzey: the tab bar and the
categories row). Each follows the page that lands: added where the first page printed none, hidden where the next page
has none. The region is replaced as the whole element the page printed, with its own classes, so its offset under the
header is the landing page's. The skeleton stands in a frame of its own (`navigation.css`) and takes no offset or width
from the page it covers.

## The loading look

The router calls one renderer, `progress.js`, and nothing else draws the wait: `progress.start( href, link, action )`
when the request starts (after an action's `delay`), `progress.done()` once the change has landed, failed or been
overtaken. A new look replaces `progress.js` and keeps these two calls. The region's skeleton is built by `swap.js`
(`skeleton( href, link )`), which loads after the page, so the shapes are not in the first load.

- A page change from usable memory (the page prefetched and complete, `router.ready( href )`) shows only the tapped link's
  pressed state (`pressed`): no line and no skeleton, however long its swap takes.
- Any other change still loading `wait` ms (300) after its request started shows the loading state, one timer for
  both parts: `progress.class` on the root element, from which the theme draws its line (Mizzey: 3px of Persimmon on
  the header's bottom edge, `assets/css/base.css`), and the skeletons. An answer inside `wait` shows neither. A change
  that takes over from one whose loading state shows keeps it at once, with the look of the page now asked for. Once the
  page left starts to fade (`navigation:fading`) or the new page is in (`navigation:swapped`) neither starts any more,
  however long its scripts take.
- An action (`feedback`) always refetches, even for a remembered address: the line, and `navigation:waiting` for the
  page's own skeletons. A private prefetch past its one-use deadline also refetches and shows loading feedback.
- A change of page: the region gets a skeleton of the page it goes to, and its own children are hidden
  (`<class>-busy`), never dimmed. The region takes `aria-busy="true"`, and `progress.label` is said once in the polite
  live region the new title is said in.
- The line, the label and `navigation:waiting` do not wait for the stylesheet `progress.style`. The skeleton does, which
  without it would push the page about; if the stylesheet fails to load, no skeleton is drawn.
- `done()` takes the skeleton, the busy class and `aria-busy` away, and the root takes `<class>-done` for the
  durations in `progress.fade`, added up, then neither class.

`progress.panel` (optional, `{ selector, types, frame, untitled, row, title, around, fades }`) is for pages that share a head and links: from a page with
the panel to one of its `types` only the panel shows the skeleton (`<class>-skeleton--panel`) and moves; from any other
page the shape is `frame[ type ]`, then the type's own. A panel that matches `untitled` (its page's title stands in it, not in
the head) takes `frame` too, and the site's stylesheet hides what the page still shows of it. `row` (a selector) names the row of
links, the page's and the skeleton's: one that scrolls sideways stays where it was, moved only so far that its current
link shows whole, and the skeleton's row takes the links the page left has on screen (their words, widths and number).
`title` (a selector in the shape) is filled with the pressed link's `data-title`, or that of the row's link to the same
address; without one it stays a bar. The site's stylesheet shows the words only beside the page's real parts (`--panel`,
`--kept`); from any other page they only give the grey bar its size.
`around` (a selector) is the element that holds the row and what stays beside it. To a page whose shape has a row, but
where no panel can change alone, the skeleton is built in it as `<class>-skeleton--kept`: the row on screen stays real
until the landing, and the stylesheet hides the shape's own. `fades` (a selector) is every part of such a page that
goes; the rest never fades. Between two pages that both have `around` the change is drawn on the region in every browser,
never in a view transition, so a script of the site can move what stays from its old place to its new one at
`navigation:swapped`. On the way to any other page, in a browser with view transitions, the parts that stay need a
`view-transition-name`.

The header that shows over a skeleton is drawn in the form the next page gives it (`form`; `navigation.css`), so the
content under it does not move when the page lands. The exception is a page with the chips row (the home page, a drawn
404): the row comes with the page, so its content starts lower than its skeleton did.

While Chromium's view transition draws a landing (never one between two pages with `around`) it covers the page. Once the old page has faded, a finger or
a pen ends the drawing, and its tap goes once to the link under it (`tappable`, swap.js), never to a button. A tap
before that is not passed on, and the link shows no press before the tap lands. In every browser the second press of a
double tap on a link (within 300 ms and 24 px) presses nothing once the new page is in, whatever it has there and
whichever script sends the click (for one second, or until the next press or key). Before that only the same link is
swallowed: a tap on another one wins. For the rest the mouse and the keyboard are unchanged; WebKit has no transition.

WebKit's arrival starts with the frame that first shows the page. The new stylesheets load before the old page fades.
Where a skeleton stood the page only fades in, under the skeleton while that fades out: no frame shows neither, and
nothing moves after a landing.

The page type is, in this order: the tapped link's (or an ancestor's) `data-navigation-skeleton`; the first key of
`progress.types` whose `paths` appear in the address or whose `params` it has; else `page`.

`progress.shapes` maps each type to a recipe of shapes, built as `<i>` elements inside
`<div class="<class>-skeleton" data-type="<type>" aria-hidden="true">`. An item is `"name"`, `"name modifier"` or
`"name*count"`, giving `<class>-skeleton__name` (and `--modifier`), or `[ item, ...items inside it ]`. `"name|Text"`
holds those words (all after the first `|`), so the shape is as wide as they are in the page's language. The shapes are read again from each page
that lands: a count in them (a list's cards) is as new as that page. A shape with
nothing inside it also takes the classes in `progress.bone` (Mizzey: the design system's `mizzey-skeleton`, Glow top,
the soft pulse three times, then still, no shimmer), or those `progress.parts` names for it (the block radius for the
large ones, the drawn image well for a card's). The stylesheet `progress.style` only places and sizes the shapes,
from the drawn components' tokens; the component already stops its pulse under reduced motion. It is linked when
progress loads, on idle or before the first change starts its request.

There is no spinner, no full-page preloader and no fade of the page leaving.

## What loads in full

- A link in or under `data-navigation="off"`, or with an attribute of `fullLoad.attributes` (`download`, `hreflang`).
- A link to another origin, opening another tab, with a modifier key or a middle click.
- An address under `fullLoad.paths` (administration, sign-in; this site adds the account pages, the cart, the
  checkout) and not under `fullLoad.except` (the account's sections for a signed-in visitor; a path ending in `$` is that
  address alone), with a query parameter of `fullLoad.params` (a nonce, an action, a language, an add to cart, a sign-out),
  in another language of `fullLoad.languages`, ending in `.php` or a file extension of `fullLoad.extensions`.
- A page whose answer is not HTML, not 200 (a drawn 404, 410 or 429 shows at its address, a drawn 500 at the address
  shown), redirected to one of the above, needs a script module the first page did not name, has the WordPress
  toolbar or the signed-in body class when the page shown has not or the other way round (the sign-in state
  changed), names another customer in `cache.who`, or does not come in time. A page the browser has just loaded again is
  never loaded once more by its own quiet refresh, whatever that refresh met: the page on screen stays, so nothing loops. A drawn 500 has no header and says nothing of the sign-in.
- With the toolbar, nothing loads in full for it: the toolbar stays, its menus keep the handlers WordPress bound at
  the first load, and its page items (Edit Product, Edit Category) follow the page shown.

## Prefetch and the memory cache

- On intent: a mouse resting on a link `prefetch.hover` ms, a touch, a press (pointerdown).
- On idle: the links of `prefetch.idle` in view, one at a time, on a fast connection, up to `prefetch.bytes` a page.
- Never with Save-Data or on 2g, never a link that loads in full or the page shown.
- A page fetched is kept only if the server allows it (not `no-store` or `private`, not a signed-in page); one that may
  not be kept is used once, shortly after its prefetch. A page shown from memory is fetched again once on screen and
  replaced where it is if its content changed (stale while revalidate).
- A quiet refresh never replaces a form in use: while a field of the region has the focus, or once one is typed in, the
  page on screen stays. The header's fields do not count: they stay through a change. A page kept whole by the browser
  and shown again by Back is refreshed even when half filled, so nothing on it is from before a sign-out.
- An address refused by the page limit (429) shows its drawn page, for a link and for Back; a quiet refresh (a reload,
  Back from the browser's caches) answered 429 keeps the page on screen. Neither loads again, so the page never asks in
  a loop. A prefetch answered 429 is not kept: the tap asks for the page itself.
- A quiet refresh skips a pending navigation, and never replaces the page under an open dialog or a form in use. When
  the answer is drawn for another state of the sign-in, the page is loaded in full whatever is open or typed: a private
  page never stays on screen after its session. It never closes a dialog otherwise, nor reports a page view. Prefetch and quiet revalidation send `X-In-Place-Navigation: prefetch`;
  displayed requests send `navigate`. Speculative renders leave queued commerce actions in the session.
- Emptied on `cache.clear` events (cart changes), on a page shown from the back-forward cache, and with every full
  load (sign in, sign out, an order placed).

Scroll is saved per history entry in `history.state.navigationScroll` after scrolling rests and before leaving the
document or pushing another entry. It survives a reload and Back from outside the layer without the back-forward
cache: the page stands there as soon as its scripts run, and its quiet refresh keeps the shopper where they have
scrolled to by then. Superseding a change cancels its request, timeout, delay and loading timer, including when returning to the
already shown page. Waiting for an unabortable prefetch is itself abortable.

A page on its way in full is not a request of the layer, so the theme tells it (going.js) by two optional functions on
`router`. `halt()` is called before a newer change, a move on the page shown and Back: it stops that load, or returns true
where stopping could cut a save or a sign-out, and the newer page then loads in full. It is not called when the entry
reached has the key of the page shown: that is a window's own (overlay-motion), on its way out perhaps for the very page
asked for. A page script with entries of its own under that key (the address form) calls `navigation.halt()` on its own
Back, and loads the page where it answers true. `sent()` is true while a form that posts is on its way to its own page: a change that fails then loads
nothing over it. `cancel()` never stops a load: it also runs just after a press that leaves. An entry of an earlier
load of the page is never stopped either: the Interactivity runtime loads it.

## Page views and consent

The site's `analytics` hook is `mizzeyNavigationPageView` in the commerce-events script. Only a committed change
calls it; the initial load, abandoned changes and quiet refreshes do not. With the current `mizzey_consent=granted`
cookie it pushes one `mizzey_page_view` entry carrying `page_location`, `page_title` and `language`.

The client-held GTM container owns all tags. If Analytics already counts History Change, keep that as its sole view
source; do not also count `mizzey_page_view` in Analytics. Route the custom event to Meta PageView under the existing
marketing-consent rules, with no overlapping in-place trigger on that tag. The repository can verify the data-layer
contract, but cannot prove the client container's triggers or delivery to Meta without access to that container.

## What not to do

- No listener on `document` or `window`, observer or timer without the unmount that removes it: it would run again
  on every page reached in place.
- No `DOMContentLoaded` or `load` for page code: they fire once, on the full load only. Register instead.
- No work done on `navigation:ready` that a mount can do: the event is for what follows the whole page.
- No query of the whole document for the page's content in mount: use `root`.
