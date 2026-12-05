# Phase 12 — New features and improvements (draft for review, v2)

**Status:** approved (v2). Progress: 12.1 ✅ · 12.2 ✅ · 12.3 ✅ · 12.5 ✅ · B.3 ✅ · B.2 ✅ · B.1 ✅ · 12.4 ✅
**Date:** 2026-12-02
**Scope:** home/LAN media server (Laravel 13 + Inertia v3 + Vue 3, SQLite, ffmpeg, Herd on Windows).

**Changes from v1 (your review):** removed requests from profiles, in-app notifications, watch together and multiple versions of one movie (low priority). No Rust for now. Steps renumbered.

How this plan was made:

- Features: compared with what Jellyfin / Plex / Emby offer, then checked the code so only real gaps are listed (e.g. "autoplay next episode" already exists, so it is listed as an upgrade, not a new feature).
- Rules applied (karpathy-guidelines, software-architecture): smallest change that does the job, one feature per step, each step has a test that proves it, reuse libraries before writing our own, domain names for new classes, business logic in services (not controllers or Vue files).
- UI (ui-ux-pro-max): every new screen uses the existing tokens (`surface*`, `ink*`, `accent-*`), 44px touch targets, works at phone / tablet / TV sizes, Arabic RTL.

Every step = code + tests + browser check + one commit.

---

## A. New features (recommended order)

### 12.1 Up-next countdown (upgrade of the existing autoplay) — effort: 0.5 day — ✅ done

**Today.** The player already autoplays the next episode with a toast.
**Change.** Replace the toast with a "Next: S1·E5 — title — in 10 s" card (Play now / Cancel), per-profile on/off setting. Uses 12.2's credits start when known, else the last 30 s.
**Tests.** Countdown starts at the right time, Cancel stops it, setting off = no countdown.

### 12.2 Skip intro / skip credits — effort: 2–3 days — ✅ done

**Problem.** Every episode makes you sit through the same intro; at the end you wait for credits to finish before "next episode".
**Solution.**

- Background job per season (existing `jobs:work` worker): extract the first 10 minutes of audio of each episode as a Chromaprint fingerprint (ffmpeg already has the `chromaprint` muxer on this machine), compare episodes of the same season to find the shared segment = the intro. Credits: `blackdetect` + `silencedetect` near the end, plus the shared-segment trick on the last 5 minutes.
- New table `media_segments` (episode_id, type intro|credits, start, end, confidence, source auto|manual).
- Player: "Skip intro" button while inside the intro (a free key, checked against the existing shortcuts); at credits start, 12.1's countdown card appears.
- Admin: per-episode manual fix (set start/end from the current player time).
  **Tests.** Segment finder unit tests on fixture fingerprints; feature test for the API; player shows/hides the button.
  **Result.** `media:detect-segments --series=|--season=` (also `POST /api/series/{id}/detect-segments`, runs in the background). Manual fix: `PUT/DELETE /api/episodes/{id}/segments/{intro|credits}` (never overwritten by detection). Skip intro button + key `I`. A 13-episode season takes ~22 s, so no Rust needed. Credits = shared end music only; `blackdetect` was not added (credits with a different song each episode are not found).

### 12.3 "Because you watched…" and "Recently added" rows — effort: 1–2 days — ✅ done

**What.** Per-profile rows on Home: recently added (by `created_at`), because you watched X (same collection → same genres + TMDb "similar" ids already in metadata → same cast/director), top picks for this profile.
**How.** A `ProfileRecommendationService` scoring local titles only (no external calls at request time), cached per profile for 1 hour, respects parental scope.
**Tests.** Scoring tests on factory data; parental scope never leaks restricted titles.
**Result.** "Because you watched X" (shared genres ×2, same collection +5) and "Top picks for you" (genres of the last 30 watches, recent ones weigh more), 12 cards each, deferred prop with a skeleton, cached 1 h per profile + parental tier and refreshed on a new watch. "Recently added" already existed. TMDb similar ids are not stored, and the cast table holds only 7 people, so neither is used yet. ~0.17 s on 746 movies + 146 series.

