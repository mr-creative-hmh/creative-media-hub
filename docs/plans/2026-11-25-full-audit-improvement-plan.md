# Creative Media Hub — Full Audit & Improvement Plan

**Date:** 2026-11-25 · **Status:** Draft v3 for review — Phases 1–4 done and committed on `fix/audit-phases-1-3` (`2f6f527`, `4159c6e`); Phases 5–7 added from your new reports; old Phases 5–7 renumbered to 8–10

**Context (v2):** The app is for **local use only** — on this laptop and other devices on the home LAN (phones, TVs, other PCs). It is not exposed to the internet. This version re-prioritizes accordingly:

- Internet-attacker hardening (SSRF, CSRF edge cases, debug pages, admin-only abuse) is **deprioritized**.
- What still matters: things that **break your data**, things that **work against you in your own browser** (any website you visit can reach `localhost`), **household boundaries** (kids profile, other LAN devices), and **laptop resources** (CPU, battery, disk).

Four parallel read-only audits (backend security, backend architecture/perf/tests, frontend code, UI/UX/motion/a11y). Items marked ✅ were re-verified by reading the code.

**Baseline health:** PHPUnit 206 tests / 1,565 assertions all pass · `vue-tsc` 0 errors · Larastan level 7: 681 errors (no baseline) · `storage/logs/laravel.log` is 202 MB.

Each phase is one commit (or PR) with its own tests. Phases are ordered by how much they hurt you day-to-day.

---

## Phase 1 — Data-integrity & correctness bugs (highest priority) — ✅ done

These silently damage your library or DB regardless of who uses the app.

| #      | Problem                                                                                                                                                                                                                                    | Where                                                                               | Fix                                                                                    |
| ------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ----------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------- |
| 1.1    | Organizer collision rename (`dest (1).ext`) isn't propagated → DB points at the _other_ file, the moved file is orphaned.                                                                                                                  | `PhysicalOrganizerService.php:1445-1454` (callers `:1327`, `:1350`)                 | Return the final path; use it for DB + subtitle updates.                               |
| 1.2    | Rename rewrites subtitle paths with `str_replace` (also hits the folder name) → subtitles 404 after rename.                                                                                                                                | `MetadataManagementController.php:560-566`                                          | Rebuild as `dirname(old)/newBase.suffix`.                                              |
| 1.3    | `wipeFolderMedia` prefix `like "H:/Movies%"` also wipes `H:/Movies2`; leaves orphan seasons/series/subtitles/history.                                                                                                                      | `ScannerController.php:309-332`                                                     | Match `"$clean/%"`; move to a service that cleans related rows in a transaction.       |
| 1.4    | SQLite backup copies the live DB file; restore overwrites it while streams/scheduler hold connections (corruption risk, worse on Windows file locks); the safety backup name is constant, so a second restore destroys the rollback point. | `DatabaseBackupService.php:117-125, 307, 633-642`                                   | `VACUUM INTO` for backup; maintenance mode during restore; timestamped safety backups. |
| 1.5    | Organizer/scanner batch state is read-modify-write in cache with no lock → duplicate copies and counter drift (two tabs, or the scheduled watcher running alongside).                                                                      | `PhysicalOrganizerService.php` ~`:1016`, `VirtualLibraryScannerService.php:185-313` | `Cache::lock(key)->block()` per batch.                                                 |
| 1.6    | Subtitle `language` param goes straight into a path and a delete glob → a bad value (e.g. `*`) deletes all `.srt` files for a title.                                                                                                       | `SubtitleController.php:442`, `SubtitleManagerService.php:340-358`                  | Validate `regex:/^[a-z]{2,3}(-[a-z]{2})?$/i`; `preg_quote` before glob.                |
| 1.7    | HTTP Range: `end` not clamped, `start>end` gives 206 instead of 416, suffix ranges (`bytes=-500`) ignored → broken seeking on some TV/phone players on the LAN.                                                                            | `StreamRemuxService.php:46-59`                                                      | Proper RFC 7233 parsing + 416 responses.                                               |
| 1.8 ✅ | `missing_arabic` filter uses top-level `orWhereNull` → breaks search precedence on the Metadata page; stat counts only `overview_ar`.                                                                                                      | `MetadataManagementController.php:91-92`                                            | Wrap in `where(fn …)`; align stat.                                                     |
| 1.9    | Remux with null `file_path` → 500; ffprobe on Windows breaks on filenames with `%` `!` `"` (e.g. "100% Wolf").                                                                                                                             | `StreamController.php:89-146, 294`                                                  | Guard → 404; use `Process` with array args / reuse `MediaProbeService`.                |
| 1.10   | Larastan real bugs: `WindowsResilientSQLiteBuilder.php:17,25` calls undefined grammar methods; `false` passed into `foreach`/`File::put` in two commands.                                                                                  | see larastan output                                                                 | Fix those, then generate a baseline for the rest.                                      |

---

## Phase 2 — Local & LAN essentials (small, cheap, still worth it) — ✅ done

Only the items that matter for a home setup.

