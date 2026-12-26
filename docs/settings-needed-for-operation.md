# Settings needed for operation

This document lists the settings your team uses to run the store: where each one is, what it does, who may change it,
whether it is set per language or once for both, its default, and what happens when it is left empty.

**Who may change a setting.** Owner is the WordPress role Administrator. Manager is Shop manager. Content is Editor.
Marketing is the agency's role. The owner may change every setting below, so the "Who" column names the others who may.
The administration is in English.

**Languages.** "Each" means the setting has its own value in English and in Arabic. "Both" means one value serves both.

**Preview.** Pages, the home page and promotional banners have WordPress's own Preview. Categories, brands,
collections, the product page settings, the store contact and the store words have a Preview button beside the save
button. It opens the page with what you typed, for you only, under a bar that leads to the other language and back to
editing. Nothing is saved until you press the save button. What a screen refuses, such as a wrong address or a wrong
time, is said on the screen and on the preview.

## Header, strip, footer and menus

Open Appearance, Editor, Patterns, Header or Footer, and choose the block. The editor shows the part as the store shows
it, and each change before you save it. For Arabic, choose Arabic in the bar at the top of the administration first.

| Setting | What it does | Who | Language | Default | When empty |
|---|---|---|---|---|---|
| Header: Style | White with the logo at the start, Royal Indigo with the logo at the start, or White with the logo centred | Manager | Both | White, logo at the start | White, logo at the start |
| Header: Site logo | The store's logo in the white header, the white footer, the phone menu and the error page | Manager | Both | None | The store's name is shown |
| Header: Logo for the Indigo header | The logo on the Royal Indigo header. It is offered when that style is chosen | Manager | Both | None | The site logo is shown |
| Header: Menu of the category row | The menu beside the logo | Manager | Each, through the menu's translation | The menu titled "Mizzey header" | The default menu is used |
| Header: Help link | Where Help leads | Manager | Each, through the page's translation | None | Help is hidden |
| Announcement strip: Variant | One fixed message, or up to three in turn | Manager | Both | Fixed | Fixed |
| Announcement strip: Messages | The words, the link words and the link address of each message | Manager | Each | None | The strip is hidden |
| Footer: Style | Royal Indigo or white | Manager | Both | Royal Indigo | Royal Indigo |
| Footer: Logo for the Indigo footer | The logo on the Royal Indigo footer. It is offered when that style is chosen | Manager | Both | None | The store's name is shown |
| Footer: Columns | The menu of each column, and whether it is wide or under the column before it | Manager | Each | None | The column is hidden |
| Footer: Customer care | The menu of the contact lines. The WhatsApp link comes first | Manager | Each | None | Only the WhatsApp link is shown, when there is a number |
| Footer: Legal line | The line at the foot of the page | Manager | Each | Empty | The year and the store's name |
| Menus: Appearance, Editor, Navigation | The links of each menu | Manager | Each | None | The menu is hidden |

## Home page

Open Pages and edit the home page. The English and the Arabic home page are two pages, each with its own sections,
words and pictures.

| Setting | What it does | Who | Language | Default | When empty |
|---|---|---|---|---|---|
| Section: Hero | One banner or a slider, each with a picture, a headline, a line and a button | Manager, Content, Marketing | Each | None | The section is hidden |
| Section: Trust signals | Short promises with an icon and a link | Manager, Content, Marketing | Each | None | The section is hidden |
| Section: Category shortcuts | The categories marked "Show on the home page" | Manager, Content, Marketing | Each | None | The section is hidden when no category is marked |
| Section: Products | A row of products: newest, on sale, featured, by badge, category or collection, or chosen by hand | Manager, Content, Marketing | Each | Newest | The section is hidden when it has no product |
| Section: Deals | A row of offers on the Indigo panel, with the same choices | Manager, Content, Marketing | Each | By badge | The section is hidden when it has no product |
| Products and Deals: View all link | Where "View all" leads | Manager, Content, Marketing | Each | Empty | It leads where the products come from: the category, the collection, or the shop filtered or sorted the same way. A row chosen by hand has no link, and a Deals panel chosen by hand leads to the products on sale |
| Section: Featured collections | The collections marked "Show on the home page" | Manager, Content, Marketing | Each | None | The section is hidden when no collection is marked |
| Section: Offer banner | One picture with words and a button | Manager, Content, Marketing | Each | None | The section is hidden |
| Section: Brand highlights | The brands marked "Show on the home page", by name or picture | Manager, Content, Marketing | Each | By name | The section is hidden when no brand is marked |
| Section: Sign-up prompt | The words and the button of the email sign-up | Manager, Content, Marketing | Each | Empty | The shipped words are shown |

