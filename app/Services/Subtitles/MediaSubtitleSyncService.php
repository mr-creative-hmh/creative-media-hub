<?php

namespace App\Services\Subtitles;

use App\Models\Episode;
use App\Models\MediaItem;
use App\Models\Subtitle;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;

/**
 * Keeps a movie's / episode's subtitle records in step with what is actually on disk
 * (embedded tracks inside the video and sidecar files next to it) and lists them for the player.
 */
class MediaSubtitleSyncService
{
    protected SubtitleLanguageDetectorService $languageDetector;

    public function __construct(
        protected EmbeddedSubtitleDetectorService $detector,
        ?SubtitleLanguageDetectorService $languageDetector = null
    ) {
        $this->languageDetector = $languageDetector ?? app(SubtitleLanguageDetectorService::class);
    }

    /**
     * Sync embedded + sidecar subtitles, then return them Arabic first, English second, others last.
     *
     * @return Collection<int, Subtitle>
     */
    public function subtitlesFor(MediaItem|Episode $model): Collection
    {
        $videoExists = $model->file_path && File::exists($model->file_path);
        if ($videoExists) {
            $this->syncEmbeddedSubtitles($model);
        }

        $this->syncDiskSubtitles($model);
        $normalizedModelVideo = $videoExists ? str_replace('\\', '/', (string) $model->file_path) : '';

        return Subtitle::where('subtitlable_id', $model->id)
            ->where('subtitlable_type', get_class($model))
            ->get()
            ->map(function (Subtitle $sub) use ($normalizedModelVideo): Subtitle {
                $pathLower = strtolower((string) $sub->file_path);
                $sourceType = $sub->is_embedded
                    ? 'embedded'
                    : (str_contains($pathLower, '.ai_ar.') || str_contains($pathLower, 'ai_translated') ? 'ai_translated' : 'external');
                $sub->setAttribute('source_type', $sourceType);

                $isBitmap = $sub->is_embedded && EmbeddedSubtitleDetectorService::isBitmapCodec((string) $sub->format);
                $sub->setAttribute('is_bitmap', $isBitmap);

                if ($sub->is_embedded) {
                    $isCached = false;
                    if (! $isBitmap && preg_match('/^embedded:(\d+):(.*)$/i', (string) $sub->file_path, $m)) {
                        $streamIdx = (int) $m[1];
                        $trackVideo = $m[2] !== '' ? $m[2] : $normalizedModelVideo;
                        if ($trackVideo !== '' && File::exists($trackVideo)) {
                            $isCached = $this->detector->hasValidCachedWebVtt($trackVideo, $streamIdx);
                        }
                    }
                    $sub->setAttribute('is_cached', $isCached);
                } else {
                    $sub->setAttribute('is_cached', true);
                }

                return $sub;
            })
            ->sort(function (Subtitle $a, Subtitle $b): int {
                $cmp = $this->languageRank($a) <=> $this->languageRank($b);
                if ($cmp !== 0) {
                    return $cmp;
                }

                // Avoid picking image-based PGS/DVD tracks ahead of text tracks for the same language.
                $bmpCmp = ((int) (bool) $a->getAttribute('is_bitmap')) <=> ((int) (bool) $b->getAttribute('is_bitmap'));
                if ($bmpCmp !== 0) {
                    return $bmpCmp;
                }

                // Prefer external/downloaded tracks first within the same language, then default tracks
                $embCmp = ((int) $a->is_embedded) <=> ((int) $b->is_embedded);
                if ($embCmp !== 0) {
                    return $embCmp;
                }

                return ((int) $b->is_default) <=> ((int) $a->is_default);
            })
            ->values();
    }

    /**
     * Re-point embedded tracks at the current video path and detect them once if none are recorded.
     */
    protected function syncEmbeddedSubtitles(MediaItem|Episode $model): void
    {
        $normPath = str_replace('\\', '/', $model->file_path);

        // Re-align any existing embedded subtitles pointing to stale video paths
        $staleEmbedded = Subtitle::where('subtitlable_id', $model->id)
            ->where('subtitlable_type', get_class($model))
            ->where('is_embedded', true)
            ->where('file_path', 'NOT LIKE', "%:{$normPath}")
            ->get();

        foreach ($staleEmbedded as $staleSub) {
            if (preg_match('/^embedded:(\d+):/i', $staleSub->file_path, $m)) {
                $staleSub->update(['file_path' => "embedded:{$m[1]}:{$normPath}"]);
            }
        }

        $existingEmbedded = Subtitle::where('subtitlable_id', $model->id)
            ->where('subtitlable_type', get_class($model))
            ->where('is_embedded', true)
            ->get();

        $needsReprobe = $existingEmbedded->isEmpty() || $existingEmbedded->contains(function (Subtitle $sub): bool {
            $lang = (string) $sub->language;
            $name = (string) $sub->language_name;

            return $lang === 'und'
                || strlen($lang) > 2
                || str_contains($name, 'Undetermined');
        });

        if (! $needsReprobe) {
            return;
        }

        $detectedTracks = $this->detector->detectEmbeddedSubtitles($model->file_path);
        if ($existingEmbedded->isNotEmpty() && empty($detectedTracks)) {
            return;
        }

        $activePaths = [];
        foreach ($detectedTracks as $track) {
            $streamIdx = $track['stream_index'] ?? 0;
            $fileKey = "embedded:{$streamIdx}:{$normPath}";
            $activePaths[] = $fileKey;

            Subtitle::updateOrCreate(
                [
                    'subtitlable_id' => $model->id,
                    'subtitlable_type' => get_class($model),
                    'file_path' => $fileKey,
                ],
                [
                    'language' => $track['language'] ?? 'und',
                    'language_name' => $track['language_name'] ?? 'Embedded Track',
                    'format' => $track['codec'] ?? $track['format'] ?? 'srt',
                    'is_embedded' => true,
                    'is_default' => $track['is_default'] ?? false,
                ]
            );
        }

        if ($existingEmbedded->isNotEmpty() && ! empty($activePaths)) {
            Subtitle::where('subtitlable_id', $model->id)
                ->where('subtitlable_type', get_class($model))
                ->where('is_embedded', true)
                ->whereNotIn('file_path', $activePaths)
                ->delete();
        }
    }

