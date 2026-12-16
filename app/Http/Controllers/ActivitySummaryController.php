<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\DownloadItem;
use App\Services\Organizer\PhysicalOrganizerService;
use App\Services\Scanner\VirtualLibraryScannerService;
use App\Services\System\SystemHealthService;
use Illuminate\Http\JsonResponse;

/**
 * Returns active background job statuses (scanner, organizer, downloader, and segment detection)
 * in a single consolidated payload on admin boot instead of 4 separate polling requests.
 */
class ActivitySummaryController extends Controller
{
    public function __invoke(
        VirtualLibraryScannerService $scanner,
        PhysicalOrganizerService $organizer,
        SystemHealthService $health,
    ): JsonResponse {
        return response()->json([
            'scanner' => $scanner->getScanStatus(),
            'organizer' => $organizer->getExecutionStatus(),
            'downloads' => DownloadItem::orderByDesc('created_at')->get(),
            'segments' => $health->introDetection(),
        ]);
    }
}