## Categories, brands and collections

Open Products, then Categories, Brands or Collections, and edit one. The Arabic record is edited through WPML.

| Setting | What it does | Who | Language | Default | When empty |
|---|---|---|---|---|---|
| Name | The page's title and its name in menus | Manager. Marketing on collections | Each | None | A name is required |
| Slug | The address of the page | Manager. Marketing on collections | Each | From the name | It is made from the name |
| Description | The text under the title | Manager. Marketing on collections | Each | Empty | No text is shown |
| Parent category | The category it is inside | Manager | Each | None | It is a main category |
| Show in the main menu (categories) | Whether the menus of categories list it | Manager | Both | On | Not applicable |
| Thumbnail | The picture of a category in menus, shortcuts and at the top of its page; a brand's logo | Manager | Both | None | A category shows a plain tile, a brand its initials |
| Collection picture | The picture of the collection | Manager | Both, or the Arabic record's own | None | The page opens with its words only |
| Banner picture and Banner link | The picture at the top of the page and where it leads | Manager | Both, or the Arabic record's own | None | The record's own picture is used |
| Alternative text of each picture | The words read out in place of the picture | Manager | Each | Empty | The picture's own text in the media library. With neither, it is taken as decoration |
| Show on the home page, Position on the home page | Whether the home page shows it, and in which place | Manager | Both | Off, 0 | It is not shown |
| Product order | The products staff place first. Featured products follow, then the newest | Manager | Both | None placed | Featured products first, then the newest |
| SEO title, Meta description | What search engines show | Manager | Each | Empty | Made from the name and the description |
| Canonical address (override), Search engines | Another address as the main one, or keep the page out of search engines | Manager | Each | Empty, indexed | The page's own address, indexed |

## Products, badges and filters

| Setting | What it does | Who | Language | Default | When empty |
|---|---|---|---|---|---|
| Products, edit: Badges | New, Trending, Limited, Best Seller on the card | Manager | Both | None | No badge |
| Products: the star (Featured) | Puts a product near the top of its lists | Manager | Both | Off | Newest first |
| Products, edit: Video address | The video in the gallery. A wrong address is named on the screen, and the old one is kept | Manager | Both | None | No video |
| Products, edit: SEO title, Meta description, Canonical address (override), Search engines | What search engines show | Manager | Each | Empty | Made from the product's name and text |
| Products, Attributes: Show as a filter | Whether shoppers can filter by the attribute | Manager | Both | On | Not applicable |
| Products, Attributes, Configure terms: Swatch colour | The colour shown for a value | Manager | Both | None | The value is shown as text |
| WooCommerce, Settings, Products: Default product sorting | The order of the shop, category, brand and collection pages before the shopper sorts them | Manager | Both | Your product order, then featured products, then the newest | A choice is always set |
| Pages, Shop: title, excerpt and featured image | The shop page's title, text and picture | Manager, Content | Each | "All products", none, none | No text, and no picture |

## Product page, deliveries and holidays

Open WooCommerce, Settings, Products, Product page.

