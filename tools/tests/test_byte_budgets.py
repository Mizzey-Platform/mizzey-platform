"""What a storefront page loads of our own code stays inside its byte budget (spec 066, slice 1, K-6; D-21).

D-21 sets "byte budgets for scripts, styles and images per template", to be "set from the approved design in the
first storefront pull request, then enforced". The design's foundations budget the fonts (checked in
`test_theme_fonts.py`) and 8 KB of motion JavaScript, and say nothing of the rest; the numbers below are this slice's
proposal, sized to leave the later slices of spec 066 room, and are the owner's to confirm.

Counted, gzip-compressed at level 9, as the release ships each file, without its own-line comments (what a server
sends; KB is 1024 bytes):

- **Every page**: the theme's stylesheets (tokens, fonts, base, components), the theme's behaviour (`ui.js`, and
  `early-taps.js`, printed inline in the head), the
  WordPress Interactivity API runtime it imports, and the site plugin's storefront scripts that can load on any page
  (consent default and banner, tag manager, events, language cache). `ui.js` and the runtime load on every page on
  purpose: the header's drawers, which slice 2 builds, are on every page.
- **Product**: every page, plus the header and the mini cart's stylesheet, the gallery and buying area (slice 9) and
  the product card and rail its lower part carries (slice 10). The buying area's modules fetched only after a press
  (`zoom.js`, the zoom's gestures, on the first zoom; `motion.js`, the flight to the cart and the share popover's
  place, on the first press; `lens.js` with `lens.css`, the magnifier, as a mouse first moves over the photo) are not
  in the page's load. The van in the delivery box is slice 1's image, counted on
  the home page.
- **Listing** (slice 6): every page, plus the header and the mini cart's stylesheet, the category listing's stylesheet
  and script, and the product
  card and grid it carries.
- **Home**: every page, plus the header (slice 2) and the mini cart's stylesheet it carries (slice 12), every
  library section's stylesheet and storefront module, the
  styles they share, the product card's and rail's stylesheets and script (slice 4), and the artwork the theme ships
  for them, as if every section were placed at once (slice 5). Its styles budget is 63 KB (D-45, 20 December 2026):
  the shared design tokens, loaded on every page, grew with the sign-up screens' type and size tokens (about 1.5 KB
  compressed), then the failed-picture tile.
- **Term pages** (slice 7): the listing, plus the collection and brand pages' stylesheet, the home page's collection
  tiles an empty collection offers (their section stylesheet and the library's shared one), and the brands index's
  script and its stylesheet, and the "Read more" script, as if one page carried all of them.
- **Search** (slice 8): the field's hook (`search.js`) is on every page; the suggestion panel's script and stylesheet
  (`search-panel.js`, `search-panel.css`) are imported on the first focus of the field, so no page carries them up
  front and they are counted on their own budget; the results page is the listing plus its own stylesheet.
- **Not found** and **text page**: every page, plus the header and the mini cart's stylesheet, and their own; the first
  also carries the home page's category tiles and the van.
- **Quick Look** (slice 11, a recorded gift): `open.js`, counted on home, product, listing, term pages and search, is
  all a page loads; the window's script and stylesheet with the product page's, the stepper's and the runtime are on
  their own budget: the first two are fetched as a mouse or the keyboard first comes to a card, the rest when the mouse
  rests on a card's control or it is pressed.
- **Mini cart**: its own stylesheet and script (slice 12, 20 KB and 25 KB), with the steppers' script and the
  Interactivity runtime it imports.
  Its stylesheet comes with the header on every page that has one (counted on home, product and listing); its script
  is imported by header.js on the first press of the cart control, so no page carries it up front and it is counted
  on its own budget only.
- **Mini cart saves** (specs/076): the saved items' stylesheet under an empty mini cart, added by the mini cart's
  script only when an empty cart has saves, so in no page's load; on its own budget (3 KB).
- **Saved moves**, **saved flight** and **saved refusal** (specs/076): the cart page's saved actions and their motion,
  imported on the first one, and a refused one's module, imported by them only on a refusal; each on its own budget
  with the runtime (18 KB, 18 KB, 17 KB).
- **Cart code** (072 C1 to C4): the discount code's answers on the cart, imported when the code row is opened, typed
  in or pressed, so in no page's load; on its own budget with the runtime (17 KB).
- **Password meter**: WordPress's own zxcvbn.min.js (specs/068), fetched on the first focus of a password field, so
  in no page's load; counted on its own budget (406 KB with the runtime) because the meter is ours to load.
- **Console warning** (specs/085): `console-warning.js`, a script module `ui.js` imports in a timer after the page's
  load event, so in no page's load; counted on its own budget (18 KB with the runtime).
- **Account morph** (specs/086): `account-morph.js`, a script module `going.js` imports on the account's pages after
  the page has loaded, so in no page's load; counted on its own budget (18 KB with the runtime).
- **Address sheet** (specs/041, specs/074): `address-sheet.js`, a script module `address-picker.js` imports when an address
  field's sheet opens on a phone, so in no page's load; counted on its own budget (18 KB with the runtime).

Not counted: WordPress's and WooCommerce's own assets, which this repository does not ship, the web fonts (their
own budget), and the content images staff upload.

The Interactivity runtime is read from a WordPress install when one is found (MIZZEY_WP_PATH, or app/wp in a folder
above the repository); otherwise its size at the pinned WordPress version is used, as recorded below.
"""