| #      | Problem                                                                                                                | Why it matters locally                                                                                                                                                                                                                                                             | Fix                                                                                                                                                                                         |
| ------ | ---------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 2.1 ✅ | aria2 RPC listens on all interfaces with **no secret**.                                                                | Not about internet attackers: **any website you open in your browser** can send requests to `localhost:6800` and tell aria2 to download/write files anywhere on your disk (incl. into the app's `public/` folder → code runs). Loopback-only does _not_ fix this; the secret does. | Generate a random `--rpc-secret` (stored in AppSetting), send `token:<secret>` on every call. Also `--rpc-listen-all=false` unless you want to control aria2 from other devices. ~20 lines. |
| 2.2 ✅ | **Parental controls only apply to two index pages** — `canAccess()` is never called.                                   | A kids profile can open/play restricted titles from detail pages, dashboard, hero carousel, collections, cast explorer, search, "up next" playlist and stream links. The feature effectively doesn't work.                                                                         | `canAccess()` check → 403 on show & stream; `applyScope()` on every listing; hero/collection caches keyed per rating tier.                                                                  |
| 2.3 ✅ | No limit on PIN attempts.                                                                                              | Only matters for household boundaries (a kid guessing the admin PIN).                                                                                                                                                                                                              | Simple `RateLimiter` (5 tries/min per profile) — a few lines.                                                                                                                               |
| 2.4    | No cap on concurrent ffmpeg processes.                                                                                 | Reframed as **laptop resources**: several devices streaming + transcode = CPU pegged, fan/battery, UI stalls.                                                                                                                                                                      | `Cache::lock` slot semaphore (e.g. max 2 transcodes); clear message when busy.                                                                                                              |
| 2.5    | Stream routes are public (no session).                                                                                 | Low on a home LAN, but it is what makes 2.2 bypassable: a stream link works for any profile.                                                                                                                                                                                       | Fold into 2.2: short-lived signed stream URLs carrying the profile id, so the parental check can run on stream requests. Skip if you don't use the kids profile.                            |
| 2.6    | Deactivating a profile / changing its PIN doesn't log out that profile's devices.                                      | Household boundary only.                                                                                                                                                                                                                                                           | Rotate `remember_token` + delete sessions on deactivate/PIN change.                                                                                                                         |
| 2.7    | Detail pages eager-load **every profile's** watch history; legacy rows without an owner can be deleted by any profile. | Profiles see/alter each other's history.                                                                                                                                                                                                                                           | Constrain to `auth()->id()`.                                                                                                                                                                |

### Deprioritized for local use (kept here for the record, not planned)

- SSRF via subtitle `download_url` / download inspection / artwork URLs (only you supply these).
- Artwork downloader extension/MIME check — **one exception worth keeping as a 3-line fix**: force `jpg/png/webp` so a bad metadata URL can't drop an `.html`/`.php` into `public/storage`.
- `api/*` CSRF exemption — the browser's SameSite=lax cookies already block cross-site posts; revisit only if the app ever leaves the LAN.
- Admin `relocateFile` accepting any path (you are the only admin).
- `APP_DEBUG=true` — fine for local; turn it off only if you expose the app.

---

## Phase 3 — Quick UX / accessibility wins — ✅ done

1. ✅ **Player shortcuts hijack browser shortcuts** (Ctrl+C/F/D…) — no modifier check; Space also fires on a focused button (double action). `composables/player/useCinemaKeyboardShortcuts.ts:33-95` (+ duplicate in `BandersnatchPlayer.vue:903-935`).
2. **Download delete**: no confirm, no error check, no rollback (`useDownloader.ts:525-535`) → reuse the undo-toast pattern from `WatchHistoryBar.vue:105-121`.
3. ✅ **Light-mode glass never applies** — `.dark .cf-glass, .cf-glass` selector overrides it (`app.css:634`).
4. **Laptop performance**: remove `backdrop-filter` blur from `MediaCard` grids and form fields (≈267 `cf-glass` + 123 `backdrop-blur` uses); keep glass for navbar/sidebar/modals. Noticeable on battery and integrated GPUs.
5. **Server-render `dir`/`lang` on `<html>`** in `app.blade.php` (fixes the RTL flash "?Who's Watching" and dialogs/toasts teleported outside the layout).
6. **Touch-friendly on phones/tablets on the LAN**: media-card play overlay is hover-only, scrubber thumb is hover-only, favourite button is 28px, bottom-nav labels are 10px and truncate in Arabic.
7. Global `:focus-visible` ring + keyboard-reachable media cards (`MediaCard.vue:18` is a `div @click`) — useful for keyboard / TV-remote navigation.
8. Replace native `confirm()` in `CollectionManagementModal.vue:153` with `ConfirmModal`.
9. Hero carousel: pause button, pause when tab hidden, respect `prefers-reduced-motion` (`HeroBanner.vue:71,131`).
10. Translate hard-coded English labels in the player (Mute, Fullscreen) and Downloader (Delete) via `t()`.

---

## Phase 4 — Frontend architecture — ✅ done

1. ✅ **Scout loads its data twice on every visit** — `onMounted` fallbacks fire because the props are `Inertia::defer` (always undefined at mount). Remove fallbacks, use `<Deferred>` + skeletons. `pages/Scout/Index.vue:780-793`. Also drop the `$isTest` branches in `MediaScoutController.php:43-51`.
2. ✅ **Persistent layout** — 17 pages wrap `<AppLayout>` themselves, so every navigation remounts it (re-fetches watch-history bar and scanner status, rebuilds player shells). Set a default layout in `createInertiaApp`.
3. **One HTTP layer** — 120 raw `fetch()` calls, 70 manual CSRF reads, 4 copies of `getCsrfToken`, only 19 send `Accept: application/json` (so validation/auth errors get swallowed as JSON parse errors). Adopt Inertia v3 `useHttp` (or a single `lib/http.ts`) built on Wayfinder route helpers (only 4 files use Wayfinder today).
4. `router.reload()` without `only` (Metadata ×4, Collections/Show, Scanner ×2 inside uncleared `setTimeout`s).
5. **i18n**: 405 inline `isRTL ? 'ar' : 'en'` ternaries although `en.json`/`ar.json` already have full 645-key parity → move to `t()`.
6. Extract one `useBatchJob()` from the three copy-pasted job loops (`useScanner`, `useSubtitleJob`, `useOrganizerPlan`); stop the 500 ms poll while paused.
7. **Domain types** (`types/media.ts`: MediaItem, Series, Episode, Download, Subtitle) — 391 `any`.
8. Remaining physical spacing classes → logical (`ms/me/start/end`) for RTL.

---

## Phase 5 — Reported bugs: scanner & organizer (new, v3) — ✅ done

Root causes below were verified against the code and the real library (read-only).

| #      | Problem                                                                                                                                   | Root cause                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                  | Fix                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                  |
| ------ | ----------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 5.1 ✅ | **Incremental series scan always reports ~4–5 "new" items** even when nothing changed.                                                    | `The Rings of Power/Season 03` holds byte-identical duplicates for S03E01–E04 (`… Marnukh.mkv` **and** `… Marnukh [1080p].mkv`). One episode row can point to only one file, so incremental mode (`VirtualLibraryScannerService.php:964-1001`, exact-path match) always sees the other copy as unindexed; `indexSeriesEpisode` (`:872-884`) then overwrites the episode's path with it, so the next scan sees the first copy as new again — they swap forever (re-probing with ffprobe and re-attaching subtitles each time). Movies are not affected (0 of 744 re-queued). | Only re-point an episode when its stored file no longer exists (a real rename/move). When both files exist, keep the current path, log it and report the extra file as a **duplicate** (shown in the scan log, not counted as new). Skip such duplicates when building the incremental queue. Tests: duplicate pair stays stable across 2 incremental scans; a genuine rename still updates the path. _Your call separately:_ delete the four `[1080p]` copies.                                                                                                                                                      |
| 5.2 ✅ | **Clicking a button in the job modal after an organizer dry run reloads the page**, although the plan is already shown in the background. | `UnifiedJobCenterModal.vue:166-174` (`navigateToEnginePage`) always does `router.visit(path)`. The Organizer page has already switched itself to step 2 (`Organizer/Index.vue:182-199`); the visit re-creates the page, re-fetches the plan and **discards manual corrections** made in the review step.                                                                                                                                                                                                                                                                    | If the target page is already open, just close the modal and switch the step (the existing `cmh:navigate-step` event); only visit when coming from another page. Same guard fixes the Scanner/Subtitles buttons.                                                                                                                                                                                                                                                                                                                                                                                                     |
| 5.3    | **No way to add freshly organized files to the library** after an organizer run.                                                          | Execution records `completed_items` (source → destination) but nothing scans them. Moves/hardlinks of already-indexed items update DB paths; copies and raw downloads stay untracked.                                                                                                                                                                                                                                                                                                                                                                                       | New `VirtualLibraryScannerService::initScanForPaths()` (several folders, one de-duplicated incremental queue) + `POST /api/organizer/execute/scan-organized` that scans the distinct destination folders of the last run (409 if a scan is already running). UI: **"Add organized files to library"** button when execution completes, plus an optional **"Scan automatically when done"** checkbox; the background watcher uses the same method. Guards: normalise paths on both sides; warn in copy mode when the source is already indexed (would create a duplicate); only scan inside configured library roots. |

---

## Phase 6 — Player reliability (new, v3) — ✅ done (except the Herd worker count, see follow-ups)

Verified on a real file (Furiosa, MKV H.264 + AC3 5.1, drive H:) by running the exact ffmpeg commands the server uses.

### 6A. Resume / seek desync (audio, video, subtitles out of sync) ✅ root cause verified

- The server snaps the start time to an exact keyframe (`findPrecedingKeyframe`) and then seeks there with `-ss`. On MKV files with B-frames, ffmpeg on Windows lands **one keyframe group earlier** than asked: measured **1.4 s** early at 20:00 and **3.3 s** early at 1:15:00.
- The player assumes the stream starts exactly where it asked, so the **scrubber and subtitles run 1–3 s ahead**, there is 1–3 s of leading silence (the "audio off" you see), and saved progress drifts forward on every resume.
- Contributing bugs: the first resume, the engine fallback and the engine toggle don't snap to a keyframe at all (`useCinemaPlayback.ts:107-111, 162, 388`); the MSE path uses `-noaccurate_seek` and also reports the requested start instead of the real one (`StreamMseService.php:196, 233`); negative audio-delay values are silently clamped to 0 (`useCinemaAudioPipeline.ts:78, 160`).
- **Fix:** seek to `keyframe + 0.2 s` so ffmpeg lands on the intended keyframe, and report the real start (the keyframe) back; always resolve the keyframe on the server before building any remux/MSE URL (resume, fallback, toggle, seek) and offset the scrubber/subtitles by it; support negative audio delay.

### 6B. Remux gets stuck for ~a minute

- ffmpeg itself is fast (first byte ~0.1 s, ~30× realtime) — it is **not** the cause.
- **Likely causes, in order:** (1) the remux response says `Accept-Ranges: bytes` but can't seek (`StreamRemuxService.php:295`), so when Chrome reconnects with a `Range` request it gets the stream from the start again → stall/retry (MSE correctly says `none`); (2) Herd runs only **5 PHP workers** and each stream holds one for its whole length, so overlapping streams, seeks, progress saves and subtitle requests queue behind each other; (3) direct byte-range streams don't lift PHP's 30 s time limit, so they're cut and must reconnect; (4) a transcode slot left held by a killed worker returns a silent 503.
- **Fix:** send `Accept-Ranges: none` on remux (and 416 for a Range request); `set_time_limit(0)` on direct streams; raise Herd's PHP worker count (Herd setting, I'll show you where) or move streaming off PHP-FPM workers later; release transcode slots that outlive their worker.

