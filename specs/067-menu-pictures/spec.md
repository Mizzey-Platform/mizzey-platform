# Feature Specification: each category's own menu picture

**Feature Branch**: `067-menu-pictures`

**Created**: 2026-12-02

**Status**: Draft

**Work type**: requirement

**Input**: The owner's comment of 30 November 2026 on staging: in the mega menu, a category with no sub-categories
shows its picture cropped and unclear. He wants a place to add a picture made for that area, in its own size, for
every category. This amends D-20 B20 ("reuse one authoritative category image with derived crops unless the supplied
imagery shows a separate image is needed"): the menu's wide boxes showed that a separate picture is needed.

## Register trace [checked]

| ID | Scope | Stage | Register wording (short, verbatim) |
|---|---|---|---|
| NAV-07 | P1 | S1 | Mega menu / category navigation, admin-manageable |
| NAV-10 | P1 | S1 | Mobile: hamburger menu |
| NAV-08 | P1 | S1 | Mobile: simplified header |

## Context rows (no obligation here)

| ID | Scope | Why it matters here |
|---|---|---|
| SSC-04 | P1 | Category page imagery (specs/060): the category picture this field sits beside, unchanged |
| HOME-05 | P1 | The home shortcuts keep the category picture |

## Open contract items

None. The field is staff content in the admin, like the banner picture of specs/060.

## Contractual acceptance criteria [checked]

| # | Criterion | Traces | Status |
|---|---|---|---|
| AC-1 | Staff can choose, change and remove a category's menu picture on the category screen, from the media library, without code | NAV-07 | final |
| AC-2 | The menu's three picture boxes (the mega menu panel 408 x 300, the wide panel of a category with no sub-categories 640 x 200, the phone menu's banner 310 x 120) show the menu picture when the category has one, in both languages | NAV-07, NAV-10 | final |
| AC-3 | A category with no menu picture shows its category picture there, as before; one with neither shows the placeholder, as before | NAV-07 | final |
| AC-4 | Every other place (the menu rows, the chips, the Categories tab, the home shortcuts, the category page tile) keeps the category picture | NAV-07, NAV-08 | final |

## User Scenarios & Testing *(mandatory)*

### Story 1: staff set a wide picture for the menu (P1)

Staff open a category, choose a menu picture in the media library and save. The desktop mega menu and the phone menu
show it in their boxes on the next request, in English and Arabic. Removing it brings the category picture back.

**Independent test**: a category with both pictures shows the menu picture in the three menu boxes and the category
picture everywhere else; after Remove, the category picture is in all of them.

## Native coverage

WordPress's media library and term meta hold the picture. The picker, the save rules (a value that is not a picture
keeps the saved one and says so; only Remove takes it away) and the alternative text follow specs/060's banner picture.

## Requirements

- **FR-001**: The category screen (add and edit) has a "Menu picture" picker beside the category picture, with a line
  saying where it shows and the shape it is made for (3 to 2, what matters in the middle third of its height, which every box keeps).
- **FR-002**: The picture is kept on the category in the store's main language, like the category picture
  (specs/054), so both languages show the same one.
- **FR-003**: The menu's `mega`, `mega-wide` and `banner` places (CategoryImage) use the menu picture when it is a
  picture in the media library, and the category picture otherwise.
- **FR-004**: Only staff who may manage categories can save it (the nonce and the capability of the category screen).
- **FR-006**: The field shows on every category, and says it is used only for a top category or one with
  sub-categories (the menu has no picture box for the others). The public navigation route
  (`mizzey/v1/navigation`) carries the same `menu_image_id` beside `image_id`.
- **FR-005**: The picture is decorative in the menu (empty alternative text), as the category picture is there now.

## Optional safeguards (not owed)

- None.

## Future or Option C items (not built)

- Menu pictures for brands or collections: the menu shows categories only.

## Slices

| # | Slice | Done when |
|---|---|---|
| 1 | The field, its save rules, and the three menu boxes reading it with the fallback | An integration test proves AC-1 to AC-4 in both languages; t123 and the header tests still pass |

## Success Criteria

- **SC-001**: Every category's menu panel shows a picture made for its box, set by staff in the admin.

## Delivery stage

Contractual stage: S1, with NAV-07. Engineering timing: 2 December 2026.

## Assumptions

- Recorded limit: a category made in Arabic first keeps its menu picture on itself until it is linked to an English
  one, the same as its category picture (specs/054).

- Sample pictures are loaded as sample content on staging and replaced by the team's own.
