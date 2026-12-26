# Frontend accessibility: analysis

## Scope and method

This analysis covers all 20 main frontend routes listed in `frontend/src/App.vue:122-143`.
The review covered the page templates and their directly related shared components.

The analysis considered:

- semantic HTML, headings, landmarks and table structure;
- accessible names, form labels, ARIA attributes and component states;
- keyboard operation, focus order, focus visibility and focus restoration;
- dynamic updates, live regions and status messages;
- alternative text, colour contrast and use of colour alone;
- link/button semantics and disclosure behaviour.

Contrast ratios were calculated from the declared colours using the WCAG relative-luminance
formula. No browser check was performed.

This is a source-based analysis, not a complete WCAG conformance audit.

## Executive summary

- **Resolved:** the shared multiselect component had incomplete combobox semantics
  (`aria-multiselectable`, `aria-selected` on options) and could generate duplicate IDs.
  These were resolved by migrating from `vue-multiselect` to a fork (`tkhamez/vue-multiselect`) 
  that includes native ARIA support and additional accessibility fixes.
- **Recurring medium issues:** missing selector labels on relation editors, visual-only
  active/disabled states, incomplete focus management, unannounced dynamic updates and several
  remaining contrast and labelling issues.
- **Recurring low issues:** ambiguous control names, generic alternative text, empty table
  headers and missing autocomplete/form semantics.
- Positive patterns include focus movement to the main content on cross-page route changes and
  frequent use of `scope="col"` and table `aria-label` attributes.

## Prioritised findings

### A11Y-01 — High: multiselect combobox semantics and duplicate IDs — **RESOLVED**

