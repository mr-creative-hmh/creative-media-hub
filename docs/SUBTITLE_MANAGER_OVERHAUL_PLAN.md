# Subtitle Pipeline Overhaul & Subtitle Manager Studio Plan

> **Created**: 2026-12-16
> **Scope Approved**: Execute **Plan Tracking Doc + Phase 1 + Phase 2 + Live DB Repair** first (with full tests, CI checks, and GitHub push after each phase), then review before **Phase 3 (Studio UI) + Phase 4 (Player Polish) + Final Delta Update Package & Remote DB Repair Script**.

---

## Live Library Forensic Audit Baseline (`8,219` Subtitle Rows)

Audited across **748** movies and **5,041** episodes (`6,104` embedded + `2,115` external subtitle records):

1. **Reacher S01E05 & 141 Title-Word Collisions (`EmbeddedSubtitleDetectorService`)**:
    - `resolveLanguageFromContext()` split the **video filename** on `[._-\s]+` and matched language codes before checking FFprobe metadata.
    - `Reacher - S01E05 - No Apologies [720p].mkv` had all 3 embedded tracks (`2x English`, `1x Romanian`) overwritten to `no` (Norwegian) because of `"No"` in the title.
    - Library-wide title collisions: `82` embedded rows misclassified as `no` (`" No "`), `52` as `is` (`" Is "`), `4` as `de` (`" De "`), `3` as `it` (`" It "`), and `8` multi-track episodes collapsed to a single wrong language.
2. **`142` `"Undetermined"` Embedded Tracks (`tam`, `tel`, `kan`, `mal`, `und`)**:
    - Reacher S03 & S04 carry 37–39 embedded tracks per episode including Tamil (`tam`), Telugu (`tel`), Kannada (`kan`), and Malayalam (`mal`), which displayed as `Undetermined` due to missing ISO-639-2 mappings across 3 fragmented language maps (`142` total `"Undetermined"` rows, `33` `und`, `1` `eng`).
3. **Playback Sync Overwrite Bug (`MediaSubtitleSyncService`)**:
    - `syncDiskSubtitles()` defaulted every external subtitle without `/\b(ar|ara|arabic)\b/i` to `'en' / 'English'`, clobbering `.fr.srt`, `.es.srt`, `.de.srt`, and untagged Arabic sidecars back to English whenever played.
    - `syncEmbeddedSubtitles()` skipped re-probing when any embedded row existed, leaving stale stream indices and unnormalized codes after release upgrades.
4. **Scanner Heuristics, `Subs/` Cross-Episode Pairing & Ghost DB Rows (`FilesystemScannerService`, `VirtualLibraryScannerService`)**:
    - `parseSubtitleMetadata()` matched full filename words before checking subtitle content.
    - `scanDirectory()` allowed `elseif ($isSubFolder) { $matches = true; }` even inside multi-episode season folders, attaching `Subs/*` tracks to every episode.
    - `attachAllSubtitles()` never pruned missing external subtitle rows (`88` ghost external rows currently point to missing files on disk).
5. **Content Language Detector Inaccuracies (`SubtitleLanguageDetectorService`)**:
    - `extractLanguageFromFilename()` scanned all filename title words instead of trailing suffix segments.
    - Single accented loanwords (`café`, `cliché`) gave `+15` to `es`/`fr`/`pt`; ASS headers/WEBVTT headers were not stripped; only read 64 KB; missing Persian (`fa`) vs Arabic (`ar`) and Ukrainian (`uk`) vs Russian (`ru`) disambiguation.
6. **Health Checker Format Bug & Missing Manager APIs (`SubtitleHealthCheckService`, `SubtitleController`)**:
    - Hardcoded `$targetExt = 'srt'` renamed `.ass`/`.ssa`/`.vtt` files to `.srt` without converting; duplicated ~200 lines between `checkAndNormalize()` and `processSingleSubtitleFile()`; fell back to `$videoFiles[0]` in multi-video folders; truncated job results at 500 items; `autoSync()` was unwired and wrote `.` ms into `.srt`; lacked library explorer, preview, language override, upload, extract, re-probe, and background batch acquisition APIs.

---

## Phase 1 — Unified Language Engine & Scanner/Sync Accuracy Fixes

- [x] **1.1** Create `app/Services/Subtitles/SubtitleLanguageRegistry.php` (single canonical ISO-639-1/2/BCP-47 registry for ~65 languages including `ta`/`tam`, `te`/`tel`, `kn`/`kan`, `ml`/`mal`, `fa`, `uk`, etc., plus strict trailing-suffix filename parser and track-title matcher).
- [x] **1.2** Refactor `EmbeddedSubtitleDetectorService` to delegate normalization/labels to `SubtitleLanguageRegistry` and **never** match language tokens from video container filenames; update `resolveLanguageFromContext()` and `detectLanguageFromFileContent()`.
- [x] **1.3** Upgrade `SubtitleLanguageDetectorService` (128 KB ASS read depth, strip ASS `[Script Info]`/`[V4+ Styles]`/`Style:`/`Comment:` and `WEBVTT`/`NOTE` headers, `fa` vs `ar`, `uk` vs `ru`, Indic/Thai scripts, proportional diacritic scoring, strict trailing-suffix fallback).
- [x] **1.4** Fix `MediaSubtitleSyncService` (`syncDiskSubtitles()` preserves valid DB languages & uses `SubtitleLanguageDetectorService`; `syncEmbeddedSubtitles()` re-probes stale/unnormalized embedded tracks).
- [x] **1.5** Fix `FilesystemScannerService` & `VirtualLibraryScannerService` (content-first detection for untagged sidecars, strict `sdh`/`cc`/`hi` tag matching, safe single-video-only generic `Subs/` fallback, prune ghost external DB rows on scan).
- [x] **1.6** Add unit & feature tests (`tests/Unit/SubtitleLanguageDetectionTest.php`, `tests/Feature/SubtitlePairingTest.php`, `tests/Feature/SubtitleHealthCheckTest.php`).
- [x] **1.7** Run Pint, PHPStan, `npm run check`, `npm run types:check`, full `php artisan test --compact`, `npm run build`, commit Phase 1, and push to `origin/main`.

