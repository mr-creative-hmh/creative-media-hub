<?php

use App\Support\SearchText;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach (['media_items', 'series'] as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->text('search_text')->nullable();
            });

            DB::table($table)
                ->select(['id', 'title', 'original_title', 'title_ar'])
                ->orderBy('id')
                ->chunkById(500, function ($rows) use ($table): void {
                    foreach ($rows as $row) {
                        DB::table($table)->where('id', $row->id)->update([
                            'search_text' => SearchText::forIndex($row->title, $row->original_title, $row->title_ar),
                        ]);
                    }
                });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (['media_items', 'series'] as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->dropColumn('search_text');
            });
        }
    }
};