from __future__ import annotations

import gzip
import os
import re
import unittest
from pathlib import Path

from tools.release_pack import trim_comments

ROOT = Path(__file__).resolve().parents[2]
THEME = ROOT / "mizzey-theme"
SITE = ROOT / "mizzey-site"
KB = 1024
RUNTIME = Path("wp-includes/js/dist/script-modules/interactivity/index.min.js")
RUNTIME_RECORDED = 16070  # gzip bytes of the runtime at WordPress 7.1.5, measured 25 November 2026
# The password meter on Create an account and the new-password forms loads WordPress's own zxcvbn.min.js on the first
# focus of the password field (specs/068, the owner's ruling of 13 December 2026): 822,237 bytes, 398,719 gzip, at
# WordPress 7.2, measured 13 December 2026. It is a core file, so it is read from the install like the runtime.
ZXCVBN = Path("wp-includes/js/zxcvbn.min.js")
ZXCVBN_RECORDED = 398719

BUDGETS = {
    "every page": {"styles": 40 * KB, "scripts": 45 * KB, "images": 0},
    # D-45 (20 December 2026), for the closed design's failed-picture tile (066 FR-007, every page that shows
    # pictures): the home styles 62 to 63 KB and the term pages 60 to 61 KB of styles and 45 to 46 KB of scripts.
    # Measured over by 78, 197 and 132 bytes after trimming; the speed targets still gate every page.
    "home": {"styles": 63 * KB, "scripts": 45 * KB, "images": 60 * KB},
    # Owner ruling 26 Nov 2026 (D-21): the product page alone may load 50 KB of scripts; the speed targets still gate it.
    # +0.5 KB of styles, 21 Dec 2026: the pay page title tokens in tokens.css (074) met the failed-picture tile (D-45);
    # measured 61,932 B together, each passed alone. +64 B, 21 Dec 2026: the header mini cart's Quick Look frames (075
    # slice 3), shared with every page that carries the header; measured 61,999 B with main.
    "product": {"styles": 60 * KB + 576, "scripts": 50 * KB, "images": 0},
    "listing": {"styles": 60 * KB, "scripts": 45 * KB, "images": 0},
    # Slice 7: a collection or brand page, and the brands index, are a listing with their own top (the listing's budget).
    "term pages": {"styles": 61 * KB, "scripts": 46 * KB, "images": 0},
    # Slice 12: the mini cart's own files, loaded only where the header renders the cart control.
    "mini cart": {"styles": 20 * KB, "scripts": 25 * KB, "images": 0},
    # specs/076: the saved items under an empty mini cart, a stylesheet mini-cart.js adds only then, in no page's load;
    # measured 14 December 2026 at 1.9 KB (as shipped, without comments).
    "mini cart saves": {"styles": 3 * KB, "scripts": 17 * KB, "images": 0},  # scripts: the runtime, counted for every entry, and the move's own module
    # specs/076: Remove of a saved card in the drawer and its Undo, the gap closing and opening; mini-cart.js imports it on
    # the first one, in no page's load; measured 22 December 2026 at 0.6 KB, on top of the runtime counted for every entry.
    "mini cart gap": {"styles": 0, "scripts": 17 * KB, "images": 0},
    # CART-01 and CART-12: the look of a link that waits for the cart's changes, and what a page left meanwhile sends,
    # imported by mini-cart.js with the first change, so in no page's load; measured 24 December 2026 at 0.9 KB, on top of the
    # runtime counted for every entry.
    "mini cart leave": {"styles": 0, "scripts": 17 * KB, "images": 0},
    # specs/076: the cart page's saved actions, a module cart-page.js imports when the page is idle or a pointer
    # or the focus reaches the cart, in no page's load; measured 23 December 2026 at 2.3 KB (as shipped, without comments), on top of the runtime counted for every entry.
    "saved moves": {"styles": 0, "scripts": 18 * KB, "images": 0},
    # specs/076: the glides and the pictures' way between the cart and the box, asked for with saved-moves.js, in no
    # page's load; measured 22 December 2026 at 2.3 KB (as shipped, without comments), on top
    # of the runtime counted for every entry.
    "saved flight": {"styles": 0, "scripts": 18 * KB, "images": 0},
    # specs/076: where all on the cart stands, the room a change needs and what an answer says, shared by the two above
    # and loaded with them, or by cart-page.js for an answer;
    # measured 23 December 2026 at 2.3 KB (as shipped, without comments), on top of the runtime counted for every entry.
    "saved room": {"styles": 0, "scripts": 18 * KB, "images": 0},
    # specs/076: a refused saved action's own module (the stepper and the card set back), which cart-page.js imports
    # only on a refusal, in no page's load; measured 22 December 2026 at 0.9 KB (as shipped, without comments), on top
    # of the runtime counted for every entry.
    "saved refusal": {"styles": 0, "scripts": 17 * KB, "images": 0},
    # 072 C1 to C4: the discount code's answers on the cart, a module cart-page.js imports as a pointer or the
    # focus reaches the code box, in no page's load; measured 23 December 2026 at 0.8 KB (as shipped, without comments),
    # on top of the runtime counted for every entry.
    "cart code": {"styles": 0, "scripts": 17 * KB, "images": 0},
    # Slice 8: the suggestion panel's own files, imported on the first focus of the search field.
    "search panel": {"styles": 10 * KB, "scripts": 25 * KB, "images": 0},
    "search": {"styles": 60 * KB, "scripts": 45 * KB, "images": 0},
    # 30 November 2026: the small motions, the phone's feel and the toasts, each imported after the page has loaded or
    # when it is first needed, so in no page's load (the runtime is counted too, though none of them uses it).
    "phone feel": {"styles": 0, "scripts": 32 * KB, "images": 0},
    # The page-not-found page and the pages of text: every page's budget with the header (spec 066). The van is drawn
    # at up to 168 px, so it is sent at 336 px to stay sharp on dense screens (13 December 2026); both directions are
    # counted, though a page sends one.
    "not found": {"styles": 60 * KB, "scripts": 45 * KB, "images": 20 * KB},
    "text page": {"styles": 60 * KB, "scripts": 45 * KB, "images": 0},
    # Slice 11, D-26's gift: what its window needs, fetched when it is wanted, in no page's load but open.js.
    "quick look": {"styles": 14 * KB, "scripts": 40 * KB, "images": 0},
    # Owner ruling 21 December 2026: the store chooses the look; the centred popup's own pair replaces the panel's
    # when chosen, on the same budget.
    "quick look popup": {"styles": 14 * KB, "scripts": 40 * KB, "images": 0},
    # Spec 074 slice 1: the checkout's own files (its secure header and Address step), measured 13 December 2026 at
    # 2.5 KB of styles and 3.0 KB of script (as shipped, without comments) plus the runtime, with a small margin.
    # WooCommerce's checkout block is not counted.
    # Owner ruling 14 December 2026: the governorate and the city are the district's drawn picker too, now its own
    # pair of files shared with My Account; measured at 4.0 KB of styles and 5.8 KB of script plus the runtime.
    # Slice 2 (13 December 2026): the Shipping step, the order summary, the note, the phone's disclosure and bar, and
    # the cart's own stylesheet for the discount code and the summary rows (072, reused, never copied).
    # Slice 3 (13 December 2026): the Payment and Review steps, Place order in place with its recovery frames, the
    # handoff frame and the card return page.
    # Measured 14 December 2026 with slices 2 and 3 on the address pickers: 8.9 KB of styles and 9.2 KB of script (as
    # shipped) plus the runtime as recorded (24.9 KB in all).
    # specs/074 S9: every file the checkout page enqueues, read from checkout-page.php (address picker, cart and checkout
    # styles; address picker, history, phone and checkout scripts). Measured 14 December 2026 after slices 2 and 3:
    # styles 9,349 B (9.13 KB), scripts 27,908 B (27.25 KB). The scripts budget is that total rounded up to a whole KB plus
    # 1 KB; the styles budget is 10 KB, set by the main session's review (the first whole KB above the measure).
    "checkout page": {"styles": 10 * KB + 64,  # +64 B, 21 Dec 2026: the failed-picture tile (D-45) met checkout fix round C5, measured 10,252
                       "scripts": 29 * KB, "images": 0},
    # specs/074, the owner's ruling of 20 December 2026: the terms popup's own files (policies.css, policies.js), shared
    # by Create an account and the checkout, which fetches them on the first press of its consent box or a terms link,
    # so in no checkout load. Measured 20 December 2026 at 2,210 B of styles and 2,812 B of script (as shipped) plus the
    # runtime as recorded (18,882 B), each rounded up to a whole KB.
    "terms popup": {"styles": 3 * KB, "scripts": 19 * KB, "images": 0},
    # specs/074 FR-018: what the language link at checkout keeps for the other language's page (checkout-language.js),
    # imported when that link is pointed at, focused or pressed and on the page it opens, so in no checkout load.
    # Measured 22 December 2026 at 1,695 B of script (as shipped) plus the runtime as found locally (17,342 B), rounded
    # up to a whole KB.
    "checkout language": {"styles": 0, "scripts": 19 * KB, "images": 0},
    # specs/074 fix round C1: Pay for your order's own layer (order-pay.css, order-pay.js) over the checkout's and Order
    # confirmed's files. Measured 21 December 2026 at 1,981 B of styles and 2,166 B of script (as shipped) plus the
    # runtime as found locally (17,342 B), each rounded up to a whole KB with one more for the styles.
    "pay page": {"styles": 3 * KB, "scripts": 20 * KB, "images": 0},
    # specs/070 slice 2: the bot check's own script module (mizzey-site/assets/turnstile.js), imported by a challenged
    # form's own script on the first focus or press in that form while keys are set (sign-in, create account, lost
    # password, tracking, the review form, guest checkout), so in no page's load. Of the scripts with the few lines
    # that import it, only the checkout's (checkout-page.js) is in a budget here; account.js, account-tracking.js and
    # the review form's entry.js are in none. Measured 22 December 2026 at 1,491 B (as shipped) plus the
    # runtime as recorded (16,070 B), rounded up to a whole KB.
    "bot check": {"styles": 0, "scripts": 18 * KB, "images": 0},
    # specs/085: the console warning, a script module ui.js imports after the page's load event, in no page's load.
    # Measured 22 December 2026 at 314 B gzip-compressed (as shipped) plus the runtime as recorded (16,070 B) or as
    # found locally (17,342 B), rounded up to a whole KB.
    "console warning": {"styles": 0, "scripts": 18 * KB, "images": 0},
    # specs/086 slice 2: the account's card and links on their way, imported by going.js after the page has loaded, on
    # the account's pages only, so in no page's load. Measured 24 December 2026 at 2,355 B gzip-compressed (as
    # shipped) plus the runtime as recorded (16,070 B), rounded up to a whole KB.
    "account morph": {"styles": 0, "scripts": 18 * KB, "images": 0},
    # The address picker's sheet above a phone's keyboard, imported as the sheet opens, in no page's load. Measured
    # 24 December 2026 with the runtime as recorded (16,070 B) or as found locally (17,342 B), rounded up to a whole KB.
    "address sheet": {"styles": 0, "scripts": 18 * KB, "images": 0},
    # specs/068: WordPress's zxcvbn.min.js, fetched on the first focus of a password field, in no page's load.
    "password meter": {"styles": 0, "scripts": 406 * KB, "images": 0},
}


