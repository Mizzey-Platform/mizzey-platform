# Feature Specification: the console warning and the site credit

**Feature Branch**: `085-console-warning-and-credit`

**Created**: 2026-12-22

**Status**: Draft

**Work type**: requirement (our addition, not owed; see Classification)

**PBI**: none. No register row owns a console warning or a credit, so no PBI accepts this spec and no row moves.

**Input**: the owner's decision of 21 December 2026, as part of the launch security work. Two things: a warning in
the browser's developer console, the way large sites print one, so a shopper who is talked into pasting code there is
told it is a scam; and a credit for who designed and built the store, shown only in that console and in a
`/humans.txt` file, behind one setting that is off and empty by default.

## Classification

No register row asks for a console warning or for a credit. The nearest rows are context for the work, not a source
of it: the store is secure (NFR-05), fast (NFR-02), found by search engines without stray content (NFR-03), carries
no hard-coded interface text (NFR-04a), runs on current browsers (NFR-14), keeps its administration in English
(ADM-159) and keeps sensitive settings with the Owner (ROLE-08).

Both parts are our addition, recorded as such. They reduce nothing that is owed, they promise no security outcome
(a warning informs a person, it cannot stop one), and they change no page a customer sees: the console is a
developer tool, and the credit is printed nowhere on the store's pages, emails or search listings.

## Register trace [checked]

The rows this work must keep whole. None of them asks for the warning or the credit.

| ID | Scope | Stage | Register wording (short, verbatim) |
|---|---|---|---|
| NFR-05 | P1 | S1 | HTTPS, secure password storage, RBAC, admin protection, input validation, rate limiting, secret management, dependency updates |
| NFR-02 | P1 | S1 | Image optimisation, lazy loading, caching and CDN |
| NFR-03 | P1 | S1 | Clean URLs, meta, sitemap, robots, canonical, breadcrumbs, structured data, alt text |
| NFR-04a | P1 | S1 | No hard-coded text anywhere in the storefront interface |
| NFR-14 | P1 | S1 | Current Chrome, Safari, Edge, Firefox plus mobile browsers |
| ADM-159 | P1 | S1 | Administrative interface in English, presented consistently across the standard store screens and the screens built in this engagement |
| ROLE-08 | P1 | S1 | Owner / Super Admin: full access including roles, sensitive settings, audit logs |

## Context rows (no obligation here)

| ID | Scope | Why it matters here |
|---|---|---|
| DOD-08 | P1 | "Settings needed for operation documented": the new setting is not needed for operation, but it gets its row in `docs/settings-needed-for-operation.md` so no setting on the store is undocumented |
| NFR-04 | P1 | English is the default locale and Arabic is fully supported: the warning follows the page's language |
| MKT-14 | P1-L | Missing pages are listed for staff: while the credit is off, `/humans.txt` is a missing page like any other |
| MKT-15 | P1 | Sitemap and robots file: neither names `/humans.txt` |
| ROLE-07, ROLE-09 | P1, P1-L | Shop manager (Admin) does not hold the capability that opens the new setting |

## Open contract items

- None opened by this spec. No open contradiction in `docs/scope/open-items.json` touches a traced row.

## What was found (read on 22 December 2026, nothing run on a site)