### 6C. Choosing the right playback mode

- **10-bit HEVC** (5 of 6 HEVC files sampled are Main 10) is treated as browser-playable because the check only probes 8-bit HEVC → black screen or decode error. Probe the Main 10 profile and store bit depth from ffprobe.
- **Remux/MSE errors are swallowed** (`CinemaPlayer.vue:434`, `useCinemaPlayback.ts:146`): a failure or a 503 leaves an endless spinner. Add a step-down chain (direct → MSE → remux → transcode) with a clear message and retry on 503.
- **58 files have no codec info** in the DB; MKVs among them get a full GPU transcode (using up the 2 transcode slots) instead of a cheap copy. Probe them on demand (and in the scan) instead.
- The remembered engine choice is saved but never read back.
- **Deterministic decision table** (from stored ffprobe data):

| Container        | Video                                                               | Audio                             | Mode                                               |
| ---------------- | ------------------------------------------------------------------- | --------------------------------- | -------------------------------------------------- |
| mp4 / m4v / webm | H.264 8-bit, or HEVC/AV1/VP9 the browser supports _at that profile_ | AAC / MP3 / Opus / FLAC           | Direct (seekable, zero CPU)                        |
| any              | as above                                                            | anything else (AC3, DTS, TrueHD…) | MSE: video copied, audio → AAC                     |
| any              | not playable (HEVC Main 10 without support, MPEG-4, VC-1…)          | any                               | Transcode (slot-limited; 503 → retry with message) |
| unknown codecs   | —                                                                   | —                                 | Probe now, then use the table                      |

