<?php

namespace Tests\Feature;

use App\Mail\ExportGuide;
use App\Models\Conversion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ExportGuideTest extends TestCase
{
    use RefreshDatabase;

    private function subscriber(int $daysAgo, array $subscription = [], array $user = []): User
    {
        $account = User::factory()->create($user);
        $account->subscriptions()->create($subscription + [
            'type' => 'default', 'stripe_id' => 'sub_'.uniqid(), 'stripe_status' => 'trialing',
            'stripe_price' => 'price_low', 'quantity' => 1, 'trial_ends_at' => now()->addDays(5),
        ])->forceFill(['created_at' => now()->subDays($daysAgo)])->save();

        return $account;
    }

    #[Test]
    public function it_goes_once_to_subscribers_who_have_not_converted_anything_after_a_day(): void
    {
        Mail::fake();

        $due = $this->subscriber(2, user: ['name' => 'James Ray']);
        $this->subscriber(0);                                                  // subscribed today
        $this->subscriber(30);                                                 // old account
        $this->subscriber(2, ['stripe_status' => 'past_due']);                 // payment failed
        $this->subscriber(2, ['ends_at' => now()->addDays(3)]);                // cancelled
        $converted = $this->subscriber(2);
        Conversion::factory()->for($converted)->create();

        $this->artisan('emails:export-guide')->assertSuccessful();
        $this->artisan('emails:export-guide')->assertSuccessful();

        Mail::assertSent(ExportGuide::class, 1);
        Mail::assertSent(ExportGuide::class, fn (ExportGuide $mail) => $mail->hasTo($due->email));
        $this->assertNotNull($due->fresh()->export_guide_sent_at);
    }

    #[Test]
    public function a_dry_run_sends_and_marks_nothing(): void
    {
        Mail::fake();
        $due = $this->subscriber(2);

        $this->artisan('emails:export-guide --dry-run')->expectsOutputToContain("Would email user #{$due->id}")->assertSuccessful();

        Mail::assertNothingSent();
        $this->assertNull($due->fresh()->export_guide_sent_at);
    }

    #[Test]
    public function the_email_explains_the_export_and_links_the_guide_and_the_converter(): void
    {
        $mail = new ExportGuide(User::factory()->make(['name' => 'James Ray']));

        $mail->assertSeeInHtml('Hi James,');
        $mail->assertSeeInHtml('PokerIntel');
        $mail->assertSeeInHtml(route('blog.show', ExportGuide::GUIDE_SLUG), false);
        $mail->assertSeeInHtml('Open the converter');
        $mail->assertSeeInText(route('convert.create'));
        $mail->assertDontSeeInHtml('See the plans');
    }
}
