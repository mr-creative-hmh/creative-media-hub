<?php

namespace App\Http\Controllers;

use App\Models\Episode;
use App\Models\MediaSegment;
use App\Models\Series;
use App\Services\Media\SegmentDetectionProgress;
use App\Services\System\SystemHealthService;
use App\Support\BackgroundArtisan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MediaSegmentController extends Controller
{
    /**
     * Start intro / credits detection for every season of a series in the background.
     */
    public function detect(Series $series, BackgroundArtisan $background): JsonResponse
    {
        $started = $background->run('media:detect-segments', ['--series' => $series->id]);

        return response()->json(['started' => $started], $started ? 202 : 500);
    }

    /**
     * Start intro / credits detection for every season not checked yet, in the background.
     */
    public function detectAll(BackgroundArtisan $background, SegmentDetectionProgress $progress): JsonResponse
    {
        // A run that died still holds the lock; clear it so this start is not ignored.
        if ($progress->status()['state'] === 'stalled') {
            $progress->clearStalled();
        }

        $started = $background->run('media:detect-segments', ['--all' => true]);

        return response()->json(['started' => $started], $started ? 202 : 500);
    }

    /**
     * Ask the library-wide run to stop after the episode it is on; the next run carries on from there.
     */
    public function stopAll(SegmentDetectionProgress $progress): JsonResponse
    {
        $progress->requestStop();

        return response()->json(['stopping' => true]);
    }

    /**
     * What the library-wide run is doing, for the health panel to poll while it runs.
     */
    public function status(SystemHealthService $health): JsonResponse
    {
        return response()->json($health->introDetection());
    }

    /**
     * Set an episode's intro or credits by hand; detection never overwrites it.
     */
    public function update(Request $request, Episode $episode, string $type): JsonResponse
    {
        $validated = validator(
            [...$request->all(), 'type' => $type],
            [
                'type' => ['required', Rule::in([MediaSegment::TYPE_INTRO, MediaSegment::TYPE_CREDITS])],
                'start_seconds' => ['required', 'numeric', 'min:0'],
                'end_seconds' => ['required', 'numeric', 'gt:start_seconds'],
            ],
        )->validate();

        $segment = MediaSegment::updateOrCreate(
            ['episode_id' => $episode->id, 'type' => $type],
            [
                'start_seconds' => (float) $validated['start_seconds'],
                'end_seconds' => (float) $validated['end_seconds'],
                'confidence' => 1,
                'source' => MediaSegment::SOURCE_MANUAL,
            ],
        );

        return response()->json(['segment' => $segment]);
    }

    public function destroy(Episode $episode, string $type): JsonResponse
    {
        $episode->segments()->where('type', $type)->delete();

        return response()->json(['deleted' => true]);
    }
}