Any playback error steps down one row.

---

## Phase 7 — Player as its own page (new, v3 — recommended) — ✅ done (interactive Bandersnatch player still an overlay)

**Recommendation: yes.** Today the player is an overlay rendered by the layout over whatever page you're on.

**What a page gives you**

- A real URL per title (`/watch/movie/{id}`, `/watch/episode/{id}`, optional `?t=1234`): refresh resumes playback instead of closing it, you can bookmark it or open it on a TV or phone on the LAN, and the browser/phone **Back button closes the player** (today Back leaves the page underneath).
- The player and its heavy code only load on that page, and everything is torn down cleanly when you leave (no hidden video element, audio context or ffmpeg stream kept alive behind the catalog).
- The server prepares everything the player needs in one place (stream mode from the table above, keyframe-safe resume position, subtitles, next episode / collection playlist) instead of each catalog page assembling it.

**How returning to where you clicked Play works**

- Every Play button becomes a link to the watch page that carries where you came from (`?from=/series/12?season=2`), validated server-side to be an in-app path.
- Close / Esc / Back: if the previous history entry is that page, use `history.back()` — Inertia restores that page **from history without re-fetching**, including its scroll position and filters, so you land exactly on the card you clicked. If you arrived directly (bookmark, refresh, another device), go to `from`, or the title's details page as a fallback.
- "Next episode" / playlist moves use `router.replace`, so Back still returns to the page you started from rather than stepping through every episode.
- Progress is saved on leave (keepalive request), so the Continue Watching row is up to date when you're back.

**Cost / risk**

- Medium: the watch page uses no layout (full-screen), all play entry points switch from `usePlayer().play()` to a link (about 18 call sites), and the interactive (Bandersnatch) player moves to its own page too.
- The video can't keep playing while you browse the catalog (no mini-player). If you want that later, it can be added as a separate feature.

