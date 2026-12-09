# ZAVERO Service Pro — Light Theme Reference

How the light theme is built, and the exact recipe to follow for every new section.
Reference document. Update it whenever the method changes.

---

## 1. The goal

- The **dark theme is final**. It must never change: same colours, same look.
- The **light theme copies FinVero's light look** (page content only).
- The **top bar and the left menu stay dark blue in light mode too** (same design as the dark theme).
- The theme is built **section by section**, and each section is approved before the next one starts:
  1. Analysis (Contracts, Sales, Expenses, Profitability) — done
  2. Planning (Financial Annual Plans, Projects and Tasks, Statistica)
  3. Tools (Loan Calculator, Customer Appraisal, Price Calculator)
  4. Settings
- The Company Dashboard was the first pilot page and has its own skin.

## 2. The look (FinVero light palette)

| Use | Colour |
|---|---|
| Page background | `#F3F5F9` |
| Cards / panels | `#FFFFFF` (soft shadow `0 2px 10px rgba(16,40,100,.06)`) |
| Light surface (table heads, hover) | `#F7F9FC` |
| Lines / borders | `#E3E8F0` (strong: `#CED6E2`) |
| Main text (ink) | `#101B2E` |
| Secondary text (muted) | `#556178` |
| Blue (main accent, links, tabs) | `#2158D6` (dark navy `#0E2350`) |
| Green (good / income) | `#168A4A` |
| Red (bad / expense) | `#D6383F` |
| Amber / gold (labels, warnings) | `#B7791F` |
| Cyan (numbers) | `#0A7C98` |
| Chart colours | blue `#2563EB`, amber `#F59E0B`, green `#059669`, violet `#7C3AED`, pink `#EC4899`, cyan `#0891B2` |

Card style: white, thin border, 16px corners, soft shadow. KPI cards may have a 4px coloured top bar with a faint tint at the top.
Badges and boxes use a **light tint of the colour** (about 10% opacity) with **dark coloured text**. Never white or pale text on white.

## 3. How it works (the five parts)

### 3.1 Theme switch and persistence — `resources/js/Layouts/AuthenticatedLayout.vue`
- `applyTheme()` sets `data-theme="dark|light"` on `<html>` and a set of inline variables (`--fv-bg`, `--fv-nav`, `--fv-card`, `--fv-border`, `--fv-text`, `--fv-muted`, `--fv-input`, `--fv-sidebar`).
- The browser's saved choice (`localStorage fv_theme`) is read **first**, then the account's saved theme, then dark. The toggle saves to both (the browser, and the account through `POST /theme`). This is why the theme stays the same on every page.
- `applyTheme()` also fires a `fv-theme-changed` event so charts on screen restyle immediately.

### 3.2 Dark-blue top bar and menu
- The `<nav>` and `<aside>` carry the class `fv-dark-zone`.
- In `AuthenticatedLayout.vue`, `[data-theme="light"] .fv-dark-zone { ... }` re-declares the **dark** values of the variables, so nothing inside them turns light.
- Do **not** add light overrides for nav items, sidebar links, icon buttons, language button or the user menu.

### 3.3 Section switch (one line per section)
- In `AuthenticatedLayout.vue`:
  ```js
  const LIGHT_SKIN_PATHS = /^\/companies\/[^/]+\/(contracts|sales|expenses|profitability|plans|projects|statistica)(\/|\?|$)/
  ```
  The `<main>` area gets the class `zl-skin` when the page address matches.
- **Adding a section = adding its address words to this pattern.** Pages outside the pattern keep the old behaviour until they are done.

### 3.4 The shared light skin — `resources/css/app.css` (end of file)
Everything is under `[data-theme="light"] .zl-skin`, so the dark theme never reads it.
- **Variables re-declared** (so every page that uses the variables flips automatically):
  `--fv-bg`, `--fv-bg-header`, `--fv-bg-card`, `--fv-bg-input`, `--fv-bg-modal`, `--fv-bg-hover`, `--fv-border`, `--fv-text-primary`, `--fv-text-muted`, `--fv-text-label`, `--fv-blue*`, `--fv-gold*`, and the inline family (`--fv-text`, `--fv-muted`, `--fv-card`, `--fv-input`).