| Setting | What it does | Who | Language | Default | When empty |
|---|---|---|---|---|---|
| Returns summary | A short line about returns beside the product | Manager | Each | Empty | The English is used on Arabic pages. With neither, nothing is shown |
| Return policy page | The page the line leads to | Manager | Both, followed to its translation | None | The line has no link |
| Authenticity statement | A short line about authenticity | Manager | Each | Empty | As for the returns summary |
| Authenticity page | The page the line leads to | Manager | Both, followed to its translation | None | The line has no link |
| Delivery estimate, from and to | Working days used when the address is not known | Manager | Both | 2 and 5 | With 0 as the highest number, no estimate is shown |
| Delivery estimate for each shipping zone | Working days of one zone, for example 1-3 | Manager | Both | Empty | The default estimate is used |
| Delivery date shown | A range of dates, or the latest date | Manager | Both | Range | Range |
| Delivery working days | The days that count | Manager | Both | Saturday to Thursday | The default days are used |
| Order cut-off time (Cairo) | Orders after it count from the next working day | Manager | Both | 14:00 | 14:00 |
| Holidays (no delivery) | Dates that do not count, one a line, as 2026-12-25. A wrong line is named on the screen and left out | Manager | Both | None | No holiday |
| WooCommerce, Settings, Shipping, a zone, a rate: Delivery estimate (English) and (Arabic) | The words shown with one shipping rate | Manager | Each | Empty | No words are shown |
| WooCommerce, Settings, Shipping, Carrier statuses | Which order status each carrier status means | Manager | Both | The shipped list | A code with no mapping never moves an order: the order is marked for review |

## Store settings

Open WooCommerce, Settings.

| Setting | What it does | Who | Language | Default | When empty |
|---|---|---|---|---|---|
| General, Store contact: WhatsApp number | The WhatsApp link across the store | Manager | Both | Empty | No link is shown |
| General, Store contact: WhatsApp greeting | The message a chat opens with | Manager | Each | Empty | The English is used. With neither, the chat opens empty |
| General: Keep a guest's cart for (days) | How long a guest's cart is kept, 1 to 365 days | Manager | Both | 30 | 30 |
| General: Combine promotions | Whether several promotions may apply to one order | Manager | Both | Off | One promotion applies to an order |
| General, Invoices | The seller's details, the note at the foot and the number prefix of invoices | Manager | Both | Empty, INV- | The detail is left off |
| General, Google sign-in: Client ID, Client secret | Sign-in with Google is offered once both are set | Manager | Both | Empty | The Google button is hidden |
| Products, Inventory, Stock source: Store default | Where each product reads its stock from: the ERP, or the store's own stock. A product can also choose for itself, on its Inventory tab | Manager | Both | The ERP | The ERP |
| Products, Inventory, Stock source: ERP off | Every product reads the store's own stock, whatever it is set to. Turn it off to return each product to its own setting | Manager | Both | Off | Not applicable |
| Products, Stock sheet | Download the items on the store's own stock, type the counted pieces beside each SKU, and upload the file to see what each row would do. The upload is only checked; stock changes when you give a reason and press Apply, less what sold since counting started. The last sheet can be undone for 7 days | Manager | English | No sheet open | An .xlsx or .csv file with the columns SKU and Counted, up to 5,000 rows |
| Emails | Turns each email on or off, with its subject and heading, and the sender's name and address | Manager | Each | As shipped | The shipped words are used |

## Promotional banners

Open WooCommerce, Promotional banners, and add or edit one.

| Setting | What it does | Who | Language | Default | When empty |
|---|---|---|---|---|---|
| Content | The banner, written in the editor | Manager, Content, Marketing | Each | Empty | Nothing is shown |
| Shown from, Shown until | When it is shown, in Cairo time | Manager, Content, Marketing | Both | Empty | No limit |
| Where it is shown | Every page, the home page, the shop, or chosen pages and categories | Manager, Content, Marketing | Both | None | It is not shown |
| Order (in the list) | Which banner comes first | Manager, Content, Marketing | Both | The newest first | The newest first |

## Promotions

Open Marketing, Coupons, and add or edit one.

| Setting | What it does | Who | Language | Default | When empty |
|---|---|---|---|---|---|
| Apply automatically | The discount applies without a code | Manager | Both | Off | The shopper types the code |
| Promotion starts, Coupon expiry date | When it applies | Manager | Both | Empty | No limit |
| Maximum discount, Minimum items, First order only | Limits of the promotion | Manager | Both | Empty, off | No limit |
| Paused | Stops a promotion without deleting it | Manager | Both | Off | It runs |
| Welcome discount template, Welcome discount valid for (days) | The coupon a new customer receives | Manager | Both | None | No welcome discount is sent |