| # | Where | What it does |
|---|---|---|
| F-1 | `mizzey-site/src` and `mizzey-theme` | No `Content-Security-Policy` header is sent by our code, so an inline script needs no nonce or hash today. `Security\Disclosure` (specs/007) removes every generator mark; nothing may bring a version or a product name back |
| F-2 | `mizzey-theme/inc/performance.php` (`script()`), `Marketing\TagManager` (`consent-default.js`), `I18n\LanguagePreference::cachedPageScript` (`language-cache.js`) | The house pattern for a tiny script: a file under `assets/`, read by PHP, a placeholder replaced, printed with `wp_print_inline_script_tag` and an `id`. No request, no handle, no dependency |
| F-3 | `tools/tests/test_byte_budgets.py` | Site scripts printed on every page are listed in the "every page" set and counted gzip-compressed as shipped; a script module imported after the page's load event (the phone's feel, the terms popup) is on a budget of its own and in no page's load. With the runtime as recorded (16,070 B), the script room left on this branch on 22 December, the import line in `ui.js` included, is 52 bytes on home, 123 on the product page and 234 on term pages: too little for the warning printed inline, which is why it is a module (DT-1) |
| F-4 | `mizzey-theme/assets/css/tokens.css` | `--mizzey-color-brand-royal-indigo: #263B73` and `--mizzey-color-brand-persimmon: #FF6A4A` |
| F-5 | `mizzey-site/src/SecondRelease/ReleaseSwitch.php`, `Emails\Transport`, `Seo\SearchSettings`, `Marketing\TagManager` | There is no single Mizzey settings screen. Each store setting is its own page under WordPress's Settings menu. The two that only the Administrator opens (`manage_options`) are Second release and Email delivery; `ReleaseSwitch` is the model: Settings API, `register_setting` with a sanitise callback, off by default |
| F-6 | `mizzey-site/src/Roles/` | No Mizzey role is granted `manage_options`. Shop manager, Marketing and the Stock feed role cannot open a `manage_options` page |
| F-7 | `mizzey-site/src/Performance/PageCachePurge.php` | Saving a setting drops every stored page, in both languages, so a page stored with an old credit is not served after a change |
| F-8 | `specs/071-in-place-navigation` | Pages are swapped without a reload. A script printed in the page can be met again after a swap, so it must print once per document |
| F-9 | `mizzey-site/languages/` | The plugin's own strings are translated to Arabic in `mizzey-site-ar.po`; Store words reads the same strings (`StoreWords\StringScanner`) |

## Contractual acceptance criteria [checked]