**Order:** do Phase 6 first (fix playback inside the current player), then move it to a page, so the two changes don't hide each other's bugs.

---

## Phase 8 — Backend architecture & performance — ✅ done (queued work runs as detached background commands; organizer/scanner batches still browser-driven)

1. **SQL pagination** for `MetadataManagementController::index` (currently loads every movie+series, sorts and slices in PHP, plus 7 uncached counts).
2. **Queued jobs** (queue is already `database`, zero jobs exist): episode enrichment (`SeriesController.php:278` runs `Artisan::call` inside the request), artwork caching, organizer/scanner batches. Today these only progress while a browser tab stays open. Needs a queue worker in `Start-CreativeMediaHub.ps1`.
3. **Lean Inertia props**: Dashboard sends full models (+10 uncached queries for vibes) → `select()`/Resources + cache; `DiskOrganizerController` calls `file_exists()` on every item in-request; defer heavy props.
4. Unbounded loads → `lazy()`/`chunk()`/column selects (`LibraryGapService:53,269`, `LibraryMasterIndexService:762,817`, `QualityUpgradeAuditService:244`); N+1 at `LibraryMasterIndexService:589`.
5. **FormRequests + services** extracted from the fat controllers: `MetadataManagementController::renameFile` (321 lines), `MediaScoutController::discoverSeriesDetails` (399), `SubtitleController::search` (249) / `forMedia` (204).
6. **Drive paths** (`H:/Entertainment`, `D:/Downloads`, `D:/Media`) and magic collection id `1758656` → one config/AppSetting entry, so moving a drive or adding a disk doesn't need code changes.
7. Dedupe: 6 private `formatBytes` copies → `ByteFormatter`; 3 USERPROFILE lookups; StreamController's own ffprobe → `MediaProbeService`.
8. Remove `runningUnitTests()` branches in `DownloadManagerService` (8 places) and `CollectionController:69`; fake `Aria2Service` in tests instead.
9. Dead stream cache-status / stop-stream endpoints (nothing writes their pid/lock files) → remove, or implement real process tracking so you can stop a runaway transcode.
10. **Disk usage**: `LOG_STACK=daily` with retention (log is 202 MB); null log channel in phpunit.

---

## Phase 9 — Tests & tooling — ✅ done

- `Http::preventStrayRequests()` globally in `TestCase::setUp`; Inertia SSR is off in tests (`INERTIA_SSR_ENABLED=false`) — it was calling the SSR server on every page render.
- Smoke tests for all 13 maintenance commands + `organizer:watch`, sandboxed so they can never touch the real index or drive. They found two bugs: `organizer:watch` (scheduled every 5 min) crashed on an undefined `organized_count`, and it ran even with the watcher switched off — it now does nothing while off.
- New coverage: organizer dry-run → batched move with pause/resume/cancel; scanner start → batches → status with pause/cancel and viewer denial; watch history 92 % completion rule and per-profile isolation (list/delete/clear).
- Larastan: fixed the real bugs it pointed at — filtering Series by favourites crashed (`MorphMany` not imported → 500); rebuilding the master index dropped web-fetched collection parts and marked owned parts as missing (`void` result used; string vs int `tmdb_id`). Remaining 656 findings (mostly missing array value types) are in `phpstan-baseline.neon`; `phpstan analyse` passes.
- `php artisan test --compact` no longer hangs (cause was a real aria2c launched by a test and SSR calls): full suite 328 tests in ~23 s.

---

## Phase 10 — Bigger UX enhancements (optional, design-heavy)

1. **Player for every screen on the LAN** — ✅ done except the Bandersnatch rebuild: draggable seek bar (mouse + touch, keyboard slider with Home/End/PgUp/PgDn) with frame previews (ffmpeg, one cached frame per 10 s, behind the same parental/stream rules), `?` shortcut overlay + toolbar button, "Resumed at … · Start over" banner, G/H subtitle timing, −/+ subtitle size, N/P next/previous, Esc closes a panel, then leaves fullscreen, then exits. Also fixed: the watch page (Phase 7) had no toaster, so every player message was invisible. _Still open:_ rebuild `BandersnatchPlayer.vue` (1,955 lines, interactive episode only) on the shared `composables/player/*`.
2. **Unified activity center** — ✅ done: moving files (organizer step 3) is now an app-wide job (`useOrganizerExecution`) instead of a loop inside the Organizer page — it keeps going on other pages, is picked back up after a reload, and auto-adds the files to the library from anywhere (before, leaving the page paused the move with no trace). The activity center's organizer tab shows the move with pause/resume/cancel and its log (log levels were missing); active downloads are counted in the badges with a link to Downloads; the phone bottom bar has a jobs badge; the hero carousel no longer advances in a hidden tab (the downloader already paused itself). The duplicate dashboard scan buttons were already gone (Phase 4).
3. **Design-token & motion pass** — ✅ done (look-neutral, as decided): `success` / `warning` / `danger` / `info` colour scales (same values as emerald / amber / rose / sky) and 1,452 raw classes converted to them, to `accent-*` (cyan was already remapped to the accent) and to `muted-foreground`; `transition-all` 469 → 23 (kept only where size/position animates); shared `EmptyState` on Movies, Series, Collections and Watch History — Movies/Series now tell "no matches → Reset filters" apart from an empty library, and the "run a scan" link shows for admins only; catalog pages use the width of big screens (`3xl`/`4xl` breakpoints, up to 8 poster columns at 1920 px). _Left as is:_ ~550 slate greys, purple/indigo highlights (would be a visible restyle).
4. **Split giant pages** — ✅ done, no visible change: Scout 3,694 → 585 lines (10 section/tab components, `useScoutDiscover`, `useScoutUpgrades`, `scoutHelpers`); Downloader 2,381 → 377 (metrics bar, download card, stage stepper, details drawer, add/settings/guide modals, file selector); Settings 1,946 → 194 (accent, providers, API keys, transcoder, cache, backup & restore sections); FixMatchModal 1,800 → 572 (header, location bar, toolbar, one component per tab) with the same props/events. Children never mutate props (`defineModel` / emits). Class attributes per page are identical before/after; all four checked in the browser.

