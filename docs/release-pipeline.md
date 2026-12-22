# The release pipeline

How a tagged commit of `main` becomes the archive the staging server runs. Decided in D-16. The server's side
of a deploy is the server's own configuration and is not in this repository.

**This repository, its releases and its workflow artifacts are public. Nothing paid is ever put in any of
them.** While that holds, a release does not contain the translation plugin family.

## Making a release

```bash
git switch main && git pull
git tag v0.1.0
git push origin v0.1.0
```

`.github/workflows/release.yml` runs on a tag of the form `vX.Y.Z` and on nothing else. It refuses a tag whose
commit is not on `main`. A tag is an engineering build number: it is not the contract's first or second release
and it claims no acceptance, so the release is published as a pre-release titled "Staging build".

A release is never replaced. If a build is wrong, fix `main` and tag the next number.

## What the workflow does

| Step | With |
|---|---|
| Runs the tooling tests, the repository checks and the PHP lint | The same commands a pull request runs |
| Downloads WordPress core at the version `stack.lock.json` records as tested, and checks it against the checksum wordpress.org publishes | `python tools/release_pack.py fetch-core` |
| Checks out CoreX at the commit `corex.lock` pins and installs its dependencies | `node tools/corex-sync.mjs` |
| Builds the flat WordPress tree | `node tools/build-dist.mjs` |
| Adds WooCommerce, the carrier plugin and WP 2FA from wordpress.org at the versions `stack.lock.json` records, the Arabic language packs, and the manifest, and writes the archive and its checksum | `python tools/release_pack.py pack --tag <tag>` |
| Checks the checksum, and that the archive holds no paid plugin and no file the server owns | `sha256sum -c`, and the archive's own list of names |
| Publishes the two files as a release of this repository | `gh release create`, with the workflow's own token |

It uploads no workflow artifact and keeps no cache.

## The release