- **Accent variables for colours that used to be fixed hex**:
  `--zv-cyan`, `--zv-green`, `--zv-red`, `--zv-amber`, `--zv-teal`, `--zv-gold`, `--zv-muted`, `--zv-line`, `--zv-ink`, `--zv-card`, `--zv-card2`, `--zv-white`.
- **Card shadow** on `.fv-card` and on any element whose inline style uses `--fv-bg-card` plus a border.
- **Shared classes** with fixed dark colours are overridden: `.fv-tag`, `.fv-tag-gold`, `.fv-tag-more`, `.fv-badge-*`, `.fv-btn-secondary`, `.fv-action-btn*`, `.fv-input`, `.fv-select`, `option`.
- **Tailwind utility classes written for dark backgrounds** are overridden:
  - text: `text-red-400/300`, `text-emerald-400`, `text-green-400/200`, `text-yellow-400/300`, `text-purple-400`, `text-blue-400`, `text-gray-400`, and `text-white` on table cells;
  - backgrounds: `bg-*-950`, `bg-emerald-900`, `bg-red-900`, `bg-emerald-600/5`, `bg-gray-800`;
  - borders: `border-*-700/800`;
  - the **Tailwind grey scale** (`bg-gray-*`, `text-gray-*`, `border-gray-*`, `divide-gray-*`, hover versions, `bg-slate-800`) used by Projects and Statistica: remapped in CSS only, so the class names in those pages (and the tests that check them) stay unchanged.

### 3.5 Page edits — the one safe mechanical rule
Pages contain hard-coded colours such as `#48C4D8`. Replace them **in the template and style blocks only** with a variable that keeps the old colour as its fallback:

```
color: #48C4D8;   →   color: var(--zv-cyan, #48C4D8);
```

- In dark mode `--zv-cyan` does not exist, so the fallback is used: **identical to before**.
- In light mode `.zl-skin` defines `--zv-cyan`, so the darker readable colour is used.
- Mapping used: `#48C4D8→cyan`, `#34D399/#10B981→green`, `#F87171→red`, `#FAC775/#FBBF24→amber`, `#1490A8→teal`, `#6B96B8/#94B8D0→muted`, `#1B3558→line`, `#F1F5F9→ink`, `#112240→card`, `#0E1E34→card2`, `#BA7517→gold`, text `#ffffff` on a light card → `--zv-white`.
- **Never** change colours inside `<script>` (chart canvases cannot read CSS variables), SVG attributes (`fill="#..."`), or quoted JS strings. Only change text that becomes CSS.
- Extra accents added for Planning: `#86EFAC→--zv-pct` (percentage inputs and values), `#F97316/#FB923C→--zv-orange`, `#A78BFA/#818CF8→--zv-violet`, `#4ADE80/#22C55E→--zv-green`, `#E4B068→--zv-amber`.
- Buttons with a blue or green background keep white text (`color: #fff` stays).
- `text-white` used for headings on grey-dark pages (not on coloured buttons) is changed to `text-[color:var(--zgt-white,#ffffff)]`: white in dark, dark ink in light. Lines that also contain a coloured button background (`bg-blue-600` and similar) are left alone.
- Tailwind's arbitrary colour classes need a type hint when they use a variable: write `text-[color:var(--x,#fff)]`, not `text-[var(--x,#fff)]`.

