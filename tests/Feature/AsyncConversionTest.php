<?php

namespace Tests\Feature;

use App\Jobs\ProcessConversion;
use App\Models\Conversion;
use App\Models\ConversionFailure;
use App\Models\Plan;
use App\Models\User;
use App\Poker\CoinPokerConverter;
use App\Poker\ConverterOptions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AsyncConversionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        // Every upload counts as "big" unless a test says otherwise.
        config(['pokerhandsconverter.async_threshold_kb' => 0]);
    }

    private function subscriber(?string $stakesCap = null, string $slug = 'plan-a', float $price = 1.99): User
    {
        $plan = Plan::factory()->create(['slug' => $slug, 'price' => $price, 'stripe_price_id' => 'price_'.$slug, 'stakes_cap' => $stakesCap]);
        $user = User::factory()->create(['email_verified_at' => now()]);
        $subscription = $user->subscriptions()->create([
            'type' => 'default', 'stripe_id' => 'sub_'.uniqid(), 'stripe_status' => 'active',
            'stripe_price' => $plan->stripe_price_id, 'quantity' => 1,
        ]);
        $subscription->items()->create(['stripe_id' => 'si_'.uniqid(), 'stripe_product' => 'prod', 'stripe_price' => $plan->stripe_price_id, 'quantity' => 1]);

        return $user;
    }

    private function nl50(): string
    {
        return (string) file_get_contents(base_path('samples/coinpoker-nl50-example.txt'));
    }

    private function upload(string $contents = '', string $name = 'big.txt'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $contents ?: $this->nl50());
    }

    #[Test]
    public function a_small_file_is_still_converted_straight_away(): void
    {
        config(['pokerhandsconverter.async_threshold_kb' => 5120]);
        Queue::fake();
        $user = $this->subscriber();

        $this->actingAs($user)->post('/convert', ['file' => $this->upload()]);

        Queue::assertNothingPushed();
        $conversion = $user->conversions()->first();
        $this->assertSame('done', $conversion->status);
        $this->assertSame(4, $conversion->hand_count);
    }

    #[Test]
    public function a_big_file_is_queued_and_the_user_lands_on_the_progress_page(): void
    {
        Queue::fake();
        $user = $this->subscriber();

        $response = $this->actingAs($user)->post('/convert', ['file' => $this->upload()]);

        Queue::assertPushed(ProcessConversion::class);
        $conversion = $user->conversions()->first();
        $this->assertSame('processing', $conversion->status);
        $this->assertSame(0, $conversion->progress);
        $this->assertTrue(Storage::disk('local')->exists($conversion->source_path));
        $response->assertRedirect(route('conversions.show', $conversion));

        $this->actingAs($user)->get(route('conversions.show', $conversion))
            ->assertOk()
            ->assertSee('data-conversion-pending', false)
            ->assertDontSee('Download');
        $this->actingAs($user)->getJson(route('conversions.status', $conversion))
            ->assertOk()->assertExactJson(['status' => 'processing', 'progress' => 0]);
    }

    #[Test]
    public function the_upload_form_gets_the_redirect_as_json_so_it_can_draw_a_progress_bar(): void
    {
        Queue::fake();
        $user = $this->subscriber();

        $response = $this->actingAs($user)->postJson('/convert', ['file' => $this->upload()]);

        $conversion = $user->conversions()->first();
        $response->assertOk()->assertExactJson(['redirect' => route('conversions.show', $conversion)]);
    }

    #[Test]
    public function the_job_converts_the_file_to_the_same_text_as_the_whole_file_converter(): void
    {
        $user = $this->subscriber();

        $this->actingAs($user)->post('/convert', ['file' => $this->upload()]); // sync queue in tests: the job has run

        $conversion = $user->conversions()->first();
        $expected = (new CoinPokerConverter(ConverterOptions::fromConfig()))->convert($this->nl50());

        $this->assertSame('done', $conversion->status);
        $this->assertSame(100, $conversion->progress);
        $this->assertSame($expected->handCount, $conversion->hand_count);
        $this->assertSame($expected->output, Storage::disk('local')->get($conversion->output_path));
        $this->assertNull($conversion->source_path);
        $this->assertSame([], Storage::disk('local')->files('uploads/'.$user->id), 'the upload is deleted once converted');

        $this->actingAs($user)->get(route('conversions.show', $conversion))
            ->assertOk()->assertSee('Download')->assertDontSee('data-conversion-pending', false);
    }

    #[Test]
    public function a_file_above_the_package_stakes_fails_with_an_upgrade_offer(): void
    {
        Plan::factory()->create(['name' => 'All Stakes', 'slug' => 'all', 'price' => 19.99, 'stripe_price_id' => 'price_all', 'stakes_cap' => null]);
        $user = $this->subscriber('NL2', 'low', 1.99);

        $this->actingAs($user)->post('/convert', ['file' => $this->upload()]);

        $conversion = $user->conversions()->first();
        $this->assertSame('failed', $conversion->status);
        $this->assertSame('stakes_cap', $conversion->error_reason);
        $this->assertNull($conversion->source_path);
        $this->assertSame([], Storage::disk('local')->allFiles(), 'neither the upload nor a half-written output is kept');
        $this->assertSame(1, ConversionFailure::where('reason', 'stakes_cap')->where('user_id', $user->id)->count());

        $this->actingAs($user)->get(route('conversions.show', $conversion))
            ->assertOk()->assertSee('data-upgrade-offer', false)->assertSee('Upgrade to All Stakes');
    }

    #[Test]
    public function a_failed_conversion_shows_the_reason_and_can_be_dismissed(): void
    {
        $user = $this->subscriber();
        $conversion = $user->conversions()->create([
            'original_filename' => 'x.txt', 'output_path' => '', 'status' => 'failed', 'progress' => 40,
            'error_reason' => 'no_hands', 'error_message' => 'No hands could be parsed from that file.',
        ]);

        $this->actingAs($user)->get(route('conversions.show', $conversion))
            ->assertOk()->assertSee('data-conversion-failed', false)->assertSee('No hands could be parsed');

        $this->actingAs($user)->delete(route('conversions.destroy', $conversion))->assertRedirect();
        $this->assertSame(0, $user->conversions()->count());
    }

    #[Test]
    public function a_missing_upload_fails_instead_of_hanging(): void
    {
        $user = $this->subscriber();
        $conversion = $user->conversions()->create([
            'original_filename' => 'gone.txt', 'output_path' => '', 'status' => 'processing', 'progress' => 0,
            'source_path' => 'uploads/'.$user->id.'/gone.txt',
        ]);

        (new ProcessConversion($conversion->id))->handle();

        $this->assertSame('failed', $conversion->fresh()->status);
    }

    #[Test]
    public function a_job_that_dies_marks_the_conversion_failed(): void
    {
        $user = $this->subscriber();
        $conversion = $user->conversions()->create([
            'original_filename' => 'x.txt', 'output_path' => '', 'status' => 'processing', 'progress' => 10,
        ]);

        (new ProcessConversion($conversion->id))->failed(new \RuntimeException('worker killed'));

        $this->assertSame('failed', $conversion->fresh()->status);
    }

    #[Test]
    public function a_job_delivered_twice_converts_only_once(): void
    {
        $user = $this->subscriber();
        $this->actingAs($user)->post('/convert', ['file' => $this->upload()]);
        $conversion = $user->conversions()->first();
        $path = $conversion->output_path;

        (new ProcessConversion($conversion->id))->handle();

        $this->assertSame($path, $conversion->fresh()->output_path);
    }

    #[Test]
    public function a_big_file_that_is_not_a_hand_history_is_turned_down_before_queueing(): void
    {
        Queue::fake();
        $user = $this->subscriber();

        $this->actingAs($user)->post('/convert', ['file' => $this->upload("this is just some text\nnothing here\n", 'notes.txt')])
            ->assertSessionHasErrors('file');

        Queue::assertNothingPushed();
        $this->assertSame(0, $user->conversions()->count());
    }

    #[Test]
    public function only_the_owner_or_an_admin_can_follow_a_conversion(): void
    {
        Queue::fake();
        $owner = $this->subscriber();
        $this->actingAs($owner)->post('/convert', ['file' => $this->upload()]);
        $conversion = $owner->conversions()->first();
        $stranger = $this->subscriber(null, 'plan-b');

        $this->actingAs($stranger)->getJson(route('conversions.status', $conversion))->assertForbidden();
        $this->actingAs($stranger)->get(route('conversions.show', $conversion))->assertForbidden();
    }

    #[Test]
    public function the_dashboard_counts_only_finished_conversions_and_shows_the_running_one(): void
    {
        Queue::fake();
        $user = $this->subscriber();
        $this->actingAs($user)->post('/convert', ['file' => $this->upload('', 'running.txt')]);
        $user->conversions()->create(['original_filename' => 'bad.txt', 'output_path' => '', 'status' => 'failed', 'hand_count' => 0, 'error_message' => 'x']);
        Conversion::factory()->create(['user_id' => $user->id, 'hand_count' => 7]);

        $this->actingAs($user)->get('/dashboard')
            ->assertOk()->assertSee('running.txt')->assertSee('Converting…')->assertDontSee('bad.txt');
        $this->assertSame(1, $user->conversions()->done()->count());
    }

    #[Test]
    public function deleting_a_conversion_removes_a_leftover_upload(): void
    {
        Queue::fake();
        $user = $this->subscriber();
        $this->actingAs($user)->post('/convert', ['file' => $this->upload()]);
        $conversion = $user->conversions()->first();
        $this->assertNotEmpty(Storage::disk('local')->allFiles());

        $conversion->delete();

        $this->assertSame([], Storage::disk('local')->allFiles());
    }
}