---

## Phase 11 — Remaining items: solutions & plan (proposed, not started)

Order below is the recommended order: 11.1 and 11.2 change how well the app works for every device on the LAN; 11.3–11.6 are quality and polish.

### 11.1 Streams no longer hold Herd's PHP workers (item 3) — ✅ done

**Result.** Direct streams are handed to nginx automatically when the request came through Herd (`VALET_STATIC_PREFIX`, the same mechanism Herd uses for static files; `MEDIA_STREAM_OFFLOAD=off` turns it off). Measured with 8 independent viewers at ~1080p rate: all streamed at full rate (first byte 0.1–0.3 s) while PHP pages answered in 0.09–0.27 s. Byte ranges, seeking (50 min jump in 0.7 s) and paths with spaces, brackets and `&` verified against the files on disk. Remux/MSE streams still run through PHP (ffmpeg).
**Problem.** Herd on Windows runs a fixed pool of 5 `php-cgi` workers. Every playing video holds one worker for the whole time it plays, so 4–5 devices watching at once leave no worker for page loads, and the app looks frozen.
**Solution.** Let nginx stream the file instead of PHP. Herd's site config already contains an internal file location (`/41c270e4-…/(DRIVE:)(path)`, used by Valet to serve static files). For a **direct** stream, Laravel checks access as today, then answers with only an `X-Accel-Redirect` header pointing at that location; nginx sends the file itself (with range requests and seeking) and the PHP worker is free within milliseconds. Remux/MSE streams (ffmpeg pipes) still need PHP; for those, cap them with the existing transcode slots so they can never take every worker.
**Steps.**

1. `config/media.php`: `stream_offload` (`x-accel` / `off`) and the internal prefix, read from `.env` (the prefix is specific to this Herd install, so it is detected/configurable, off by default until verified).
2. `StreamRemuxService::streamFileRange` → when offload is on, return the `X-Accel-Redirect` response (with `Content-Type`, since nginx has no type for `.mkv`); otherwise today's PHP range streaming.
3. Feature tests for both paths (header, access rules unchanged, missing file → 404).
4. Browser check: play + seek on 3 devices at once while browsing pages.
   **Caveat.** Only works when requests go through Herd's nginx (the normal `https://creative-media-hub.test` and LAN access through Herd). If LAN devices reach the app another way (e.g. `php artisan serve`), that path keeps PHP streaming. Effort: small (½ day).

### 11.2 Scans, organizing and the watcher run without an open browser tab (item 4) — ✅ done

**Result.** `php artisan jobs:work` (BackgroundJobsWorker) drives the library scan, organizer plan, file moves and subtitle health check batch by batch and runs `schedule:run` every minute (so the organizer watcher works). The app starts it detached after any scanner/organizer/subtitle-check request when there is work and no live heartbeat; it exits after 5 idle minutes unless the watcher is on. Plan and subtitle batches got the same lock as scan/move batches, so an open tab and the worker never process the same batch. Open tabs still drive too (harmless, they share the lock), so nothing changed in the UI. `MEDIA_BACKGROUND_WORKER=false` turns it off. Known gap: the browser's "add to library after organizing" choice lives in the browser, so a move finished with no tab open is only added to the library by the watcher's own scan or the next manual scan.
**Problem.** Library scans and organizer runs only advance while a browser tab is open and driving the batches; close the laptop lid or the last tab and they stop. The scheduled `organizer:watch` (every 5 min) never actually runs, because nothing runs Laravel's scheduler.
**Solution.** Add one long-running worker process that the app starts itself (no Herd/queue setup needed), reusing the existing `BackgroundArtisan` launcher:

