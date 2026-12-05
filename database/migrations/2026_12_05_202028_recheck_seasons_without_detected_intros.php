<?php

use App\Services\Media\IntroCreditsDetectionService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Intros longer than three minutes used to be rejected, so series with long title songs got
     * none. Check those seasons again with the longer limit.
     */
    public function up(): void
    {
        app(IntroCreditsDetectionService::class)->requeueSeasonsWithoutIntros();
    }

    /**
     * Nothing to undo: the seasons are simply checked again.
     */
    public function down(): void {}
};