Related GitHub issues: [#1923](https://github.com/shentao/vue-multiselect/issues/1923) 
(aria-controls), fixed via [PR #1944](https://github.com/shentao/vue-multiselect/pull/1944).

Locations (original):

- `frontend/node_modules/@suadelabs/vue3-multiselect/src/Multiselect.vue:2-13,48-113`
- `frontend/node_modules/@suadelabs/vue3-multiselect/src/multiselectMixin.js:239-242`
- `frontend/src/components/EntityRelationEdit.vue:105-113`

**Resolution:** Migrated from `@suadelabs/vue3-multiselect` to `tkhamez/vue-multiselect`
(a fork of `shentao/vue-multiselect`) which natively provides:

- `aria-multiselectable` on the listbox
- `aria-selected` on options
- `aria-expanded` bound to open state
- `aria-controls` only set when dropdown is open (via computed `listboxId`)
- `aria-activedescendant` validated against `filteredOptions` (via computed `activeDescendantId`)

Additionally, explicit `id` attributes were added to all multiselect instances in the
application, preventing duplicate IDs. The MutationObserver workaround in `main.js`
was removed.

Remaining library-level note: the `id` prop still defaults to `null` in the library,
but all application instances provide explicit IDs.

### A11Y-02 — Medium: selectors without persistent accessible names — **PARTIALLY ADDRESSED**

Related GitHub issue: [#1050](https://github.com/shentao/vue-multiselect/issues/1050) 
(aria-label support).

Locations:

- `frontend/src/components/EntityRelationEdit.vue:105-113`
- `frontend/src/pages/Administration/PluginAdmin.vue:58-65,86-89`

**Progress:** Explicit `name` attributes were added to all multiselect instances, which
generate `aria-label` attributes on the search input (e.g. "EVE Character search").
This provides an accessible name but not a persistent *visible* label.

**Remaining:** Add visible labels or explicit accessible names to the remaining selectors.
WCAG 3.3.2 and 4.1.2.

### A11Y-03 — Medium: multiselect keyboard and focus behaviour — **PARTIALLY ADDRESSED**

Related GitHub issue: [#708](https://github.com/shentao/vue-multiselect/issues/708) 
(tag remove button accessibility).

Locations:

- `frontend/node_modules/vue-multiselect/src/Multiselect.vue:29-33,462-464,494-529`
- `frontend/node_modules/vue-multiselect/dist/vue3-multiselect.css:108-142`

**Progress:** The positive `tabindex="1"` on tag remove icons was changed to `tabindex="0"`
in the library fork. The `aria-label` fallback was also added for the search input.

**Remaining:**
- Selected-tag removal still uses an `<i>` element without button semantics or an
  accessible name (GitHub issue #708)
- The input outline is removed and the focus rule only changes `border-color`,
  leaving no clear focus indicator

**Recommendation:** use named buttons for tag removal and provide a visible focus indicator.
WCAG 2.4.3, 2.4.7 and 4.1.2.

### A11Y-04 — Medium: active and disabled states are visual only

Locations include:

- `frontend/src/components/NavBar.vue:57-75`
- `frontend/src/pages/Administration/GroupAdmin.vue:28-30,60-99`
- `frontend/src/pages/Administration/AppAdmin.vue:25-29,46-77`
- `frontend/src/pages/Administration/TrackingAdmin.vue:15-17`
- `frontend/src/pages/Administration/WatchlistAdmin.vue:24-28,46-60`
- `frontend/src/pages/Administration/SystemSettings.vue:10-23`
- `frontend/src/pages/Administration/EVELoginAdmin.vue:51-59`

Current navigation state is commonly conveyed only by an `.active` class. In
`EVELoginAdmin.vue:57-59`, the default login's **Tokens** link also retains `href` and keyboard
focus while having only a `disabled` class.

**Recommendation:** expose current state with `aria-current`, and disabled state with
`aria-disabled` plus appropriate interaction prevention. Also provide a non-colour cue where
colour alone currently conveys state. WCAG 1.4.1 and 4.1.2.

### A11Y-05 — Medium: focus management during route and row updates

Locations include:

- `frontend/src/App.vue:286-288`
- `frontend/src/components/EntityRelationEdit.vue:157-208,561-605`
- `frontend/src/pages/Management/GroupManagement.vue:110-113,272-279,359-367`
- `frontend/src/pages/MemberData/Watchlist--Lists.vue:49-55,176-215`
- `frontend/src/components/PlayerModal.vue:6-16,152`

Same-page parameter changes deliberately do not move focus or announce the updated panel. Row
controls can be removed while focused without establishing a new focus target. The player modal
can also open before its `aria-labelledby` target contains a name.

**Recommendation:** define focus targets for detail-view changes and after row removal, and ensure
modal names exist before the modal is exposed. WCAG 2.4.3 and 4.1.2.

### A11Y-06 — Medium: dynamic updates and status messages are not reliably announced

Locations include:

- `frontend/src/components/CharacterSearch.vue:47-80`
- `frontend/src/components/CharacterResult.vue:6-36`
- `frontend/src/pages/Management/AppManagement.vue:45-54`
- `frontend/src/pages/MemberData/Esi.vue:81-89,184-203`
- `frontend/src/classes/Helper.js:61-74`
- `frontend/src/App.vue:192`

Asynchronous search results, generated secrets and ESI status/headers/body appear without a live
region, status role or focus move. Success messages default to only 1.5 seconds and have no pause
or extension mechanism.

**Recommendation:** add appropriate status/live regions and result-count announcements, and give
time-limited messages enough time or a way to extend them. WCAG 2.2.1 and 4.1.3.

### A11Y-08 — Medium: document title does not follow route changes

Location: `frontend/src/App.vue:232`.

`document.title` is set from settings but is not updated for route changes. Users of assistive
technology therefore receive the same title across different pages.

**Recommendation:** include the current page and relevant detail context in the document title.
WCAG 2.4.2.

### A11Y-09 — Medium: statistics charts have no accessible name

Location: `frontend/src/pages/Administration/Statistics.vue:16,26,36,46,56`.

All five charts use `role="img"` with only `aria-describedby`. The hidden tables provide
descriptions, but none of the charts has an `aria-label` or `aria-labelledby`. The repeated
**Until**, **Periods** and **Download CSV** controls are also difficult to distinguish.

**Recommendation:** give each chart a specific accessible name and chart-specific group labels.
WCAG 2.4.6 and 4.1.2.

### A11Y-10 — Medium: action links and an empty logo link

Locations include:

- `frontend/src/pages/Home.vue:127,193-206`
- `frontend/src/components/PlayerModal.vue:152`
- `frontend/src/pages/Administration/Statistics.vue:15,25,35,45,55`
- `frontend/src/pages/MemberData/Watchlist--Settings.vue:26-30`
- `frontend/src/pages/Administration/PluginAdmin.vue:143-173`
- `frontend/src/pages/Home--title-logo.vue:3-4`

Several `href="#"` links perform modal, API or download actions rather than navigation. They are
announced as links and do not behave like buttons for all users. The home-page website anchor
also renders without a logo, leaving an empty focusable link; with a logo, its name is only
“Logo”.

**Recommendation:** use buttons for actions and only render the website link when it has a useful
accessible name. WCAG 2.4.4 and 4.1.2.

### A11Y-11 — Medium: password visibility toggle does not expose its state

Location: `frontend/src/pages/Service.vue:85-86,302`.

The icon-only password toggle has a static title and no `aria-pressed` or changing accessible
name, so its shown/hidden state is not exposed.

**Recommendation:** expose the toggle state and use a stable, descriptive accessible name.
WCAG 4.1.2.

### A11Y-12 — Medium: tracking tooltips are not keyboard-dismissible

Location: `frontend/src/pages/MemberData/Tracking.vue:327-330,357,378`.

Focus/hover tooltips do not provide Escape or another dismiss mechanism that works without
moving focus or the pointer.

**Recommendation:** implement the WCAG 1.4.13 dismiss, hover and persistent behaviour.

### A11Y-13 — Medium: horizontally scrollable tables are not keyboard-focusable

Locations include `frontend/src/pages/Home.vue:51`, `frontend/src/pages/Service.vue:58`,
`frontend/src/pages/Management/GroupManagement.vue:82,125` and several administration tables.

The `.table-responsive` containers are not focusable, so keyboard scrolling depends on
browser-specific automatic focus behaviour.

**Recommendation:** make scrollable regions focusable with a useful accessible name where needed.
WCAG 2.1.1.

## Additional findings

- **Medium — `frontend/src/pages/Administration/UserAdmin.vue:72-81,870`:** invalid character IDs
  are indicated only by red styling and a disabled button. Add text and `aria-invalid`/description.
  WCAG 1.4.1 and 3.3.1.
- **Low — `frontend/src/components/CharacterSearch.vue:13`:** the clear button's accessible name is
  “×”; “Clear input” is only a `title`. WCAG 4.1.2.
- **Low — `frontend/src/pages/Administration/UserAdmin.vue:17-51`:** delete-reason radios lack a
  labelled `fieldset`/`legend` or `radiogroup`. WCAG 1.3.1.
- **Low — `GroupAdmin.vue`, `AppAdmin.vue`, `PluginAdmin.vue`:** “Edit” and “Delete” actions do not
  include the entity name. WCAG 2.4.6.
- **Low — `CharacterResult.vue:19`, `Home--title-logo.vue:3-4`:** generic `alt="portrait"`/`alt="Logo"`
  values and unnamed image icons provide inadequate alternatives. WCAG 1.1.1 and 4.1.2.
- **Low — `GroupManagement.vue:132-134`, `Service.vue:70-71`:** action/URL column headers are empty.
  WCAG 1.3.1.
- **Low — `frontend/src/pages/Service.vue:34-40`:** email input lacks `autocomplete`, and Register is
  outside a form so Enter does not submit. WCAG 1.3.5.
- **Low — `frontend/src/pages/MemberData/Watchlist--Settings.vue:7,18,40`:** section titles use `strong`
  rather than headings. WCAG 1.3.1.

## Page coverage

| Route | Source | Main findings |
| --- | --- | --- |
| Home | `pages/Home.vue`, `Home--title-logo.vue` | A11Y-06, A11Y-10, A11Y-13; alt-text issues |
| Groups | `pages/Groups.vue` | A11Y-05, A11Y-10, A11Y-13 |
| Service | `pages/Service.vue` | A11Y-11, A11Y-13; email/header semantics |
| GroupManagement | `pages/Management/GroupManagement.vue` | A11Y-04, A11Y-05, A11Y-06, A11Y-13 |
| AppManagement | `pages/Management/AppManagement.vue` | A11Y-01, A11Y-04, A11Y-05, A11Y-06, A11Y-13 |
| PlayerManagement | `pages/Management/PlayerManagement.vue` | A11Y-01, A11Y-02, A11Y-04, A11Y-05 |
| GroupAdmin | `pages/Administration/GroupAdmin.vue` | A11Y-01, A11Y-02, A11Y-03, A11Y-04, A11Y-05 |
| AppAdmin | `pages/Administration/AppAdmin.vue` | A11Y-01, A11Y-02, A11Y-03, A11Y-04, A11Y-05 |
| PluginAdmin | `pages/Administration/PluginAdmin.vue` | A11Y-01, A11Y-02, A11Y-03, A11Y-04, A11Y-10 |
| UserAdmin | `pages/Administration/UserAdmin.vue` | A11Y-04 to A11Y-06, A11Y-13; form issues |
| RoleAdmin | `pages/Administration/RoleAdmin.vue` | Shared relation-editor, navigation issues |
| TrackingAdmin | `pages/Administration/TrackingAdmin.vue` | Shared relation-editor and navigation issues |
| WatchlistAdmin | `pages/Administration/WatchlistAdmin.vue` | A11Y-01, A11Y-02, A11Y-03, A11Y-04, A11Y-05 |
| SystemSettings | `pages/Administration/SystemSettings*` | A11Y-01, A11Y-03, A11Y-04; logo alt text |
| EVELoginAdmin | `pages/Administration/EVELoginAdmin.vue` | A11Y-01, A11Y-03, A11Y-04, A11Y-10, A11Y-13 |
| Statistics | `pages/Administration/Statistics.vue` | A11Y-09, A11Y-10 |
| Tracking | `pages/MemberData/Tracking.vue` | A11Y-05, A11Y-12 |
| Watchlist | `pages/MemberData/Watchlist*` | A11Y-01, A11Y-03 to A11Y-06 |
| Characters | `pages/MemberData/Characters.vue` | A11Y-06, A11Y-10; search/result alternative text |
| Esi | `pages/MemberData/Esi.vue` | A11Y-01, A11Y-06 |

## Positive observations

- `frontend/src/App.vue:286-288` moves focus to the main content on cross-page route changes.
- Many tables use `scope="col"` and, where appropriate, an `aria-label`.
- Statistics charts include hidden textual descriptions, although they lack accessible names.
- No invalid nested interactive elements were found in the scoped page templates.
- Heading levels are sequential (h1 → h2 → h3) across administration and management pages.
- Text contrast ratios meet WCAG AA in both light and dark themes for links, info/warning text,
  multiselect tags and form placeholders.
- Multiselect combobox elements have complete ARIA semantics (`aria-expanded`, `aria-controls`,
  `aria-activedescendant`, `aria-multiselectable`, `aria-selected`) provided natively by the
  library, with explicit unique IDs set at all usage sites.
- Icon buttons meet the WCAG 2.2 target size minimum of 24×24 CSS pixels.

## Recommended next steps

1. ~~Resolve the remaining multiselect semantics (`aria-multiselectable`, `aria-selected`) and
   unique-ID issues upstream or through a deliberate wrapper/patch.~~ **Done:** Migrated to
   `tkhamez/vue-multiselect` fork with native ARIA support.
2. Establish shared patterns for `aria-current`, action buttons, route titles, focus restoration
   and live-region announcements.
3. Add automated `axe-core` checks for every route and important dynamic state, followed by manual
   keyboard and screen-reader testing.
