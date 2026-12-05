<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Every migration must roll back cleanly (SQLite refuses to drop indexed columns).
 */
class MigrationRollbackTest extends TestCase
{
    public function test_all_migrations_roll_back_and_re_run(): void
    {
        $this->artisan('migrate')->assertSuccessful();
        $this->artisan('migrate:reset')->assertSuccessful();

        $this->assertFalse(Schema::hasTable('user_favorites'));

        $this->artisan('migrate')->assertSuccessful();
        $this->assertTrue(Schema::hasColumn('media_items', 'content_rating'));
    }
}