- `php artisan jobs:work` — a small loop that (a) drives the active scan / organizer move / subtitle job batch by batch with the same services and locks the browser uses today, and (b) runs the scheduler once a minute (`schedule:run`), so the watcher works.
- The app starts it (detached) when a job starts and when the dashboard loads, if it is not running (PID file + heartbeat); it exits after a few idle minutes.
- The browser stops driving batches and only shows progress (the existing status endpoints), so pause/resume/cancel keep working from any device.
  **Steps.** 1) `jobs:work` command + heartbeat/PID lock; 2) start-if-needed from job start + layout; 3) switch `useScanner` / `useOrganizerExecution` / `useSubtitleJob` from "drive" to "watch" (keep driving as a fallback if the worker cannot start); 4) tests for the worker loop and the lock; 5) check: start a scan, close all tabs, reopen later → finished.
  **Alternative.** Herd Pro's managed queue worker + rewrite jobs as queued jobs. More moving parts and depends on Herd settings; the self-started worker is recommended. Effort: medium (1–2 days).

### 11.3 Styled (ASS/SSA) subtitles rendered properly (item 5) ✅

**Done.** `GET /stream/subtitles/{id}/ass` serves the original script (embedded tracks are copied out with ffmpeg `-c:s copy`, cached; a track whose content is not really ASS answers 404 so the player falls back to plain text). The player loads `jassub` lazily only for ass/ssa tracks, with Cairo for Arabic glyphs, and passes remux start offset + subtitle delay as `timeOffset`. The `EnableCrossOriginIsolation` middleware (COEP/COOP) was removed: nothing used `SharedArrayBuffer` and COEP blocked JASSUB's worker. Browser check: script fetched, worker loaded, canvas sized over the video; on-screen text not yet eyeballed.

**Problem.** ASS subtitles (anime, karaoke, signs) carry colours, fonts and positions; the player converts them to plain WebVTT text, so all styling is lost.
**Solution.** Render `.ass`/`.ssa` tracks with **JASSUB** (libass compiled to WebAssembly, MIT licence), drawn on a canvas over the video. Plain SRT/VTT keep today's overlay.
**Steps.** 1) endpoint returning the original ASS file (same access rules as subtitles today); 2) add the `jassub` package (needs your OK — new dependency, ~2 MB loaded only when an ASS track is chosen) and the Cairo font for Arabic; 3) in the player, pick the renderer by track format, pass the remux start offset (`timeOffset`) so timing stays right after seeking, keep the subtitle delay control working; 4) fallback to the text overlay if WebAssembly fails; 5) browser check on an anime episode and an Arabic ASS file. Effort: medium (1 day).

### 11.4 Shrink the Larastan baseline (item 6) — ✅ done (656 → 190 in batches 1–7 → 1 in batches 8–10)

**Batch 4.** Array value types (`array<mixed>`) on the five services with the most `missingType.iterableValue` findings (PhysicalOrganizer, LibraryMasterIndex, VirtualLibraryScanner, TorrentDiscovery, TmdbProvider); dropped a no-op `array_values()`. Doc-only otherwise; precise array shapes can follow when those services are touched.
**Batches 5–7.** Array value types on every remaining service/controller (two services with precise array shapes left for hand-typing); redundant `is_array()` checks dropped; duplicate keys removed from the Arabic ordinal and genre maps (the effective value is unchanged); a broken `@return` shape fixed. **Batches 8–10.** Every remaining finding fixed by hand per call site. Behaviour changes: fix-match rejects a non-numeric external collection id (422); backup/master-index JSON throws on encode failure instead of writing an empty file; a failed popen in BackgroundArtisan is reported. One finding stays in the baseline: Laravel's `Scope` passes `Builder<covariant TModel>`, which `ParentalControlService` generics cannot accept without a framework-side change.

**Batch 1.** Single-record lookups take an `(int)` id (an array id made `find()` return a collection and crash; 30 call sites); a direct stream whose file vanishes between the check and the open now answers 404 instead of crashing; an array-shaped stream cookie is treated as signed out; an unreadable uploaded .torrent answers 422. Left in the baseline: SQL alias reads (`selectRaw … as count`), PHPDoc shape mismatches and `missingType.*` (next batches). `composer test` already runs Larastan, so the baseline cannot grow.
**Batch 2.** Return types on page, JSON and stream controller actions; typed route ids; typed `compileCollections`. Mixed-shape parameters (`$item`, `$res`, `$movies`) stay untyped until their callers are tidied.
**Problem.** 656 old static-analysis findings sit in `phpstan-baseline.neon`; new code is checked, old code is not, and real bugs can hide in the baseline (Phase 9 found 4 there).
**Solution.** Burn it down in small, safe batches, highest-value categories first, regenerating the baseline after each batch so it only shrinks:

1. Likely-bug categories (~170): `property.notFound`, `argument.type`, `return.type`, `nullCoalesce.offset`, `method.notFound` — each fixed with a test when it is a real bug.
2. `find($id)` union noise: type route/request ids as `int`.
3. Array shapes (`missingType.iterableValue`, 324): add `@return array{...}` / `list<...>` to the most-used services first (scanner, organizer, metadata).
4. Add `composer stan` and run it with the tests so the baseline can never grow.
   Effort: ongoing; ~½ day per batch.

### 11.5 Optional visible restyle (item 7) — ✅ done (`surface`/`surface-raised`/`surface-overlay` + `ink`/`ink-soft`/`ink-muted`/`ink-faint` tokens in `app.css`; 595 slate/purple/indigo/violet utilities in 61 files converted; purple/indigo highlights now follow the accent colour)