## Reviews

Open Products, Reviews. Every review waits there until it is approved, and a star rating is always required.
Owner, Manager and Content may approve. There is no setting to fill in.

## Screens of the store

| Screen | What it does | Who | Language | Default | When empty |
|---|---|---|---|---|---|
| CoreX, Site and security | One page with five tabs: Limits and bot check, Activity log, Email delivery, Second release and Site credit. The old addresses of these screens lead to it. Without the CoreX menu the same page stands under "Mizzey store" | Owner only | English | Not applicable | Never empty |
| WooCommerce, Search synonyms | Words and spellings that find the same products, one group a line | Manager | Both, in one list | Empty | Searches find only the words as they are written |
| WooCommerce, Store words | The store's own sentences. An empty box means the shipped words | Manager | Each | The shipped words | The shipped words are shown |
| WooCommerce, Languages check | Lists what one language has and the other does not. Nothing is set here | Manager | Both | Not applicable | It says that nothing is missing |
| WooCommerce, Popular now | The products an empty cart suggests, in the order chosen. A product out of stock is left out until it is back | Manager | Both, in one list | Empty | The empty cart shows no suggestions |
| WooCommerce, Sign-ups | The email sign-up list, to read and search | Manager | Both | Not applicable | It says that there is none |
| Settings, Search engines | Redirects, missing pages, sitemap, robots file and verification codes | Manager | Both | See the next section | See the next section |
| Settings, Marketing tags | The Tag Manager container and the product feeds | Manager, Marketing | Both | Empty | No tag is loaded |
| CoreX, Site and security, Email delivery | Shows how email is sent, and sends you a test message | Owner only | Both | Set on the server | WordPress sends email itself |
| CoreX, Site and security, Second release | "The second release is live" shows customers and staff the reorder button, account deletion and data requests, notification preferences and customer figures | Owner only | Both | Off | They are not shown |
| CoreX, Site and security, Site credit | One line crediting who designed and built the store, with an optional web address, shown only in the browser's developer console and in `/humans.txt`. Not a support contact | Owner only | Both, one value | Off and empty | Nothing is shown and `/humans.txt` is a missing page |
| CoreX, Site and security, Activity log | What staff changed, and when. Nothing is set here | Owner only | Both | Not applicable | It says that there is none |

## Search engines and redirects

Open Settings, Search engines.

| Setting | What it does | Who | Language | Default | When empty |
|---|---|---|---|---|---|
| Redirects | Sends an old address to a new one for good | Manager | Both | None | No redirect |
| Missing pages | Addresses visitors asked for that do not exist. Clear the list when you have read it | Manager | Both | Empty | Nothing is missing |
| The sitemap lists | Which kinds of page are in the sitemap | Manager | Both | All | A kind that is off is left out |
| Extra robots.txt lines | Lines added to the robots file | Manager | Both | Empty | The standard file |
| Google Search Console and Bing Webmaster verification codes | Prove the site is yours | Manager | Both | Empty | Not verified |
| Pages, edit: Search engines | A page's SEO title, meta description, canonical address and indexing | Manager, Content, Marketing | Each | Empty | Made from the page |

## Tags and consent

Open Settings, Marketing tags.

| Setting | What it does | Who | Language | Default | When empty |
|---|---|---|---|---|---|
| Tag Manager container | The container that holds every tracking tag. It respects the visitor's consent | Manager, Marketing | Both | Empty | No tag is loaded |
| Refunds in Google Analytics: Measurement id, API secret | Reports refunds and orders confirmed later | Manager, Marketing | Both | Empty | They are not reported |
| Product feeds | The two addresses to give Google Merchant Center and the Meta catalogue | Manager, Marketing | Each | Made by the store | Not applicable |
| Consent banner words | WooCommerce, Store words, Cookies | Manager | Each | The shipped words | The shipped words are shown |