# Printed inline by mizzey-theme/inc/performance.php, without their header comment and with their whitespace taken
# out: what a server sends of them is that printed form, so that is what is counted.
INLINE = {"early-taps.js", "after-load.js"}


def printed(source: str) -> str:
    """An inline script as inc/performance.php prints it (its script() function, step for step)."""
    source = re.sub(r"^\s*/\*\*.*?\*/", "", source, flags=re.S)
    return re.sub(r"\s*([(){};,=:!&|<>?+\-])\s*", r"\1", re.sub(r"\s+", " ", source)).strip()


def sent(path: Path) -> bytes:
    if path.name in INLINE and path.parent == THEME / "assets" / "js":
        return printed(path.read_text(encoding="utf-8")).encode()
    if path.suffix not in (".css", ".js"):
        return path.read_bytes()
    # As the release ships it (tools/release_pack.py, trim_comments): without its own-line comments.
    return trim_comments(path.read_bytes().decode("utf-8"), path.suffix == ".js").encode("utf-8")


def gz(data: bytes) -> int:
    return len(gzip.compress(data, 9))


def core_size(path: Path, recorded: int) -> tuple[int, str]:
    roots = [Path(os.environ["MIZZEY_WP_PATH"])] if os.environ.get("MIZZEY_WP_PATH") else []
    roots += [d / "app" / "wp" for d in ROOT.parents]
    for root in roots:
        if (root / path).is_file():
            return gz((root / path).read_bytes()), str(root / path)
    return recorded, "recorded"


