<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Which language a series' (or one season's) episode titles show in, and the resolved
     * per-episode flag the UI reads, so a season never mixes Arabic and English titles.
     */
    public function up(): void
    {
        Schema::table('series', function (Blueprint $table) {
            $table->string('episode_title_language', 8)->default('auto');
        });

        Schema::table('seasons', function (Blueprint $table) {
            // Null follows the series setting.
            $table->string('episode_title_language', 8)->nullable();
        });

        Schema::table('episodes', function (Blueprint $table) {
            $table->boolean('prefers_english_title')->default(false);
        });

        // "auto": a season shows Arabic titles only when every one of its episodes has one.
        DB::table('episodes')
            ->whereIn('season_id', DB::table('episodes')
                ->where(fn ($query) => $query->whereNull('title_ar')->orWhere('title_ar', ''))
                ->select('season_id'))
            ->update(['prefers_english_title' => true]);
    }

    public function down(): void
    {
        Schema::table('episodes', function (Blueprint $table) {
            $table->dropColumn('prefers_english_title');
        });

        Schema::table('seasons', function (Blueprint $table) {
            $table->dropColumn('episode_title_language');
        });

        Schema::table('series', function (Blueprint $table) {
            $table->dropColumn('episode_title_language');
        });
    }
};