### 12.4 Install as an app (PWA) — effort: 1 day — ✅ done with `vite-plugin-pwa` (static manifest, offline page, video never cached). Note: the service worker only runs over HTTPS or localhost; LAN devices on plain http get the manifest/home-screen icon but not the offline page.

**What.** Web app manifest + service worker so phones/tablets/TVs can "Add to home screen", open full-screen, with the app icon and an offline "server not reachable" page. Video is never cached.
**How.** `vite-plugin-pwa` (**new dependency**) or a hand-written 40-line service worker — recommend the plugin.

### 12.5 Smaller items (each ≤ half a day) — ✅ done (health panel lives on the Analytics page)

- Trailer button on the detail page (`trailer_url` already exists in the data; only the button + player modal are missing).
- Health page for admins: disk space, missing files, failed jobs, last backup age, worker running.
- Daily watch-time limit for kids profiles (next to the existing rating/genre rules).
- Search: tolerant to typos and Arabic letter variants (ا/أ/إ, ه/ة, ي/ى) — normalise in the search index.

**Not planned:** requests from profiles, in-app notifications, watch together, multiple versions of one movie, live TV/DVR, music/photo libraries, offline downloads to phones, casting.

---

## B. Improvements to existing parts

1. **Lighter streams for weak devices** — an "Auto (data saver)" quality that transcodes to 720p/4 Mbps H.264 with hardware encoding when the GPU supports it (ffmpeg `h264_nvenc`/`h264_qsv`/`h264_amf`), via the existing remux/MSE pipeline. Effort: 2 days. ✅ done — "Data saver" button in the player header (`quality=saver`): ≤720p, 4 Mbps video, 128 kbps stereo audio; NVENC here encodes ~5.5× real time.
2. **Library scan speed** — measure first (timing on the real library); likely wins: skip unchanged files by size+mtime, batch DB writes in transactions. Effort: 1 day. ✅ done — measured: the folder walk took 11.7 s, 9.5 s of it pairing every video with every subtitle; now indexed by folder, 1.7 s with identical results. Unchanged files were already skipped by path (0.15 s), so no other change was needed.
3. **Seek preview generation** — generate preview frames in the background after import instead of on first seek. Effort: 0.5 day. ✅ done (`media:generate-seek-previews`, started after every scan; ~45 s and ~2 MB per movie)

---

## C. Rust

Not now. The heavy work already runs in native programs (ffmpeg, SQLite, nginx), so porting PHP would gain little. Revisit only if a measured hot spot appears (e.g. 12.2's fingerprint matching taking more than a few seconds per season).

---

## D. Skills that fit this plan (checked with manage-skills)

| Area                         | Skills                                                                                          |
| ---------------------------- | ----------------------------------------------------------------------------------------------- |
| Laravel / Inertia / Vue code | laravel-best-practices, inertia-vue-development, wayfinder-development, tailwindcss-development |
| Tests                        | testing-best-practices (project rule), tdd                                                      |
| Jobs (12.2, B.3)             | queue-workers                                                                                   |
| PWA (12.4)                   | progressive-web-app                                                                             |
| Recommendations (12.3)       | recsys-pipeline-architect                                                                       |
| Arabic search / RTL          | i18n-localization                                                                               |
| UI / accessibility checks    | ui-ux-pro-max, ui-review, fixing-accessibility, browser-ui-testing                              |
| Performance (B)              | performance-profiling, webperf                                                                  |
| Planning discipline          | karpathy-guidelines, software-architecture                                                      |

---

## E. Decisions for you

1. Order (recommended: 12.1 → 12.2 → 12.3 → 12.5 → B.3 → B.2 → B.1 → 12.4).
2. PWA: add `vite-plugin-pwa` (new dependency) or hand-written service worker?