def runtime_size() -> tuple[int, str]:
    return core_size(RUNTIME, RUNTIME_RECORDED)


def template_files() -> dict[str, dict[str, list[Path]]]:
    # Slice 3: the consent banner's look, the footer and the strip are on every page, with the script of the strip's
    # slider and the cookie preferences. Spec 071: the in-place navigation's entry and router (assets/js/navigation/)
    # are on every store page; its progress, swap, prefetch and memory cache load after the first paint (on idle, or at the first
    # change) and are not counted here.
    every = {
        "styles": [THEME / "assets" / "css" / f"{name}.css" for name in ("tokens", "fonts", "base", "components", "consent", "footer", "strip")],
        "scripts": [THEME / "assets" / "js" / name for name in ("early-taps.js", "ui.js", "site-parts.js", "search.js")]
        + [THEME / "assets" / "js" / "navigation" / name for name in ("index.js", "lifecycle.js", "events.js", "router.js")]
        + [SITE / "assets" / name for name in ("consent-default.js", "consent.js", "gtm.js", "events.js", "language-cache.js")],
        "images": [],
    }
    blocks = SITE / "src" / "Blocks"
    cards = SITE / "src" / "Storefront" / "blocks"
    # The promotional strip (SSC-09), on the home page, a list or a page of text that a live banner is set for.
    strip = [SITE / "src" / "Storefront" / "promo-strip" / "style.css"]
    home = {
        "styles": every["styles"] + [THEME / "assets" / "css" / name for name in ("header.css", "mini-cart.css")] + [blocks / "library.css"]
        + sorted(blocks.glob("*/style.css")) + sorted(cards.glob("*/style.css")) + strip,
        "scripts": list(every["scripts"]) + [THEME / "assets" / "js" / name for name in ("header.js", "after-load.js", "reveal.js")]
        + sorted(blocks.glob("*/view.js")) + sorted(cards.glob("*/view.js")),
        "images": sorted((THEME / "assets" / "images").glob("*")),
    }
    # Slice 9: the product page is every page, the header, the gallery and buying area, and the product card and rail
    # its lower part carries (slice 10).
    buy = SITE / "src" / "Storefront" / "product"
    product = {
        "styles": every["styles"] + [THEME / "assets" / "css" / name for name in ("header.css", "mini-cart.css")] + sorted(cards.glob("*/style.css"))
        + sorted(buy.glob("*/style.css")),
        "scripts": list(every["scripts"]) + [THEME / "assets" / "js" / "header.js"] + sorted(cards.glob("*/view.js"))
        + sorted(buy.glob("*/view.js")),
        "images": [],
    }
    # Slice 6: a category listing is every page, the header, the listing's own stylesheet and script, and the product
    # card and the grid it carries (the rail's stylesheet, in its grid layout).
    listing = {
        "styles": every["styles"] + [THEME / "assets" / "css" / name for name in ("header.css", "mini-cart.css", "listing.css")]
        + [cards / "product-card" / "style.css", cards / "product-rail" / "style.css"] + strip,
        "scripts": list(every["scripts"]) + [THEME / "assets" / "js" / name for name in ("header.js", "listing.js")]
        + [cards / "product-card" / "view.js"],
        "images": [],
    }
    # Slice 7: a collection or brand page is the listing with its own top and empty states (an empty collection
    # offers the home page's collection tiles); the brands index carries the listing's ground and its own script.
    # Counted as if one page carried all of them.
    terms = {
        "styles": listing["styles"] + [THEME / "assets" / "css" / name for name in ("term-pages.css", "brands-index.css")]
        + [blocks / "library.css", blocks / "featured-collections" / "style.css"],
        "scripts": listing["scripts"] + [THEME / "assets" / "js" / name for name in ("term-pages.js", "brands.js")],
        "images": [],
    }
    # The mini cart (slice 12): its stylesheet and script, on their own budget; the runtime they share is counted too.
    # Spec 072: the lines that need the shopper have their own stylesheet, added by mini-cart.js at the first cart that
    # needs it, so in no page's load; counted here with the mini cart's own files.
    mini = {"styles": [THEME / "assets" / "css" / name for name in ("mini-cart.css", "mini-cart-attention.css")], "scripts": [THEME / "assets" / "js" / "mini-cart.js", THEME / "assets" / "js" / "stepper.js"], "images": []}
    saves = {"styles": [THEME / "assets" / "css" / "mini-cart-saves.css"], "scripts": [THEME / "assets" / "js" / "mini-cart-saves.js"], "images": []}
    moves = {"styles": [], "scripts": [THEME / "assets" / "js" / "saved-moves.js"], "images": []}
    gap = {"styles": [], "scripts": [THEME / "assets" / "js" / "mini-cart-gap.js"], "images": []}
    leave = {"styles": [], "scripts": [THEME / "assets" / "js" / "mini-cart-leave.js"], "images": []}
    refusal = {"styles": [], "scripts": [THEME / "assets" / "js" / "saved-refusal.js"], "images": []}
    code = {"styles": [], "scripts": [THEME / "assets" / "js" / "cart-code.js"], "images": []}
    flight = {"styles": [], "scripts": [THEME / "assets" / "js" / "saved-flight.js"], "images": []}
    room = {"styles": [], "scripts": [THEME / "assets" / "js" / "saved-room.js"], "images": []}
    # Slice 8: the panel on its own budget (the runtime is counted too, though the panel does not use it); the results
    # page is the listing and its own stylesheet.
    panel = {"styles": [THEME / "assets" / "css" / "search-panel.css"], "scripts": [THEME / "assets" / "js" / "search-panel.js"], "images": []}
    search = {"styles": listing["styles"] + [THEME / "assets" / "css" / "search.css"], "scripts": list(listing["scripts"]), "images": []}
    feel = {
        "styles": [],
        "scripts": [THEME / "assets" / "js" / f"{name}.js" for name in ("stepper", "haptics", "toast", "overlay-motion")]
        + [buy / "details" / f"{name}.js" for name in ("score", "stars")],
        "images": [],
    }
    # The page-not-found page carries the home page's category tiles and the van; the page of text its own stylesheet.
    plain = every["styles"] + [THEME / "assets" / "css" / name for name in ("header.css", "mini-cart.css")]
    scripts = list(every["scripts"]) + [THEME / "assets" / "js" / name for name in ("header.js", "after-load.js", "reveal.js")]
    lost = {
        "styles": plain + [THEME / "assets" / "css" / "not-found.css", blocks / "library.css", blocks / "category-shortcuts" / "style.css"],
        "scripts": scripts,
        "images": [THEME / "assets" / "images" / name for name in ("van.webp", "van-rtl.webp")],
    }
    text = {"styles": plain + [THEME / "assets" / "css" / "page.css"], "scripts": scripts, "images": []}
    quick = SITE / "src" / "Storefront" / "quick-look"
    for template in (home, product, listing, terms, search):
        template["scripts"] = template["scripts"] + [quick / "open.js"]
    # shared.js (21 Dec 2026) is both looks'; the overlay-motion.js it imports is the theme's, loaded by ui.js as any
    # overlay opens and counted in the phone feel's budget.
    look = {"styles": [quick / "look.css", buy / "buy" / "style.css", buy / "buy" / "lens.css"], "scripts": [quick / "look.js", quick / "shared.js", buy / "buy" / "view.js", buy / "buy" / "motion.js", buy / "buy" / "lens.js", THEME / "assets" / "js" / "stepper.js", THEME / "assets" / "js" / "toast.js"], "images": []}
    checkout = enqueued(THEME / "inc" / "checkout-page.php")
    # specs/074 FR-018: registered there for its import map entry only, so in no page's load.
    language = {"styles": [], "scripts": [THEME / "assets" / "js" / "checkout-language.js"], "images": []}
    checkout["scripts"].remove(language["scripts"][0])
    popup = {"styles": [THEME / "assets" / "css" / "policies.css"], "scripts": [THEME / "assets" / "js" / "policies.js"], "images": []}
    pay = {"styles": [THEME / "assets" / "css" / "order-pay.css"], "scripts": [THEME / "assets" / "js" / "order-pay.js"], "images": []}
    # specs/085: the console warning, imported by ui.js after the load event on every page, so in no page's load.
    console = {"styles": [], "scripts": [SITE / "assets" / "console-warning.js"], "images": []}
    morph = {"styles": [], "scripts": [THEME / "assets" / "js" / "account-morph.js"], "images": []}
    sheet = {"styles": [], "scripts": [THEME / "assets" / "js" / "address-sheet.js"], "images": []}
    look_popup = {"styles": [quick / "popup.css", *look["styles"][1:]], "scripts": [quick / "popup.js", *look["scripts"][1:]], "images": []}
    bot = {"styles": [], "scripts": [SITE / "assets" / "turnstile.js"], "images": []}
    return {"bot check": bot, "checkout page": checkout, "checkout language": language, "terms popup": popup, "pay page": pay, "quick look": look, "quick look popup": look_popup, "console warning": console, "account morph": morph, "address sheet": sheet, "phone feel": feel, "every page": every, "home": home, "product": product, "listing": listing, "term pages": terms, "mini cart": mini, "mini cart saves": saves, "mini cart gap": gap, "mini cart leave": leave, "saved moves": moves, "saved flight": flight, "saved room": room, "saved refusal": refusal, "cart code": code, "search panel": panel, "search": search,
            "not found": lost, "text page": text}