    /**
     * Drop or repair records whose files vanished and register sidecar subtitle files found next to the video.
     */
    protected function syncDiskSubtitles(MediaItem|Episode $model): void
    {
        if (! $model->file_path) {
            return;
        }

        $videoDir = dirname($model->file_path);
        $videoBase = pathinfo($model->file_path, PATHINFO_FILENAME);

        // 1. Clean up or fix any DB records pointing to nonexistent files
        $existingExternal = Subtitle::where('subtitlable_id', $model->id)
            ->where('subtitlable_type', get_class($model))
            ->where('is_embedded', false)
            ->get();

        $survivingByPath = [];
        foreach ($existingExternal as $sub) {
            if ($sub->file_path && ! File::exists($sub->file_path)) {
                $subName = basename($sub->file_path);
                $cleanedName = preg_replace('/\.2\./', '.', $subName);
                $altPath = "{$videoDir}/{$cleanedName}";

                if (File::exists($altPath)) {
                    $sub->update(['file_path' => str_replace('\\', '/', $altPath)]);
                    $survivingByPath[strtolower(str_replace('\\', '/', $altPath))] = $sub;
                } else {
                    $langPath = "{$videoDir}/{$videoBase}.{$sub->language}.srt";
                    if (File::exists($langPath)) {
                        $sub->update(['file_path' => str_replace('\\', '/', $langPath)]);
                        $survivingByPath[strtolower(str_replace('\\', '/', $langPath))] = $sub;
                    } else {
                        $sub->delete();
                    }
                }
            } elseif ($sub->file_path) {
                $survivingByPath[strtolower(str_replace('\\', '/', $sub->file_path))] = $sub;
            }
        }

        // 2. Discover adjacent subtitle files on disk matching video basename
        $searchDirs = [$videoDir];
        if (File::isDirectory("{$videoDir}/Subs")) {
            $searchDirs[] = "{$videoDir}/Subs";
        }
        if (File::isDirectory("{$videoDir}/Subtitles")) {
            $searchDirs[] = "{$videoDir}/Subtitles";
        }

        $subExtensions = ['srt', 'vtt', 'sub', 'ass', 'ssa'];
        foreach ($searchDirs as $dir) {
            try {
                foreach (File::files($dir) as $file) {
                    $ext = strtolower($file->getExtension());
                    if (! in_array($ext, $subExtensions, true)) {
                        continue;
                    }

                    $fn = $file->getFilename();
                    if (! $this->subtitleMatchesVideo($fn, $videoBase)) {
                        continue;
                    }

                    $realPath = str_replace('\\', '/', $file->getRealPath() ?: $file->getPathname());
                    $existingSub = $survivingByPath[strtolower($realPath)] ?? null;

                    // Never clobber an already valid detected/user-assigned language on playback sync.
                    if ($existingSub && ! empty($existingSub->language) && $existingSub->language !== 'und' && strlen($existingSub->language) === 2) {
                        continue;
                    }

                    $langCode = SubtitleLanguageRegistry::extractFromSubtitleFilename($fn);
                    if ($langCode === 'und') {
                        $detected = $this->languageDetector->detectLanguage($realPath, $fn);
                        $langCode = $detected['language'];
                    }

                    $langCode = SubtitleLanguageRegistry::normalize($langCode);
                    $langName = $langCode === 'und' ? 'Track' : SubtitleLanguageRegistry::nameEn($langCode);

                    Subtitle::updateOrCreate(
                        [
                            'subtitlable_id' => $model->id,
                            'subtitlable_type' => get_class($model),
                            'file_path' => $realPath,
                        ],
                        [
                            'language' => $langCode,
                            'language_name' => $langName,
                            'format' => $ext,
                            'is_embedded' => false,
                            'is_default' => ($langCode === 'ar'),
                        ]
                    );
                }
            } catch (\Throwable $e) {
            }
        }
    }

    /**
     * A sidecar belongs to the video when it shares its basename or the same SxxEyy code.
     */
    protected function subtitleMatchesVideo(string $subtitleFilename, string $videoBase): bool
    {
        if (str_starts_with(strtolower($subtitleFilename), strtolower($videoBase))) {
            return true;
        }

        return preg_match('/[sS](\d{1,2})[eE](\d{1,2})/i', $subtitleFilename, $subEp) === 1
            && preg_match('/[sS](\d{1,2})[eE](\d{1,2})/i', $videoBase, $vidEp) === 1
            && (int) $subEp[1] === (int) $vidEp[1]
            && (int) $subEp[2] === (int) $vidEp[2];
    }

    protected function languageRank(Subtitle $sub): int
    {
        $code = strtolower(trim((string) $sub->language));
        $name = strtolower(trim((string) $sub->language_name));
        if (in_array($code, ['ar', 'ara', 'arabic'], true) || str_contains($name, 'arab') || str_contains($name, 'عرب')) {
            return 0;
        }
        if (in_array($code, ['en', 'eng', 'english'], true) || str_contains($name, 'eng')) {
            return 1;
        }

        return 2;
    }
}