| # | Criterion | Traces | Status |
|---|---|---|---|
| AC-1 | With the warning in place, every storefront and My Account page still loads with no added request and no added dependency before its load event (the warning's module is fetched after it), and every page's scripts stay inside the byte budgets that stand on main | NFR-02 | provisional |
| AC-2 | The warning's headline and sentence are translatable strings of the site, printed in English on an English page and in Arabic on an Arabic page | NFR-04a | provisional |
| AC-3 | On current Chrome, Safari, Edge and Firefox and on mobile browsers the console script never throws and never changes what the page does, with the console open, closed, missing or replaced | NFR-14 | provisional |
| AC-4 | The credit setting is changed only by an Administrator, through WordPress's own settings save with its nonce; its text and link are validated on save, and nothing typed there can run as script or break out of where it is printed | NFR-05, ROLE-08 | provisional |
| AC-5 | The warning and the credit add no generator mark, version or product name, and nothing is printed in wp-admin, on the sign-in screen of WordPress, in REST answers, feeds or emails | NFR-05 | provisional |
| AC-6 | The credit never appears in a title, a meta tag, structured data, the sitemap, the robots file or the visible page; `/humans.txt` is answered with a header that keeps it out of search indexes | NFR-03 | provisional |
| AC-7 | The setting's screen is in English and is built with WordPress's own settings form, like the other store settings under Settings | ADM-159 | provisional |

Provisional until checked on staging through real browser requests. These criteria say that owed rows stay whole.
The warning and the credit themselves are not owed and are not accepted against a register row.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - A shopper is told to paste something into the console (Priority: High)

Someone on a chat tells a shopper to open the developer tools and paste a line "to get a discount".

1. **Given** any storefront or My Account page in English, **When** the console is opened, **Then** it shows a large
   "Stop!" in the store's colours and under it one sentence: this is a browser feature for developers, and if someone
   told you to paste something here it is a scam that can give them your account (AC-2).
2. **Given** the same page in Arabic, **Then** the headline and the sentence are in Arabic (AC-2).
3. **Given** the shopper moves between pages in place, **Then** the warning is printed once for the document, not
   once for every page (FR-004).
4. **Given** a browser whose console is missing or replaced by an extension, **Then** the page works exactly as
   before and no error is raised (AC-3).

### User Story 2 - The Administrator turns the credit on (Priority: Medium)

1. **Given** a fresh site, **Then** Settings, Site credit shows the box unticked and both fields empty, the console
   shows the warning only, and `/humans.txt` answers 404 (FR-010, FR-014).
2. **Given** I tick "Show the credit", type the credit line and a link and save, **Then** the console shows the
   credit as one plain line after the warning, and `/humans.txt` answers 200 as plain text with the same line and
   link (FR-011, FR-013).
3. **Given** the box is ticked and the text is empty, **Then** nothing is printed and `/humans.txt` answers 404
   (FR-010).
4. **Given** I untick the box and save, **Then** the next page load shows no credit and `/humans.txt` answers 404
   again, with the page cache on (FR-015).

### User Story 3 - Someone who is not the Administrator (Priority: Medium)

1. **Given** I am a Shop manager or the Marketing role, **Then** Site credit is not in my Settings menu and its
   address refuses me (AC-4).
2. **Given** a forged save without the nonce, or from a user without the capability, **Then** nothing is stored
   (AC-4).

### Edge Cases

- **Text that looks like code.** A credit of `</script><script>alert(1)</script>` or one holding `%c`, quotes or a
  line break is stored as plain text on one line and printed as plain text. It is passed to the console as a value,
  never as the format string, and is encoded so it cannot close the data tag (FR-012).
- **A link that is not a web address.** Only `http` and `https` are kept. `mailto:`, `tel:`, `javascript:` and
  anything else are saved as empty, so the credit cannot become a contact (FR-009).
- **Too long.** The text is cut at 120 characters on save; a link longer than 200 characters is emptied, since a cut
  address would usually be broken (FR-009).
- **Signed-in staff on the storefront.** They see the same warning. Staff accounts are the more valuable target.
- **wp-admin and the WordPress sign-in screen.** Nothing is printed there (AC-5).
- **Language prefix.** Only the root `/humans.txt` is answered. `/ar/humans.txt`, `/humans.txt/` and `/HUMANS.TXT`
  are missing pages.
- **A real file.** If a server ever holds a file named `humans.txt` in the web root, the server sends that file and
  this code is never asked. None is shipped.
- **Other methods.** `/humans.txt` answers GET and HEAD. Anything else falls through to WordPress.
- **Script off.** With scripts off there is no console warning to show and nothing else changes.
- **Automated browsers.** The warning uses `console.log` only, never `warn` or `error`, so a check that fails on
  console errors or page errors stays green and no silence switch is needed.

## Native coverage

| Need | What covers it | Gap |
|---|---|---|
| A console warning | Nothing in WordPress, WooCommerce or CoreX | One class and one script file of ours |
| A setting only the Administrator changes | WordPress's Settings API with `manage_options`, as `ReleaseSwitch` uses it | None |
| Serving `/humans.txt` | WordPress serves `robots.txt` through `do_robots`; it has no humans file | One early callback of ours that answers the one path |
| Keeping pages fresh after a setting change | `PageCachePurge` already drops stored pages when a setting is saved | None |
| Arabic wording | The plugin's language file | Two new strings |

## Requirements

### Functional Requirements

**The warning (slice 1)**

- **FR-001 Where it prints.** `MizzeySite\Security\ConsoleNotice` registers one script module,
  `mizzey-site/console`, on `init` at priority 9 and never in wp-admin, and never enqueues it. The theme, on `init`
  at priority 10, names it as a dynamic import of `mizzey-theme/ui`, its every-page module, only when it is
  registered: WordPress drops an enqueued module that has any unregistered dependency, so with the plugin off or
  older `ui.js` must still load. It is in the import map of every page the theme renders (the
  storefront, cart, checkout and My Account) and loaded with none of them; `ui.js` imports it in a timer after the
  page's load event, with the phone's feel. Its words are the module's data (`script_module_data_mizzey-site/console`),
  which WordPress prints as a JSON tag, `id="wp-script-module-data-mizzey-site/console"`. Nothing is registered in
  wp-admin. Other requests register the module but never enqueue it or print its data, so nothing reaches
  `login_footer`, REST answers, feeds or emails (AC-5). The warning prints a moment after the page
  has loaded (22 December 2026: printed inline, it put the home, product and term pages over their D-21 budgets).
- **FR-002 The script.** The source is `mizzey-site/assets/console-warning.js`, a module with no import and no
  export. It reads the three values (headline, sentence, and the credit line or an empty string) from its own data
  tag, and holds the two colours. It has no dependency and no network call of its own (AC-1).
- **FR-003 It never throws and never blocks.** The whole body is inside `try` and `catch`, it returns at once when
  its data, `window.console` or its `log` is missing, and it runs only after the page's load event, in a timer, so
  after the page's own work. It reads nothing from the page but its data tag and writes nothing to it but one flag
  (AC-3).
- **FR-004 Once per document.** It sets `window.mizzeyConsole` and does nothing when the flag is already set, so an
  in-place page change does not print the warning again (F-8).
- **FR-005 The words.** Two strings in the `mizzey-site` text domain, with their Arabic in the plugin's language
  file. English: the headline "Stop!" and the sentence "This is a browser feature for developers. If someone told
  you to copy and paste something here, it is a scam and could give them access to your account." The Arabic says
  the same thing in natural Arabic, written for sense and not word for word. PHP prints the strings of the page's
  language only, so a page carries one language (AC-2).
- **FR-006 The look.** The headline is printed with the console's `%c` style: Persimmon `#FF6A4A` bold text at 40 px
  on a Royal Indigo `#263B73` ground with padding, so it reads the same on a light and a dark console. The sentence
  is printed at 16 px in the console's own text colour. The two colour values are written in `console-warning.js`,
  and a unit test fails when they differ from `--mizzey-color-brand-persimmon` and `--mizzey-color-brand-royal-indigo`
  in `mizzey-theme/assets/css/tokens.css`. Headline and sentence are passed as values after the format string
  (`'%c%s'`), never joined into it.
- **FR-007 Size.** `console-warning.js` as shipped is at most 512 bytes and at most 320 bytes gzip-compressed. It
  is in no page's script list of `tools/tests/test_byte_budgets.py` but on its own "console warning" budget, as the
  other modules fetched after the page are, and no page's budget number is changed. The data tag with the Arabic
  strings and no credit is at most 1,024 bytes (AC-1).
- **FR-008 No switch.** The warning has no setting. It is printed on every store that runs this plugin with the
  Mizzey theme: the theme's `ui.js` imports it, so under another theme nothing prints.

**The credit (slice 2)**

- **FR-009 The setting.** `MizzeySite\Security\SiteCredit` holds the setting Site credit (capability `manage_options`),
  registered with the Settings API like `ReleaseSwitch`. Its screen is a tab of CoreX, Site and security, since
  specs/092 slice 2; it was first under Settings. One option, `mizzey_site_credit`,
  holds three fields: `on` (`yes` or `no`, default `no`), `text` (default empty) and `link` (default empty). The
  sanitise callback keeps `on` to `yes` or `no`; makes `text` one line of plain text, at most 120 characters, with
  tags removed, invisible marks (U+200B, U+200E, U+200F, U+061C, U+2060, U+FEFF) removed so a line of them alone is
  empty, the joiners U+200C and U+200D kept, and control characters, line breaks, line and paragraph separators and
  direction overrides turned into spaces, then runs of spaces collapsed and the ends trimmed; and keeps `link` only
  when it is a valid `http` or `https` address written in Latin letters of at most 200 characters, otherwise empty,
  with a settings notice that names the dropped address as not kept (AC-4, AC-7).
- **FR-010 When the credit shows.** The credit is live only while `on` is `yes` and `text` is not empty. The link
  is optional. While it is not live, no credit is printed anywhere and `/humans.txt` is a missing page.
- **FR-011 The console line.** While live, the credit is one more `console.log` after the sentence: the text, then
  a space and the link when there is one, in the console's default style.
- **FR-012 Safe printing.** The data is encoded by WordPress's script module data printer with `JSON_HEX_TAG`, so
  no value can end the data tag, and read with `JSON.parse`. The credit is passed to `console.log` as a value after a `'%s'`
  format, so `%c`, `%s` or `%o` typed in the setting print as typed (AC-4).
- **FR-013 The humans file.** While live, a GET or HEAD for exactly `/humans.txt` under the home address answers
  200 with `Content-Type: text/plain; charset=utf-8`, `X-Content-Type-Options: nosniff`, `X-Robots-Tag: noindex`
  and `Cache-Control: no-cache`. The body
  is the line `/* TEAM */`, the credit text, and the link on the next line when there is one. Nothing else: no
  software, no version, no date, no person the setting did not name (AC-5, AC-6).
- **FR-014 Otherwise 404.** While the credit is not live the callback does nothing, and WordPress answers the
  address as it answers any unknown address: the store's Not found page with status 404.
- **FR-015 Fresh at once.** After the setting is saved, the next request for a page and for `/humans.txt` shows
  the new state, with the page cache on. The existing purge on a saved setting covers stored pages (F-7); the
  humans answer is never stored by our page cache.
- **FR-016 Nowhere else.** `mizzey_site_credit` is read only by `SiteCredit` and, through it, `ConsoleNotice`. No
  theme file, block, email, invoice, structured data, meta tag, sitemap or robots line reads it. A unit test greps
  the two source trees for the option name outside those two classes (AC-6).
- **FR-017 A credit, not a contact.** The screen's description says what the setting is: one line that credits who
  designed and built the store, in the form "Designed and built by" followed by a name, shown only in the browser
  console and in `/humans.txt`. It says the line is not a support contact. The description names no one, and
  neither the code, the tests, the fixtures nor the language files hold a name or a link for the credit.
- **FR-018 The settings document.** `docs/settings-needed-for-operation.md` gains one row: Site credit, what it
  does, Owner only, one value for both languages, default off and empty, and nothing shown when empty.
- **FR-019 Admin text.** Every label and description is English, in the `mizzey-site` text domain (AC-7).

### Hooks used, one per change

| Change | Hook or mechanism | Ours or theirs |
|---|---|---|
| The console script | `init` at priority 9 (register the module, front end only), `script_module_data_mizzey-site/console` (its words); the theme's `mizzey-theme/ui` names it as a dynamic import when it is registered | WordPress's script modules, our callbacks |
| The setting's page | `admin_menu` with `add_options_page`, `admin_init` with `register_setting` | WordPress's Settings API |
| `/humans.txt` | `parse_request` (action), early, exact path match, then the answer and exit | WordPress's hook, our callback |
| Dropping stored pages on save | None added: `PageCachePurge` on a saved option | Existing |

### Key Entities

- **`mizzey_site_credit`** (option): `on`, `text`, `link`. Empty and off on every new site. It holds what the
  Administrator typed and nothing else.

## Decisions taken

Decided here with the recommended option, under the owner's standing instruction of 20 December 2026. The prefix is
DT so these are not read as entries of `DECISIONS.md`.

| # | Decision | Reason |
|---|---|---|
| DT-1 | The script is a module `ui.js` imports after the load event, its words a module data tag (22 December 2026; it was printed inline in the footer) | Printed inline it cost every page about 300 bytes of script and put the home, product and term pages over the D-21 budgets after main moved on; imported after the load event it costs the first paint nothing, and no budget is raised. The data tag is WordPress's own way to give a module its values |
| DT-2 | PHP prints the strings of the page's language only | The page carries about half the bytes, and the wording stays an ordinary translatable string instead of text fixed in a script |
| DT-3 | Headline in Persimmon on a Royal Indigo ground; the sentence in the console's own colour | Indigo text alone is unreadable on a dark console. A headline that brings its own ground reads on both, and the pair measures about 3.8 to 1, enough for large bold text. The sentence must be readable above all, so it takes the colour the console already chose |
| DT-4 | The colours are constants checked against the theme tokens by a test, not read from the page's styles | Reading a custom property at run time costs bytes and touches layout. The test keeps the two in step |
| DT-5 | The warning has no setting and is always on | It is a safety notice. A switch is one more thing to get wrong and nobody gains from turning it off |
| DT-6 | No silence for automated browsers | It only uses `console.log`, which no check treats as a failure, and silence would stop the browser check from seeing it |
| DT-7 | No page's budget is raised; the module is on its own "console warning" budget | The budgets are the owner's numbers (D-21). Imported after the load event, the module is in no page's load (DT-1); only the import line in `ui.js` counts on every page. The file is capped at 512 bytes and 320 gzip-compressed (FR-007); if the built script cannot meet the cap, the slice stops and reports |
| DT-8 | One new page under Settings, "Site credit", for Administrators only | There is no single Mizzey settings screen (F-5); store settings are pages under Settings, and the two launch switches the Administrator alone holds sit there. `manage_options` is held by no other Mizzey role (F-6) |
| DT-9 | One option with three fields, and the Administrator types the whole credit line | "One setting" for whoever uses it, one read for the code. A free line keeps every word of the credit out of the code and the language files |
| DT-10 | The text is required for the credit to be live; the link is optional | A link with no words is not a credit. A name with no link is |
| DT-11 | Only `http` and `https` links | A `mailto:` or `tel:` link would turn the credit into a contact, which it must never be |
| DT-12 | `/humans.txt` carries the credit and the link only | specs/007 removed every generator mark. A humans file that lists the software would put it back |
| DT-13 | `X-Robots-Tag: noindex` on the humans file, and no line for it in the sitemap or the robots file | The credit is never part of the store's search presence. A `Disallow` line would only advertise the file |
| DT-14 | `Cache-Control: no-cache` on the humans file | Off means off at the next request, also behind a CDN. The file is a few bytes and rarely asked for |
| DT-15 | Off or empty means WordPress's normal 404, not an empty 200 or a 410 | The address then behaves like any address the store does not have |
| DT-16 | Changing the setting is not written to the staff activity log | It is not a security event and gives no access. The log stays for what ADM-134 names |
| DT-17 | The Arabic wording is written for sense and goes through the content writing review before go-live like every other sentence | The owner's standing rule for Arabic text |
| DT-18 | The site scenario is t182 | t178 is the highest on main; t179, t180 and t181 are taken by open branches |

## For the owner

- No contradiction with the register was found. Nothing here is owed, and nothing owed is changed.
- The register has no row for a credit on the store. The setting ships off and empty, and this spec does not turn
  it on anywhere: not on a test site's default, not on staging, not in a release step. Turning it on is a decision
  made on the site, by its Administrator.
- While the credit is on, its words are in each page's source inside the console module's data tag. They are not content, a
  link or metadata, and they are in no other place.
- The warning is in no page's load, so no page's script budget changes; the module's own budget is 18 KB with the
  Interactivity runtime, as every budget counts it.

## Optional safeguards (not owed)

None beyond the warning itself, which is recorded above as our addition.

## Future or Option C items (not built)

| Item | Where it sits |
|---|---|
| A `Content-Security-Policy` header for the storefront | Not in this spec. If one is added later, the module and its data tag follow WordPress's script modules |
| A credit in the footer, the page or the emails | Not built and not offered by the setting |
| A warning in the wp-admin console | Not requested. Staff see the warning on the storefront |

## Success Criteria

- **SC-001**: Opening the console on an English and on an Arabic page shows the headline and the sentence in that
  language, once, and no error.
- **SC-002**: On a fresh site the credit appears nowhere and `/humans.txt` is 404; after an Administrator fills and
  ticks the setting, the console line and the file appear, and they go again when it is unticked.
- **SC-003**: `python -m unittest tools.tests.test_byte_budgets` passes with no page's budget number changed.
- **SC-004**: A search of the repository for the credit's name or link finds nothing, because none was written.

## Delivery stage

Contractual stage: S1 for every traced row. Engineering timing: Stage 4, December 2026, with the launch security
work, on specs/007 and specs/071.

## Slices

Each slice is built test first. Slices 1 and 2 ship together in one pull request, with t182 parts A and B. Unit tests use the PHP harness pattern of `tools/tests`
(`test_bosta_off_checkout.py` is the model); the site scenario is
`mizzey-site/tests/integration/t182-console-warning-and-credit.php`, grown slice by slice. Every slice ends with the
guards, the review, and a check through real browser requests (#246) with the console read in Chromium and WebKit.

### Slice 1: the warning

Criteria: AC-1, AC-2, AC-3, AC-5. FR-001 to FR-008.

Files: `mizzey-site/src/Security/ConsoleNotice.php`, `mizzey-site/assets/console-warning.js`,
`mizzey-site/mizzey-site.php` (require and register), `mizzey-site/languages/` (the two strings and their Arabic,
regenerated the way the plugin's other strings are), `tools/tests/test_byte_budgets.py` (the file gets its own
"console warning" budget), `mizzey-theme/assets/js/ui.js` and `mizzey-theme/functions.php` (the import after load),
`tools/tests/test_console_notice.py`, t182 part A.

- Unit (harness, no site): the module's data tag holds the English strings under an English locale and the Arabic under
  an Arabic one, and never both; the two colour constants equal the theme tokens; the file is at most 512 bytes and
  320 gzip, has no `import`, `fetch`, `XMLHttpRequest`, `console.warn` or `console.error`, and its whole body is in
  `try` and `catch`; the data tag with the Arabic strings is at most 1,024 bytes; strings holding `</script>` or
  `%c` come out encoded and as values; the module is registered and never enqueued, not in wp-admin, and the theme imports it only in `ui.js`'s after-load
  timer; it is on its own budget and in no page's list.
- Unit (script, in Node's `vm` with a stub `window`): with a console it logs twice, headline then sentence; run
  twice it logs twice in all; with no console, with a console lacking `log`, and with a `log` that throws, it
  returns without an error.
- Site (t182 A, over HTTP): the home page, a product page, the cart and My Account carry exactly one
  `wp-script-module-data-mizzey-site/console` data tag, in each language with that language's strings, and name the
  module in their import map; no page loads `console-warning.js` with it (no `<script src>` or `<link>` for it), and
  none gains a generator mark; a wp-admin screen and `wp-login.php` carry no data tag.
- Browser check at 1440 and 390, both languages: the console shows the headline and the sentence once, a moment after the page has loaded, a second
  page reached in place adds nothing, and no page error is recorded.

Run: `python -m unittest tools.tests.test_console_notice tools.tests.test_byte_budgets`; on a test site,
`python mizzey-site/tests/integration/run.py --wp ../app/wp --only t182`.

### Slice 2: the credit

Criteria: AC-4, AC-6, AC-7. FR-009 to FR-019.

Files: `mizzey-site/src/Security/SiteCredit.php`, `mizzey-site/src/Security/ConsoleNotice.php` (the third value),
`mizzey-site/mizzey-site.php`, `docs/settings-needed-for-operation.md`, `tools/tests/test_site_credit.py`, t182
part B.

- Unit (harness): the sanitise callback over a table of cases (off and on, text with tags, line breaks, control
  characters and 300 characters, links that are `https`, `http`, `mailto:`, `tel:`, `javascript:`, relative and too
  long); live only when on and text is not empty; the humans body for text alone and for text with a link, with no
  other line; the option name appears in no file of `mizzey-site/src` or `mizzey-theme` but the two classes; no
  file added by the slice holds a credit name or link, and the fixtures use a made-up line such as "Designed and
  built by Example Studio" with `https://example.com`.
- Site (t182 B): on a fresh site `/humans.txt` is 404 and the console script holds an empty credit; as
  Administrator, saving on with the example line makes `/humans.txt` 200 with `text/plain`, `noindex` and the two
  lines, and puts the line in the console script of a page fetched after the save, with the page cache on; on with
  empty text is 404; off again is 404 and the script is back to empty; `/ar/humans.txt` is 404; a Shop manager and
  the Marketing role get no menu entry and a refusal at the page's address and at `options.php`; the home page's
  head, structured data, the sitemap and `robots.txt` never hold the example line or link. The scenario leaves the
  option deleted.
- Browser check: with the example credit on, the console shows it as a third plain line; the visible page, the
  page title and the footer do not hold it.

Run: `python -m unittest tools.tests.test_site_credit`; `--only t182`. t23 and t78 (the sitemap and the robots file)
stay green.

## Known limits

- A warning informs. A person who ignores it can still paste code; the protections that matter stay the ones of
  specs/007, 008 and 009.
- The console is styled by each browser. The colours and sizes are honoured by Chrome, Edge, Firefox and Safari; a
  console that ignores `%c` shows the same words unstyled.
- While the credit is not live, a request for `/humans.txt` is a missing page and can appear in the missing pages
  list like any other unknown address.
- On a document that stays open across a language change made in place, the warning already printed stays in the
  first language. A full load prints the new one.
- The script room left on home, the product page and term pages is small (F-3: 52, 123 and 234 bytes with the
  runtime as recorded); the next slice that adds script to them manages it. The module itself counts in none of them.
- Under another theme, or a theme that does not import the module, the warning does not print (FR-008).

## Assumptions

- The web server sends every address that is not a real file to WordPress, as staging does today, so `/humans.txt`
  reaches the callback.
- The page's language is the one WPML reports for the request, as for every other string of the plugin.
- No `Content-Security-Policy` header is set by the server or the CDN in front of the store. If one is, the inline
  scripts of F-2 and WordPress's module tags need the same treatment, and this module follows them.