## PayTabs connection

Card payments need four values that are kept on the server, never in the dashboard, so nobody can read or change them
from the administration. To set or change one:

1. Take the profile ID and the server key from the store's PayTabs account.
2. The store's hosting contact sets them in the server's configuration, under the names below.
3. Open WooCommerce, Settings, Payments, PayTabs. The Connection block says whether each value is set. It never shows
   the profile ID or the server key.

| Setting | What it does | Who | Language | Default | When empty |
|---|---|---|---|---|---|
| `MIZZEY_PAYTABS_PROFILE_ID` | Says which PayTabs profile receives the payments. Digits only | The store's hosting contact | Both | Set on the server. None | The Card method is hidden at checkout, and the dashboard says that the profile ID is missing |
| `MIZZEY_PAYTABS_SERVER_KEY` | Proves to PayTabs that a request comes from the store, and to the store that an answer comes from PayTabs. Keep it secret | The store's hosting contact | Both | Set on the server. None | The Card method is hidden at checkout, and the dashboard says that the server key is missing |
| `MIZZEY_PAYTABS_ENDPOINT` | The PayTabs address for the account's country. It must be a secure (https) address | The store's hosting contact | Both | Set on the server only when it differs. PayTabs' address for Egypt | Left out, the default is used. Set but empty, the Card method is hidden at checkout |
| `MIZZEY_PAYTABS_MODE` | Says whether the profile and key are PayTabs' test ones or live ones: `test` or `live` | The store's hosting contact | Both | Set on the server. `test` | `test`. The dashboard warns when the live store says `test`, or another copy of the store says `live` |

## Emails and email delivery

| Setting | What it does | Who | Language | Default | When empty |
|---|---|---|---|---|---|
| WooCommerce, Settings, Emails | Each email: on or off, subject, heading and added text. The Arabic subject and heading stand under the English where the email has them, and are translated in WPML for the others | Manager | Each | As shipped | The shipped words are used |
| WooCommerce, Store words, Emails | The sentences the store adds to emails | Manager | Each | The shipped words | The shipped words are used |
| CoreX, Site and security, Email delivery | Which relay sends the email. It is set on the server | Owner only | Both | Set on the server | WordPress sends email itself |

## Error pages

| Setting | What it does | Who | Language | Default | When empty |
|---|---|---|---|---|---|
| Page not found | Its words are in WooCommerce, Store words. Its categories are those of the header's menu | Manager | Each | The shipped words | The shipped words are shown |
| Something went wrong | Shown when the store cannot answer. Its logo is the site logo, and its words are fixed | Not a setting | Each | As shipped | The store's name is shown when there is no logo |

## Privacy requests