| | |
|---|---|
| Assets | `mizzey-<tag>.zip` and `mizzey-<tag>.zip.sha256` |
| Checksum file | One line, `<sha256>  mizzey-<tag>.zip`, which `sha256sum -c` reads |
| Layout | The WordPress root is the archive root, with no folder around it: `index.php`, `wp-admin/`, `wp-includes/`, `wp-content/` (CoreX's packages in `wp-content/vendor/` and its CLI in `wp-content/packages/cli/`, since CoreX v0.43.4), `corex-release.json`, `mizzey-release.json` |
| Entries | Files only, each `0644`, in path order, stamped with the commit's time |

Under `wp-content/`:

| Path | From |
|---|---|
| `plugins/corex-*` | CoreX at the pinned commit, every plugin and add-on its builder packages |
| `plugins/mizzey-site`, `themes/mizzey-theme`, `themes/corex` | This repository at the tag, without `tests/`, and the CoreX parent theme |
| `plugins/woocommerce`, `plugins/bosta-woocommerce`, `plugins/wp-2fa` | wordpress.org |
| `languages/`, `languages/plugins/` | The Arabic language packs of WordPress and of WooCommerce, from wordpress.org |

**Not in the archive, because the server owns it:**

| Path | Why |
|---|---|
| `wp-config.php` | The server supplies it |
| `wp-content/uploads` | Written at runtime |
| `wp-content/languages/wpml` | Written at runtime: the translation plugin generates its translation files there. Without a writable folder at this path the Arabic account and checkout address words (#242) do not load |
| `wp-content/mu-plugins` | Nothing is shipped there. The staging plugin is not part of a release |
| The five translation plugins | Paid. See below |

`mizzey-release.json` names the two runtime paths under `runtime_writable`, for the deploy to link to a writable
place.

## After a deploy: the Arabic storefront's records

A fresh install, or a release that adds a contracted page, needs the Arabic records and settings the storefront
relies on (specs/003, FR-016). Run once the translation plugins are active and set up with Arabic, and again after
every deploy; it keeps everything already there:

```bash
wp mizzey languages provision            # new pages are drafts until their copy is written
wp mizzey languages provision --publish  # when the copy is in place: publishes only the drafts it made
```

It never changes a page staff made or a status staff set, and it exits non-zero naming what is not in place. The Arabic endpoint words are placeholders (`orders-ar`) until
the client's wording is entered in WPML's string translation, which the command then keeps.

## After a deploy: the old Paymob plugin

Paymob was dropped as the card gateway (specs/073) and is in no release, but a site set up before that can still
hold its folder, `wp-content/plugins/paymob-for-woocommerce`. While it is there, it adds two columns to the orders
list and loads its admin sheet on the order screens, which restyles the list's page field and status tabs
(specs/084, FR-014). Run this once on staging and once on production, after the deploy. On a site without the
folder it does nothing.

On staging, where WP-CLI runs in the PHP container, take a backup first:

```bash
python3 mizzey-site/tests/staging/staging.py backup
docker exec mizzeystaging-php wp plugin is-installed paymob-for-woocommerce \
  && docker exec mizzeystaging-php wp plugin deactivate paymob-for-woocommerce \
  && docker exec mizzeystaging-php wp plugin delete paymob-for-woocommerce
```

On production, take the host's backup of the database and `wp-content/plugins` first, then run the same three
`wp plugin` commands with the production site's WP-CLI. Nothing else is touched: the gateway's saved settings stay
in the options table, unused.

Then check: open WooCommerce > Orders (`admin.php?page=wc-orders`) as an Administrator. Its page source holds no
`paymob-admin-css` stylesheet and no `paymob-for-woocommerce/assets/css/admin.css`, and the list has no Paymob
column. `wp plugin is-installed paymob-for-woocommerce` now exits non-zero.

## After a deploy: the store's address list

Refresh the address list from the courier after every deploy, so the store never answers a shopper from the bundled
list while it waits for the courier's (specs/080, FR-009). An order sent to the courier before that refresh lands goes
without the courier's district id; its district is in the notes.

```bash
wp cron event run mizzey_address_directory_refresh
```

Then check WooCommerce, Settings, Shipping, Address list: Last attempt says Updated and Source says bosta. If the
courier does not answer at deploy, the bundled list stays, the refresh tries once more 15 minutes later and then
daily; run the command again when the courier answers. Each result is also logged (`mizzey-address-list`).

## After a deploy: how long an unpaid order holds its stock

An unpaid card order holds its stock for 30 minutes (specs/070, FR-010). Run once on staging and once on production,
after the deploy. It writes 30 only when the setting is unset or still WooCommerce's own 60, so a value staff chose, before
or after, is kept; run again, it changes nothing. When the write fails it says so and can be run again, and it warns when
WooCommerce's stock management is off, because then no stock is held or released:

```bash
wp mizzey security order-baseline
```

Then check WooCommerce, Settings, Products, Inventory: Hold stock (minutes) says 30, or the value staff chose.
Never set it under 25: PayTabs' payment page lives 20 minutes (`paypage_ttl`, sent with each payment). WooCommerce
checks for unpaid orders every 30 minutes, so at 30 an order is released 30 to 60 minutes after its last change.

## The translation plugin family

`mizzey-release.json` lists the five plugins under `plugins.server_supplied`, each with its folder, the version
`stack.lock.json` records, and the file that carries its header:

```json
{"slug": "sitepress-multilingual-cms", "version": "5.3.0", "main_file": "sitepress-multilingual-cms/sitepress.php"}
```

The server adds them at deploy time from a folder of its own and checks each `Version:` header against that
list. The packer refuses a built tree that already holds one, and the workflow checks the finished archive
again before it publishes.

When the owner makes the repository private, moving them into the release is its own pull request. Until then
no change here may fetch, cache or publish them.

## Trying the build on a developer's machine

```bash
node tools/build-dist.mjs
python tools/release_pack.py pack --tag v0.0.0 --out ../app/release
```

This writes the two files and publishes nothing.

## Limits, stated plainly

- **The CoreX vendor tree is the production one**, installed by CoreX's builder into `wp-content/vendor/`, with
  the CLI whole (corex#201 was fixed in v0.42.1). The manifest records it as `corex.vendor`. The server must
  refuse every request under `/wp-content/vendor/` and `/wp-content/packages/`, where it refused `/vendor/`
  for releases built on CoreX v0.42.0.
- **A language pack is whatever wordpress.org serves for that version on the day of the build.** Translators
  update packs after a release, so two builds of the same tag on different days can differ there, and the
  manifest records each pack's checksum.
- **The server should refuse `/mizzey-release.json`** as it refuses `/corex-release.json`.