---

## Phase 2 — Unified Health Engine, Embedded Repair CLI & Management APIs

- [x] **2.1** Unify `SubtitleHealthCheckService::checkAndNormalize()` onto `processSingleSubtitleFile()`, preserve `.srt`/`.vtt`/`.ass`/`.ssa` extensions, eliminate unsafe `$videoFiles[0]` multi-video fallback, deduplicate target collisions by quality, and keep all actionable items beyond 500 `already_standard` rows.
- [x] **2.2** Add `SubtitleHealthCheckService::repairLibrarySubtitles()` + `app/Console/Commands/RepairLibrarySubtitlesCommand.php` (`php artisan subtitles:repair-library`) to prune ghost external DB rows, normalize legacy codes, and re-probe/repair suspect & `"Undetermined"` embedded tracks.
- [x] **2.3** Create `SubtitleBatchAcquireService` and Form Requests (`UpdateSubtitleRequest`, `UploadSubtitleRequest`, update `SubtitleHealthCheckRequest` & `ShiftSubtitleTimingRequest`).
- [x] **2.4** Implement Subtitle Manager APIs in `SubtitleController` & `routes/web.php`: `GET /api/subtitles/library`, `GET /api/subtitles/series/{series}`, `GET /api/subtitles/stats`, `GET /api/subtitles/{subtitle}/preview`, `PATCH /api/subtitles/{subtitle}`, `DELETE /api/subtitles/{subtitle}`, `POST /api/subtitles/upload`, `POST /api/subtitles/{subtitle}/shift` (SRT `,` vs VTT `.`), `POST /api/subtitles/{subtitle}/extract`, `POST /api/subtitles/reprobe-embedded`, and `POST /api/subtitles/batch-acquire/*`.
- [x] **2.5** Add comprehensive feature tests (`tests/Feature/SubtitleManagementApiTest.php`).
- [x] **2.6** Run Pint, PHPStan, `npm run check`, `npm run types:check`, full `php artisan test --compact`, `npm run build`, commit Phase 2, and push to `origin/main`.

---

## Live Database Repair (After Phase 2)

- [ ] **DB.1** Run `php artisan subtitles:repair-library --dry-run` on live DB and inspect report.
- [ ] **DB.2** Run `php artisan subtitles:repair-library --fix` on live DB.
- [ ] **DB.3** Verify Reacher S01E05 (`en(2), ro(1)`), Reacher S03/S04 (`ta`, `te`, `kn`, `ml` with `0` `Undetermined`), library-wide `und_name = 0`, `ext_missing_on_disk = 0`, and `title_collisions` repaired.

---

## Phase 3 — Subtitle Manager Studio UI/UX (`Subtitles/Index.vue` Overhaul)

- [ ] **3.1** Defer initial `/subtitles` stats & missing payloads for instant page render + top Coverage & Health Alert Telemetry Bar.
- [ ] **3.2** Build modular components:
    - `SubtitleLibraryExplorer.vue` (Movies + expandable Series → Season → Episode browser)
    - `SubtitleInspectorDrawer.vue` (track inspection, cue preview, language override, default toggle, timing shift, embedded extract/reprobe, upload, delete)
    - `SubtitleHealthPanel.vue` (unified repair toggles including orphan prune & embedded repair, folder browser, issue-first table with cue preview)
    - `SubtitleMissingPanel.vue` (Movies + grouped Series/Season completion bars + background batch acquire/translate)
    - `SubtitleCloudSearchPanel.vue` (empty query, attach-to-media target picker, real ratings/downloads, working Attach action)
- [ ] **3.3** Complete EN & AR (`en.ts` / `ar.ts`) translations & RTL/LTR checks, tests, CI, commit, push.

---

## Phase 4 — Player Polish, Update Package & Remote Server DB Repair Script

- [ ] **4.1** Upgrade `CinemaSubtitlesModal.vue` & `useCinemaSubtitles.ts`: pin Arabic/English/active tracks at top, collapse remaining languages into `"Other Languages (N)"` (for 38-track shows like Reacher), add `"Save Delay to File"` for external tracks.
- [ ] **4.2** Player & E2E verification, full CI suite (`composer ci:check`), `npm run build`, commit & push.
- [ ] **4.3** Build final delta update package ZIP in `dist/` containing all updated files, `public/build/`, PWA files, and an automated `Apply-Update.bat` / `Apply-Update.ps1` script that clears caches, runs migrations (if any), and executes `php artisan subtitles:repair-library --fix` on the other copy of the application safely.