| Setting | What it does | Who | Language | Default | When empty |
|---|---|---|---|---|---|
| Tools, Export Personal Data | Sends a person a copy of their data after they confirm by email | Owner only | The person's | Not applicable | No request is waiting |
| Tools, Erase Personal Data | Removes a person's data after they confirm by email | Owner only | The person's | Not applicable | No request is waiting |
| Settings, Privacy | The privacy policy page | Owner only | Each, through the page's translation | None | Links to the policy are hidden |
| WooCommerce, Settings, Accounts & Privacy | What an erasure removes, and how long records are kept | Manager | Both | As WooCommerce ships it | Records are kept |
| CoreX, Site and security, Limits and bot check, Bot check (Cloudflare Turnstile) | The Turnstile site key and secret for the shopper forms, and an optional invisible pair for guest checkout; constants MIZZEY_TURNSTILE_SITE_KEY, MIZZEY_TURNSTILE_SECRET_KEY, MIZZEY_TURNSTILE_INVISIBLE_SITE_KEY and MIZZEY_TURNSTILE_INVISIBLE_SECRET_KEY in wp-config win over the screen | Owner only | Both | None: with no keys the bot check is off; tests use Cloudflare's published test keys | The secret is never shown again and an empty secret field keeps the saved one; a pair with one half missing counts as no pair; when the store's server cannot reach Cloudflare the forms go through and the operations role is told; while it can, a form sent without a token is refused, so a shopper whose own network blocks Cloudflare cannot use the challenged forms, and with keys set those forms need JavaScript |
| CoreX, Site and security, Limits and bot check | How many requests each limit allows in its window, by address, account, phone, email or order number, or for the whole store. By address: failed sign-ins (50 in 15 minutes for each network, where an IPv6 /64 is one network), cart changes, checkout submissions, the Store API, order lookups (by order number too), reviews (by account too), wishlist changes and catalogue pages. For the whole store: sign-in links and email change codes, 300 an hour, and sign-up codes, 200 an hour, each answering "try again in a few minutes" when full and warning staff at 80%. The names no account may take (admin, support and the like) come from the reserved names list, which only a developer can extend at launch, as it has no screen; the line above the table shows the address the store reads and whether limits by address are on | Owner only | Both | The recommended numbers each limit declares | An empty value keeps the recommended one; a value that is not a whole number above zero is refused and nothing is saved |
| CoreX, Site and security, Limits and bot check: the assistant connection | How many calls one staff account may make through the assistant connection in a minute and in a day, how many calls with no valid key one network address may make, and how many orders one staff account may open and how many times it may search the orders, in an hour and in a day | Owner only | English | 60 a minute, 2,000 a day, 60 in 10 minutes, 100 orders an hour and 300 a day, and 60 searches an hour and 300 a day | The default is used |
| The assistant connection: on or off, who may use it, and test keys (`wp mizzey assistant` until its page is built) | Lets a named staff account ask the store through an assistant app. Each account is allowed on its own, and only an administrator or a shop manager can be. `MIZZEY_ASSISTANT_OFF` in wp-config keeps it off whatever is saved. Test keys only read, end after 24 hours and are refused in production | Owner only | English | Off, nobody allowed | Every address of it answers not found |
| CoreX, Site and security, Limits and bot check, Alerts | The roles whose people receive, by notification and email, the daily summary of refused requests (8:00 in the site's time zone, only when there is something to report) and the alert when one limit refuses 100 requests in 10 minutes. People who cannot open this screen get the same figures without its link. The screen also shows the last 24 hours by limit | Owner only | English | Administrator | Administrators receive them; if nobody holds a named role, the email goes to the site's administration address |
| CoreX, Site and security, Limits and bot check: open cash orders for one phone, and for one email | How many cash on delivery orders may be on the way (placed, not delivered, cancelled or failed) before another one in cash is refused. Card orders are never counted and never refused. Bosta's status map must be filled before go-live: a delivered order left at Shipped keeps counting | Owner only | Both | 3 each | The default is used |
| CoreX, Site and security, Limits and bot check: failed deliveries before cash on delivery is refused | How many failed or refused deliveries, and in how long, take cash on delivery away from a phone. Staff allow it again with a box on the order, under the billing address | Owner sets it; Manager allows a customer again | Both | 2 in 60 days | The default is used |
| CoreX, Site and security, Limits and bot check: orders cancelled by the customer, by phone, email and account | More than this number of the customer's own cancellations stops their new orders for the window. The store shows customers no way to cancel an order today, so this waits for one. Staff end it with a box on the order | Owner sets it; Manager allows a customer again | Both | 3 in 24 hours | The default is used |
| WooCommerce, Settings, Products, Inventory: Hold stock (minutes) | How long an unpaid card order keeps its stock. Never less than 25 minutes: PayTabs' payment page lives 20 minutes, and stock released before it closes could be sold twice | Manager | Both | 30, set once by the release unless another value than WooCommerce's 60 was chosen | Unpaid orders keep their stock until staff cancel them |
| CoreX, Operations & Security, Login Protection: trusted proxy mode and trusted proxy ranges | Lets the store read the visitor's address that Cloudflare and the server's proxy pass on. The ranges are Cloudflare's published ranges and the server's container network; Cloudflare's list is checked against cloudflare.com/ips in each security check | Owner only | Both | Off, no ranges | Every limit by address stays off, order lookups, cart, checkout, Store API and catalogue pages among them, and the Limits screen says so. Set it before the store opens |
