<?php

use App\Services\Metadata\EpisodeTitleLanguageService;
use Illuminate\Database\Migrations\Migration;

/**
 * Data repair: an earlier enrichment pass copied each season premiere's Arabic title onto every
 * episode of the season. Those copies are cleared so the seasons fall back to English titles.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(EpisodeTitleLanguageService::class)->clearCopiedArabicTitles();
    }

    public function down(): void
    {
        // The copied titles were wrong; there is nothing to restore.
    }
};