def enqueued(source: Path) -> dict[str, list[Path]]:
    """Every theme file a page's PHP enqueues or registers (get_theme_file_uri), read from the code, never hand-picked."""
    found = re.findall(r"get_theme_file_uri\(\s*'(assets/[^']+\.(?:css|js))'\s*\)", source.read_text(encoding="utf-8"))
    script = re.search(r"\$script\s*=\s*'(assets/[^']+\.js)'", source.read_text(encoding="utf-8"))
    names = sorted(set(found) | ({script.group(1)} if script else set()))
    return {
        "styles": [THEME / name for name in names if name.endswith(".css")],
        "scripts": [THEME / name for name in names if name.endswith(".js")],
        "images": [],
    }


def totals() -> dict[str, dict[str, int]]:
    runtime, _ = runtime_size()
    out = {}
    for template, kinds in template_files().items():
        out[template] = {kind: sum(gz(sent(p)) for p in files) for kind, files in kinds.items()}
        out[template]["scripts"] += runtime
    out["password meter"] = {"styles": 0, "scripts": core_size(ZXCVBN, ZXCVBN_RECORDED)[0] + runtime, "images": 0}
    return out


class EachTemplateStaysInsideItsBudget(unittest.TestCase):
    def test_every_counted_file_exists(self) -> None:
        missing = [str(p) for kinds in template_files().values() for files in kinds.values() for p in files if not p.is_file()]
        self.assertEqual([], missing)

    def test_styles_scripts_and_images_are_inside_the_budget(self) -> None:
        over = []
        for template, sizes in totals().items():
            for kind, size in sizes.items():
                if size > BUDGETS[template][kind]:
                    over.append(f"{template} {kind}: {size / KB:.1f} KB gzip, budget {BUDGETS[template][kind] / KB:.0f} KB")
        self.assertEqual([], over, "over the D-21 byte budget")

    def test_the_early_taps_script_printed_in_the_head_stays_small(self) -> None:
        # As inc/performance.php prints it: no header comment, no whitespace next to punctuation. It is in every page's
        # head before anything else, so it is held to a few hundred bytes compressed.
        source = printed((THEME / "assets" / "js" / "early-taps.js").read_text(encoding="utf-8"))
        self.assertNotIn("/*", source)
        # The punctuation is kept, only the space around it goes: the size checked is the size printed.
        self.assertTrue(source.startswith("(function(d,l){var root=d.documentElement,"), source[:60])
        # The early taps (636 bytes compressed) and, since the owner's navigation line, its trigger (about 280 more).
        self.assertLessEqual(len(source.encode()), 2368, "early-taps.js printed")  # +64, 21 Dec 2026: pagereveal guard (074 C3)
        self.assertLessEqual(gz(source.encode()), 992, "early-taps.js printed, gzip")  # +32, same

    def test_the_sum_counts_compressed_bytes(self) -> None:
        self.assertLess(gz(b"a" * 10000), 100)
        self.assertGreater(totals()["home"]["styles"], totals()["every page"]["styles"])


if __name__ == "__main__":
    for template, sizes in totals().items():
        print(template, {kind: f"{size / KB:.1f} KB" for kind, size in sizes.items()}, "runtime:", runtime_size()[1])
