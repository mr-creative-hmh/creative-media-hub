# UI / UX consistency audit and fix plan — 2026-12-05

Scope: every page in `resources/js/pages` and every component folder. Four read-only audits ran in parallel: the shell and shared parts, the browse pages, the player, and the admin tools. Each used the ui-review, ui-lint, design-ux, ux-audit, ui-motion, baseline-ui and fixing-accessibility checklists. Line numbers are from commit `569b326`.

## What the audit found

The parts the app needs already exist, but pages don't use them.

| Shared piece                      | Used by                 | Hand-rolled instead                                           |
| --------------------------------- | ----------------------- | ------------------------------------------------------------- |
| `common/ActionButton.vue`         | 0 components            | ~300 raw `<button>` elements, each with its own classes       |
| `ui/button`                       | 3 files                 | —                                                             |
| `common/BaseModal.vue`            | 0 files                 | 22 files build their own `fixed inset-0` overlay              |
| `ui/dialog` (focus trap, Esc)     | 6 files                 | —                                                             |
| `common/EmptyState.vue`           | 0 admin pages           | each page writes its own empty block                          |
| `MediaCard`                       | Movies, Dashboard       | Series, Collections and WatchHistory each have their own card |
| `Pagination` / `ClientPagination` | two parallel components | —                                                             |

This one cause produces most of what you see:

1. **The same action looks different in different places.** It can be a full text button, icon only, or icon and text. Heights are h-8, h-9, h-10, h-11, h-14 or padding-only. Radius is rounded-md, -lg, -xl, -2xl, -3xl or -full, sometimes all on one page.
2. **Labels disappear on phones and nothing replaces them.** Many buttons hide their text with `hidden sm:inline` and have no `aria-label`, so on a phone they become unnamed icons. Examples: pagination, Collections "Manage franchises" and "Resync", Downloader "Details", AddDownload.
3. **Modals.** Only the 6 `ui/dialog` users trap focus or close on Esc. The 22 hand-rolled overlays do neither, have no `role="dialog"`, and use three different surface styles.
4. **Focus is invisible** on most buttons. Only HeroBanner, MediaCard, RecommendationRow, Skip Intro and Up Next have a `focus-visible` ring. This matters for keyboard and TV-remote use.
5. **Color.** Hardcoded `red-*`, `blue-*`, `cyan-950` and `white` appear in about 10 files instead of the `danger` / `accent` / `foreground` tokens.

Two things are already in good shape:

- **RTL** is mostly done: logical `ms/me/start/end` are used almost everywhere outside the player. About 12 stray `right-*`, `pr-1` and `text-right` uses remain.
- **The player is fixed left-to-right in every language, by decision (2026-12-05).** Playback looks and works the same in English and Arabic: the seek bar fills left to right and ⏪ stays on the left. Only its text is translated. The physical `left/right` classes inside `components/player/*` are therefore correct and stay as they are.
- **Reduced motion** is handled by a global rule (`resources/css/app.css:1164`).

## The button rule (answers "full button vs icon button")

One rule for the whole app. `<AppButton>` enforces it, so a page can't drift from it.

| Kind of action                    | Phone (< sm)                                                         | Tablet / desktop | Examples                                                    |
| --------------------------------- | -------------------------------------------------------------------- | ---------------- | ----------------------------------------------------------- |
| **Primary** (one per view)        | icon + text, full width in forms and sheets                          | icon + text      | Scan, Save, Add download, Play                              |
| **Secondary toolbar action**      | icon only, 44px, `aria-label` and tooltip from the same `label` prop | icon + text      | Resync, Manage franchises, Details, Filters                 |
| **Universal icon**                | icon only                                                            | icon only        | Close, Back, Play/Pause, Favorite, More (⋯), prev/next page |
| **Destructive**                   | always text (with icon)                                              | always text      | Delete, Clear history, Clear cache                          |
| **More than 3 secondary actions** | extra ones go into a ⋯ overflow menu                                 | inline           | admin page toolbars, player header                          |

Sizes:

- Every control is at least **44px** on touch.
- Visual sizes: `sm` 32px with a 44px tap area, `md` 40px (default), `lg` 48px.
- On TV (≥ 1800px), player controls are 56px.

Radius:

| Element           | Radius                                                    |
| ----------------- | --------------------------------------------------------- |
| controls          | `rounded-xl`                                              |
| cards             | `rounded-2xl`                                             |
| modals and sheets | `rounded-3xl` (none on phones, where they go full-screen) |
| chips and badges  | `rounded-full`                                            |

## Plan

Phases are in order. Each phase is its own commit with tests and its own build check.

### Phase 0 — Accessibility quick wins (small, no redesign)

These fix real problems now and need no new components.