## 4. Charts — `resources/js/utils/chartTheme.js`
Pages load Chart.js from a CDN into `window.Chart`. `installChartTheme()` (called by the layout) registers a small plugin the moment Chart.js appears. In **light mode, only for charts inside `.zl-skin`**:
- grid lines: thin and very soft (`rgba(16,40,100,.07)`, width 1); axis line soft
- axis numbers: `#44546F` (the right-hand % axis: green `#168A4A`)
- legend names: blue `#2158D6`, semi-bold; this also overrides legend items that carry their own fixed text colour (`fontColor`)
- original values are **remembered and restored** when the user switches back to dark
- text drawn directly on a canvas (for example the donut's centre total) uses `zlLight(darkColour, lightColour)`.

Rules for any new chart: never hard-code a light-only colour; use `zlLight()` for canvas text; everything else is handled by the plugin.

## 5. Recipe — doing a new section

1. **Survey** every page of the section: list the files, count hard-coded colours (`#hex`), find Tailwind colour utilities (`text-*-400`, `bg-*-950`), find charts and canvas text, and find inline-built HTML (tables built in JS).
2. **Add the section's address** to `LIGHT_SKIN_PATHS` in the layout.
3. **Swap hex → variables** in those pages (section 3.5). Run it only on template and style parts.
4. **Extend the skin** in `app.css` only for classes this section really uses and that are not covered yet (check with a quick search before adding).
5. **Charts**: nothing to do unless a chart draws text on its canvas (use `zlLight`) or builds its own legend.
6. **Build** (`npm run build`) and **run the tests** (`npx vitest run`). Add a test if new logic is added.
7. **Look at every page in the browser in light mode**, in this order: top of page, cards, tables, charts and legends, badges and warning boxes, forms and buttons, modals. Then switch to dark and check nothing changed.
8. **Deliver** a zip with only the changed files in their project folders, plus plain commands. Wait for the user's approval before the next section.

## 6. Things we learned (check these every time)

- White or near-white text on cards is the most common fault: look for `color: #ffffff`, `#F1F5F9`, `text-white` outside buttons.
- Legends with their own `fontColor`, donut centre text, and tables built in JS are not fixed by CSS alone.
- Dark-tinted badges (`bg-green-950/60 text-green-400`) look muddy on white: use a light tint with dark text.
- Highlight rows (Net Profit and similar) must use a light tint, not a dark one.
- Unchanged pages outside the switch will look half-dark in light mode until their section is done. That is expected.
- The theme preference is stored on the user's account **and** in the browser. If it ever seems stuck, check `localStorage fv_theme`.

- Existing tests check dark-mode class names and colours. Prefer **CSS overrides** over renaming classes. If a hex swap changes an inline style, update the test to expect the variable (for example `--zv-green`).

## 7. Files that make up the light theme

| File | Role |
|---|---|
| `resources/js/Layouts/AuthenticatedLayout.vue` | theme switch, persistence, dark-blue zones, section pattern |
| `resources/css/app.css` (end) | the shared light skin (`.zl-skin`) |
| `resources/js/utils/chartTheme.js` | chart styling and canvas helper |
| `tests/js/chartTheme.test.js` | chart theme tests (5 tests) |
| `resources/js/Pages/Dashboard/Index.vue` | Company Dashboard skin (own scoped styles) |
| Section pages (Contracts, Sales, ExpenseAnalysis, Profitability, then Planning ...) | hex → variable swaps |

## 8. Install and test commands (Windows Command Prompt)

```
npm run build
npx vitest run tests/js/chartTheme.test.js
npm test
```
No migration is needed for any light-theme change. After installing, press Ctrl+F5 in the browser.

## 9. Section status

| Section | Status |
|---|---|
| Company Dashboard | done (pilot, approved) |
| Analysis | done, under review |
| Planning (Financial Annual Plans, Projects and Tasks, Statistica) | built, under review |
| Tools | pending |
| Settings | pending |


## Lessons added during Planning

1. **PlanNav (plan tab bar)** has its own `pn-*` classes and its dropdown panel is Teleported to `<body>`, so its light rules are written as `[data-theme="light"] .pn-*` without `.zl-skin`.
2. **Teleported content** (modals, dropdowns) sits outside `<main>`, so the `zl-skin` class is also put on `<body>` while a skinned section is open.
3. **Hard-coded Tailwind colour classes** such as `bg-[#0C1829]` are fixed with a CSS override (escaped selector) instead of renaming classes, so tests and the dark theme stay untouched.
4. **Quoted-string hex swaps** (`'#48C4D8'` to `'var(--zv-cyan, #48C4D8)'`) are allowed only on non-chart pages; never in chart or canvas code.
5. **Planning status:** built, under review.