**What it is.** The remaining ~550 slate greys and the purple/indigo highlights. Converting them is a visible change: purple/indigo highlights would follow your accent colour, and ~10 slightly different greys would collapse into 3–4 surface/text tokens.
**Plan.** 1) Define `surface` / `ink` tokens (e.g. `text-ink-soft` for today's slate-300); 2) restyle 2 pages (Scout, Downloader) and send before/after screenshots; 3) only if you like them, apply to the rest page by page. Effort: 1 day after approval. Recommended only if the current look bothers you.

### 11.6 Formatting clean-up (item 8) — ✅ done (formatting-only commit; add its hash to `.git-blame-ignore-revs`). Tool-generated files (CLAUDE.md, AGENTS.md, boost.json, skills-lock.json, package.json) are left in their tools' own style.

**Problem.** ~20 older files are not in the project's formatter style, so every edit to them also reformats unrelated lines and makes reviews noisy.
**Solution.** One format-only commit (`npx vp check --fix`, Pint already clean), with its hash added to `.git-blame-ignore-revs` so `git blame` still shows the real authors of each line. Effort: 10 minutes.

---

## Small follow-ups found during browser testing (fold into Phase 8/10) — ✅ done except the Herd worker count

- Remove five unused Scout section components (`components/scout/Scout*Section.vue`) — nothing imports them.
- When a movie file is missing, the direct stream redirects to a Google sample video ("Big Buck Bunny"), which fails with 403 — show "file not available" instead.
- The "Loading Page…" pill stays up 8–10 s on Scout while its deferred data loads — don't show the page loader for deferred-prop requests.
- Arabic bottom-bar label "Collections" is cut off on phones.
- Rollback (`down()`) of the parental-controls migration fails on SQLite (drops a column that still has an index).
- Herd on Windows runs a fixed pool of 5 `php-cgi` workers and exposes no setting for it in its config files; each playing stream holds one. If several devices stream at once, consider serving streams outside PHP (e.g. let nginx serve direct files via `X-Accel-Redirect`, or a small dedicated stream process).
- Subtitle styling from ASS files (colours, fonts, positions) is now stripped rather than rendered; rendering ASS styles properly would need a dedicated ASS renderer.

## UI/UX review (2026-11-29, ui-ux-pro-max checklist) — ✅ fixed

- Series always showed a fake "4K UHD" (hero, detail modal) / "1080p" (cards): series now carry the resolution most of their episodes have (`Series::withTypicalResolution()`); unknown resolution shows no badge. The library has no 4K files at all.
- Touch targets under 44px on phones: new `tap-area` / `tap-area-y` utilities (invisible hit area, no layout change) on navbar buttons, hero pause + slide dots (32px), filter chips, watch-history remove (also no longer hidden on touch tablets), Scout/Downloads row buttons; series favourite button got the 44px wrapper movie cards have.
- Unnamed controls: mobile logo link and the switch-profile button; Settings API-key / ffmpeg / language fields linked to their labels.
- Phone bottom bar sat above page modals (stacking context) — moved into the content column; Fix Match tabs and actions overflowed the modal on phones — 2×2 / 4-column grids below `sm`.
- Arabic bottom-bar "Dashboard" label was cut off — short label (الرئيسية).
- Admin tool pages (follow-up): Scanner log filters / remove folder / incremental scan, Settings test buttons, select/clear all, restore-mode chips and refresh, Metadata "Copy path", Organizer template link also got the 44px touch area.

## Already good (keep)

Admin route grouping & `EnsureAdmin`; no secrets in shared props; backup download/delete use `basename()`; ffmpeg `proc_open` uses array args; DB indexes are in good shape; player cleanup (MSE, AudioContext, listeners) is solid; reduced-motion CSS coverage; every `v-for` keyed; vue-tsc clean.

## Open decisions for you

1. ~~Do you use the kids/restricted profile?~~ **Decided: yes** — 2.2 + 2.5 stay (parental checks on every listing/detail/stream + signed stream links carrying the profile id).
2. ~~Control aria2 from other LAN devices?~~ **Decided: yes** — keep listening on all interfaces, protected by the `--rpc-secret` token.
3. ~~Dead stream-cache endpoints (5.9)~~ **Decided: remove** them.
4. ~~Scope~~ **Decided: Phases 1–3 first**, one commit per phase; Phases 4–7 reviewed again afterwards.

### New decisions for v3

5. **Order of the new work:** Phase 5 (scanner/organizer bugs) → Phase 6 (player reliability) → Phase 7 (player page) → Phases 8–10? (recommended)
6. **Duplicate episode files:** should a fresh/incremental scan just report duplicates (recommended), or also offer a one-click "remove duplicate copies" action?
7. **After an organizer run:** button only, or button **plus** an "auto-scan when done" option (recommended)?
8. **Player as its own page:** go ahead (recommended), or keep the overlay and only add a URL + Back-button support?
9. **Herd PHP workers:** OK for me to guide you through raising the worker count in Herd (it's a Herd app setting, not a project file)?