- Add `:aria-label` to every button whose text is `hidden sm:inline`, and to icon-only buttons that only have a `title`:
    - `Pagination.vue:65,75,111,121` and `ClientPagination.vue:155,212`
    - `Collections/Index.vue:531,546`
    - `Sidebar.vue:503`
    - `Navbar.vue:92` (plus `aria-expanded`)
    - `MobileMenuDrawer.vue:354`
    - `DownloadItemCard.vue:352` (plus `aria-expanded`)
    - `AddDownloadModal.vue:344`
    - `ScoutLowResSection.vue:336,480,489`
    - `ScoutPoorQualitySection.vue:375`
    - `DownloadDetailsDrawer.vue:203`
    - `CinemaHeader.vue:62,196`
    - `CinemaPlaylistDrawer.vue:64`
    - `CinemaDiagnosticsHud.vue:42`
- Add labels to inputs that only have a placeholder: `Scanner/Index.vue:791,807` and `Metadata/Index.vue:721`.
- `WatchHistoryCard.vue:283`: show the remove button on `focus-visible` / `group-focus-within`, not only on hover.
- Add `aria-pressed` to the player shader and engine toggles (`CinemaHeader.vue:111,160`).
- Add `role="switch"` and `aria-checked` to the equalizer toggles (`CinemaEqualizerModal.vue:85`).
- **Test:** a Vitest/PHPUnit source scan that fails when a `<button>` containing `hidden sm:inline` / `hidden md:inline` has no `aria-label`. This follows the pattern of `TranslationEncodingTest`.

### Phase 1 — Tokens in `resources/css/app.css`

- Radius roles: `--radius-control`, `--radius-card`, `--radius-modal`.
- Motion tokens: `--duration-fast: 150ms` and `--duration-base: 200ms`, and one press scale (`0.97`). Today durations mix 100/150/200/300 and scales mix 90/95/97.
- One `focus-ring` utility: `focus-visible:ring-2 ring-accent-300/70 ring-offset-0`.
- A `text-2xs` (11px) token to replace the 15+ uses of `text-[11px]`, and raise the `text-[9px]` / `text-[10px]` in `BandersnatchPlayer.vue` to it.
- Status and chart tokens: `info` and quality tiers (4K/1080p/720p). These replace `blue-500` in `Analytics/Index.vue:467,492`, `DownloadItemCard.vue:108` and `TorrentSuggestionsModal.vue:1021`.
- An accent-surface token to replace `cyan-950/*` in `FixMatchCollectionTab.vue:223`, `CollectionManagementModal.vue:521,684` and `TorrentSuggestionsModal.vue:1072`.
- Swap `red-*` for `danger-*` in `ScoutPoorQualitySection.vue:247,263`, `Downloader/Index.vue:228` and `CinemaHeader.vue` close hover.
- `.section-title`: one heading scale. Today it varies across Dashboard:357, RecommendationRow:30, Collections/Show:364 and WatchHistory:460.
- Make `cf-field` / `cf-select` own height, radius and focus. The same input is styled 3 ways today: `Scanner:798`, `Metadata:725`, `Subtitles:673`.
- Fix invalid `py-0.2` (`Navbar.vue:144,181`, `Sidebar.vue:409,485,495`).

### Phase 2 — Shared parts (build once, used everywhere after)

1. **`AppButton`**: merge `ui/button` and `ActionButton` into one component.
    - Variants: primary, secondary, ghost, danger.
    - Sizes: sm, md, lg, icon.
    - Loading and success states, taken from ActionButton.
    - Built-in focus ring.
    - `label` prop: required when icon-only, and rendered as `aria-label` plus a tooltip.
    - `collapse="sm"` prop: icon-only below sm while keeping the label for screen readers. This puts the button rule above in code.
2. **`AppDialog`**, built on `ui/dialog`, which already has the focus trap and Esc.
    - Sizes: sm, md, lg, full.
    - Header, body and footer slots, one surface, `rounded-3xl`.
    - Full-screen sheet below sm, using `h-dvh`, not `92vh`.
    - Rebuild `BaseModal` and `ConfirmModal` on top of it, and delete the dead code paths.
3. **`AppPagination`**: one view shared by link mode (server) and click mode (client), with labelled prev/next.
4. **`MediaCard`** gets `type="series"` and badge slots, plus extracted `FavoriteToggle` and `RatingBadge`. This removes the duplicated favorite-circle classes (`MediaCard.vue:78` vs `Series/Index.vue:298`).
5. **`EmptyState`** and card-shaped skeletons on every grid: add a `WatchHistoryCardSkeleton`, and add skeletons to Collections and Dashboard.

Tests: feature tests stay green. Vue type-check and build pass. Snapshot or a11y checks on the new components use the source-scan test from Phase 0.

