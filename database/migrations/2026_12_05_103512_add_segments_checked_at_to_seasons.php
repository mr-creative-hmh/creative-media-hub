<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * When intro / credits detection last went through the season, so the library-wide run
     * skips seasons it already checked (including those where nothing was found).
     */
    public function up(): void
    {
        Schema::table('seasons', function (Blueprint $table) {
            $table->timestamp('segments_checked_at')->nullable();
        });

        // Seasons that already have detected segments were checked by the per-series runs.
        DB::table('seasons')
            ->whereIn('id', DB::table('episodes')
                ->join('media_segments', 'media_segments.episode_id', '=', 'episodes.id')
                ->select('episodes.season_id'))
            ->update(['segments_checked_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('seasons', function (Blueprint $table) {
            $table->dropColumn('segments_checked_at');
        });
    }
};
