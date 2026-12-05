<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The organizer's browser-driven flow: dry-run a download folder, then move the planned files in
 * batches, with pause and cancel honoured between batches.
 */
class OrganizerExecutionFlowTest extends TestCase
{
    use RefreshDatabase;

    private string $sandbox;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();

        $this->sandbox = str_replace('\\', '/', sys_get_temp_dir().'/cmh_organizer_flow_'.uniqid());
        File::makeDirectory($this->sandbox.'/downloads/Gladiator.2000.1080p.BluRay', 0755, true);
        File::makeDirectory($this->sandbox.'/library', 0755, true);
        File::put($this->sandbox.'/downloads/Gladiator.2000.1080p.BluRay/Gladiator.2000.1080p.BluRay.x264.mkv', str_repeat('v', 2048));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->sandbox);

        parent::tearDown();
    }

    public function test_a_dry_run_plan_is_moved_into_the_library_in_batches(): void
    {
        $plan = $this->planDownloads();

        $this->postJson(route('api.organizer.execute-init'), ['plan' => $plan, 'mode' => 'move'])
            ->assertOk()
            ->assertJsonPath('status.total_items', 1);

        $batch = $this->postJson(route('api.organizer.execute-batch'), ['batch_size' => 5])->assertOk();
        while ($batch->json('has_more')) {
            $batch = $this->postJson(route('api.organizer.execute-batch'), ['batch_size' => 5])->assertOk();
        }

        $this->getJson(route('api.organizer.execute-status'))
            ->assertOk()
            ->assertJsonPath('is_completed', true)
            ->assertJsonPath('successful_count', 1)
            ->assertJsonPath('failed_count', 0);

        $destination = $plan[0]['destination_path'];
        $this->assertStringStartsWith($this->sandbox.'/library/', $destination);
        $this->assertFileExists($destination);
        $this->assertFileDoesNotExist($plan[0]['source_path']);
    }

    public function test_a_paused_run_moves_nothing_until_resumed(): void
    {
        $plan = $this->planDownloads();
        $this->postJson(route('api.organizer.execute-init'), ['plan' => $plan, 'mode' => 'move'])->assertOk();

        $this->postJson(route('api.organizer.execute-pause'))->assertOk();
        $this->postJson(route('api.organizer.execute-batch'))->assertOk()->assertJsonPath('has_more', true);
        $this->assertFileExists($plan[0]['source_path']);

        $this->postJson(route('api.organizer.execute-resume'))->assertOk();
        $this->postJson(route('api.organizer.execute-batch'))->assertOk();
        $this->assertFileExists($plan[0]['destination_path']);
    }

    public function test_a_cancelled_run_leaves_the_remaining_files_in_place(): void
    {
        $plan = $this->planDownloads();
        $this->postJson(route('api.organizer.execute-init'), ['plan' => $plan, 'mode' => 'move'])->assertOk();

        $this->postJson(route('api.organizer.execute-cancel'))->assertOk();
        $this->postJson(route('api.organizer.execute-batch'))->assertOk()->assertJsonPath('has_more', false);

        $this->assertFileExists($plan[0]['source_path']);
        $this->assertFileDoesNotExist($plan[0]['destination_path']);
    }

    public function test_execution_requires_a_plan_and_a_known_mode(): void
    {
        $this->postJson(route('api.organizer.execute-init'), ['plan' => [], 'mode' => 'delete'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['plan', 'mode']);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function planDownloads(): array
    {
        $files = $this->postJson(route('api.organizer.scan'), ['source_path' => $this->sandbox.'/downloads'])
            ->assertOk()
            ->assertJsonPath('count', 1)
            ->json('files');

        $plan = $this->postJson(route('api.organizer.dry-run'), [
            'files' => $files,
            'target_root' => $this->sandbox.'/library',
            'fetch_episode_titles' => false,
        ])->assertOk()->assertJsonPath('ready_count', 1)->json('plan');

        return array_map(fn (array $item): array => $item + ['selected' => true], $plan);
    }
}