### Phase 3 — Move modals onto `AppDialog` (22 files)

> Done 2026-12-05: page modals use `BaseModal` (reka dialog); the Organizer execute confirm uses `ConfirmModal`; player panels use `components/player/PlayerPanel.vue` (stays inside the player so it shows in fullscreen, focus trapped, Esc left to the player's shortcut handler); the mobile menu drawer gained a focus trap.

In priority order:

1. The worst for accessibility, all with no Esc and no trap: `UnifiedJobCenterModal`, `TorrentSuggestionsModal`, `AddDownloadModal`, `DownloaderGuideModal`, `DownloaderSettingsModal`, `OrganizerItemCorrectionModal`, `OrganizerBatchCorrectionModal`, `FastOrganizeModal`, `ScoutSeriesInspectorModal`.
2. `Organizer/Index.vue:473`: the inline confirm becomes `ConfirmModal`.
3. The browse modals: `MediaDetailModal`, `TrailerModal`, `FixMatchModal` and `CollectionManagementModal`, which goes full-screen and stacks its panes on phones.
4. The player modals, through a dark `PlayerDialog` variant: `CinemaEqualizerModal`, `CinemaSubtitlesModal`, `CinemaSubtitleSearchModal`, `CinemaPlaylistDrawer`, `SubtitlePickerModal`.

### Phase 4 — Move buttons onto `AppButton`, page by page

> Done 2026-12-05: action buttons in the shell, browse and admin pages use `Button` / `ActionButton`; tabs, pills, chips, keypad keys and card links were left as they are. Users uses `PageBanner`; Movies and Series open with a `PageBanner` above the spotlight. Series cards stay separate from `MediaCard` (MediaCard always shows quick-play, has no seasons badge or real link).

Go in this order so each commit is reviewable. The shell comes first because it shows on every page.

| Step      | Files                                                                                                                        |
| --------- | ---------------------------------------------------------------------------------------------------------------------------- |
| 1. Shell  | Navbar, Sidebar, MobileMenuDrawer, MobileBottomNav, LiveSearchDropdown, Login and PinPad (merge their duplicate back button) |
| 2. Browse | Dashboard, Movies, Series (switch to `MediaCard`), Series/Show, Collections, WatchHistory, FilterBar, FixMatch*              |
| 3. Admin  | Scanner (14 raw buttons), Metadata (13), Subtitles (11), Organizer, Downloader, Scout, Settings, Users, Analytics, Docs      |

Also in this phase:

- `Users/Index.vue:344` switches to `PageBanner`, like the other 9 admin pages.
- Pick one top for the browse pages. Use `PageBanner` (title, count, actions) everywhere, and keep `HeroBanner` as an optional spotlight below it on Movies and Series.
- Use `LiveSearchDropdown.vue:336`: an icon-only submit button on phones, instead of hiding it.

### Phase 5 — Player

- **Done 2026-12-05:** `PlayerIconButton`, the ⚙ settings popover, the accessible speed menu, i18n, the 5s auto-hide, the resume banner and the seek feedback.

- **Direction: keep the player fixed LTR in every language.**
    - Keep the root `dir="ltr"` (`CinemaPlayer.vue:546`) and add a comment saying it is on purpose.
    - Arabic text inside the player still needs `dir="auto"` on its own text (titles, subtitle names, translated labels), so words read correctly inside the LTR layout.
    - Exclude `components/player/*` from the Phase 8 physical-direction check.
- **Seek fixed (done 2026-12-05):** seeking back on the server remux stream jumped to the start and then froze. The browser can't seek inside that stream (`seekable` is empty, `Accept-Ranges: none`), so jumping in the element made Chrome re-request it from the start. Seeks now restart the stream at the target unless the element can really seek there (`lib/player/elementSeek.ts`).
- **`PlayerIconButton`:**
    - 44px, 56px on TV.
    - One radius, a focus ring, a required label, and an optional `pressed` prop.
    - Replaces the mixed header and control-bar buttons. Today these are 24–36px and use rounded-xl, -2xl and -full.
- **Header crowding at 375px:**
    - Move shader, data saver and engine into one ⚙ settings popover.
    - The header keeps back, title, resolution and close.
- **Speed menu** (`CinemaControlsBar.vue:236`):
    - Add `aria-expanded` and `aria-haspopup`.
    - Make the options `menuitemradio`.
    - Close on Esc and on a click outside.
- **i18n** for strings that are still hardcoded English:
    - engine labels and tooltips (`CinemaHeader.vue:170-179`)
    - shader names (`CinemaHeader.vue:125`, duplicated at `CinemaPlayer.vue:193`)
    - the diagnostics HUD
    - "No Subtitles Found", "English", "Downloaded", "Subtitle"
    - the font name "System"
    - the Subtitles page placeholder (`Subtitles/Index.vue:673`)
- **Controls auto-hide:**
    - Raise it from 3.5s to about 5s.
    - Reset it on keydown and focusin as well as the mouse, for TV remotes and keyboards.
- **Resume banner:**
    - Make it 44px.
    - Pause the 10s auto-dismiss while it is focused or hovered.
- **Seek feedback:** drop `animate-pulse`.

### Phase 6 — Responsive

- **Done 2026-12-05:** tables become card lists below sm; the stepper is compact on phones; the listed tap targets are 44px.

- Wide tables become stacked cards below sm, through `DataTableCard`: `Subtitles/Index.vue:845`, `OrganizerDryRunStep.vue:326`, `Analytics/Index.vue:751`.
- `DownloadStageStepper.vue:70`: below sm, show a compact "Stage 3 of 5 · Name" instead of fixed `min-w-[90px]` steps.
- `MediaDetailModal`: full-width sheet on phones (no `my-8`).
- `CinemaDiagnosticsHud`: `max-w-[calc(100vw-2rem)] max-h-[70vh] overflow-auto`.
- Bring the small tap targets up to 44px:
    - `HeroBanner.vue:309`
    - `WatchHistoryCard.vue:283`
    - `LiveSearchDropdown.vue:325`
    - `MobileMenuDrawer.vue:377`
    - `DownloadItemCard.vue:363`
    - `Collections/Index.vue:534,549`
    - `CinemaControlsBar.vue:80`
- Check every page at 375 / 768 / 1280 / 1920 px in the browser, in both EN and AR.

### Phase 7 — UX safety

- **Done 2026-12-05:** watch-history removal waits behind an Undo toast (`lib/deferredAction.ts`); clearing the cache asks first; clear-all can be undone (inline Undo in TorrentFileSelector, because it sits inside a dialog); toasts stay clickable over dialogs; the badge bumps only when its count changes.

- Removing a single watch-history item gets an **Undo** in the toast (`WatchHistory/Index.vue:242`). It currently deletes at once, while "Clear all" asks first.
- Add a confirm step before clearing the media cache (`MediaCacheSection.vue:36`).
- Add undo to the "clear all" actions in `BackupSectionPicker.vue:87` and `TorrentFileSelector.vue:149`.
- Make sure the download-delete toast shows its Undo action. The timer exists in `useDownloader.ts:517`.
- Make the sidebar badge pulse only when its count changes, not all the time (`Sidebar.vue:380`).

### Phase 8 — Keep it from drifting back

- **Done 2026-12-05:** `tests/Unit/DesignDriftTest.php` fails on physical direction classes, on `fixed inset-0` outside the dialog components, and on raw palette colours. `IconButtonLabelTest.php` already covers unlabeled icon buttons.

Extend the Phase 0 source-scan test so it fails on:

- physical direction classes (`ml-`, `mr-`, `pl-`, `pr-`, `left-N`, `right-N`, `text-left`, `text-right`, `border-l`, `border-r`) outside `components/player/*`, which stays LTR on purpose
- `fixed inset-0` outside `AppDialog`
- raw palette colors (`red-`, `blue-`, `cyan-`, `slate-`) in components
- icon-only buttons without `aria-label`

Then record the button and modal rules with `record-rule` in `.ai/rules`, so future work follows them.

## Standing rules (until they can be recorded in `.ai/rules`)

- Action buttons use `Button` or `ActionButton`. Async actions use `ActionButton`, which shows a spinner and then success or error; resolving `false` means it failed. Icon-only buttons need a label.
- Dialogs use `BaseModal`, `ConfirmModal`, or `PlayerPanel` inside the player. Do not hand-build a `fixed inset-0` overlay.
- Use logical direction classes everywhere except `components/player/*`, which is LTR on purpose.
- Use theme tokens, not raw palette colours.
- Destructive single-item actions get an Undo; bulk destructive actions ask first.

## Effort and order

| Phase                      | Size           | Risk                                     |
| -------------------------- | -------------- | ---------------------------------------- |
| 0 Accessibility quick wins | S (½ day)      | none                                     |
| 1 Tokens                   | S              | low                                      |
| 2 Shared parts             | M              | low, new files only                      |
| 3 Modals                   | L (22 files)   | medium, focus and close behavior changes |
| 4 Buttons                  | L (~300 sites) | low per page, done page by page          |
| 5 Player                   | M              | medium, the player is used most          |
| 6 Responsive               | M              | low                                      |
| 7 UX safety                | S              | low                                      |
| 8 Guards                   | S              | none                                     |

Recommended start: Phases 0 → 1 → 2. After them every later phase is mechanical, and Phase 0 fixes the accessibility problems straight away.
