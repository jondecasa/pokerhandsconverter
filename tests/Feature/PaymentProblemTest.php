<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PaymentProblemTest extends TestCase
{
    use RefreshDatabase;

    private Plan $plan;

    private Plan $other;

    protected function setUp(): void
    {
        parent::setUp();

        config(['cashier.secret' => null]);
        $this->plan = Plan::factory()->create(['name' => 'All Stakes Monthly', 'slug' => 'all', 'price' => 19.99, 'stripe_price_id' => 'price_all']);
        $this->other = Plan::factory()->create(['name' => 'Low Stakes Monthly', 'slug' => 'low', 'price' => 1.99, 'stripe_price_id' => 'price_low']);
    }

    private function customer(string $status): User
    {
        $user = User::factory()->create(['stripe_id' => 'cus_'.uniqid()]);
        $user->subscriptions()->create([
            'type' => config('pokerhandsconverter.subscription_name', 'default'),
            'stripe_id' => 'sub_'.uniqid(), 'stripe_status' => $status, 'stripe_price' => 'price_all', 'quantity' => 1,
        ]);

        return $user;
    }

    #[Test]
    public function a_customer_whose_payment_failed_sees_how_to_fix_it_on_every_page(): void
    {
        $user = $this->customer('past_due');

        $this->actingAs($user)->get('/dashboard')
            ->assertOk()
            ->assertSee('data-payment-problem', false)
            ->assertSee("Your last payment for All Stakes Monthly didn't go through.", false)
            ->assertSee(route('billing.pay'), false)
            ->assertSee(route('billing'), false);

        $this->actingAs($user)->get('/profile')->assertSee('Pay now')->assertDontSee('See plans');
    }

    #[Test]
    public function the_notice_is_not_shown_for_a_healthy_subscription(): void
    {
        $this->actingAs($this->customer('active'))->get('/dashboard')->assertOk()->assertDontSee('data-payment-problem', false);
        $this->actingAs(User::factory()->create())->get('/dashboard')->assertOk()->assertDontSee('data-payment-problem', false);
    }

    #[Test]
    public function unpaid_and_incomplete_subscriptions_count_too(): void
    {
        $this->assertNotNull($this->customer('unpaid')->subscriptionWithPaymentProblem());
        $this->assertNotNull($this->customer('incomplete')->subscriptionWithPaymentProblem());
        $this->assertNull($this->customer('canceled')->subscriptionWithPaymentProblem());
    }

    #[Test]
    public function a_second_package_cannot_be_bought_while_an_invoice_is_unpaid(): void
    {
        $user = $this->customer('past_due');

        $this->actingAs($user)->post(route('subscription.checkout', $this->other))
            ->assertRedirect(route('subscription.plans'))
            ->assertSessionHas('status', fn (string $status) => str_contains($status, 'Pay the pending invoice'));

        $this->assertSame(1, $user->subscriptions()->count());
    }

    #[Test]
    public function not_even_a_free_package(): void
    {
        $free = Plan::factory()->create(['name' => 'Free', 'slug' => 'free', 'price' => 0, 'stripe_price_id' => null]);
        $user = $this->customer('past_due');

        $this->actingAs($user)->get(route('subscription.checkout', $free))->assertRedirect(route('subscription.plans'));

        $this->assertSame(1, $user->subscriptions()->count());
    }

    #[Test]
    public function the_pricing_page_points_to_the_pending_invoice_instead_of_selling_another_package(): void
    {
        $this->actingAs($this->customer('past_due'))->get(route('subscription.plans'))
            ->assertOk()
            ->assertSee('there is no need to subscribe again')
            ->assertSee('Pay your pending invoice first')
            ->assertDontSee(route('subscription.checkout', $this->other), false);
    }

    #[Test]
    public function the_converter_explains_why_it_is_locked(): void
    {
        $this->actingAs($this->customer('past_due'))->get(route('convert.create'))
            ->assertRedirect(route('subscription.plans'))
            ->assertSessionHas('status', 'Your last payment did not go through. Pay the pending invoice to use the converter again.');
    }

    #[Test]
    public function cancelling_after_a_failed_payment_does_not_unlock_the_converter_until_the_period_ends(): void
    {
        $user = $this->customer('past_due');
        $user->subscriptions()->first()->update(['ends_at' => now()->addWeeks(3)]);
        $user->refresh();

        $this->assertFalse($user->subscribed());
        $this->actingAs($user)->get(route('convert.create'))
            ->assertRedirect(route('subscription.plans'))
            ->assertSessionHas('status', 'Your last payment did not go through. Pay the pending invoice to use the converter again.');
        $this->actingAs($user)->get('/profile')->assertSee('Pay now')->assertDontSee('access ends');

        $admin = User::factory()->create(['email_verified_at' => now(), 'is_admin' => true]);
        $this->actingAs($admin)->get('/admin/subscribers?status=payment_failed')->assertSee($user->email);
        $this->actingAs($admin)->get('/admin/subscribers?status=canceling')->assertDontSee($user->email);
    }

    #[Test]
    public function a_paid_up_customer_who_cancels_keeps_access_until_the_period_ends(): void
    {
        $user = $this->customer('active');
        $user->subscriptions()->first()->update(['ends_at' => now()->addWeeks(3)]);

        $this->assertTrue($user->refresh()->subscribed());
        $this->assertTrue($user->subscribed('default', 'price_all'));
        $this->assertFalse($user->subscribed('default', 'price_low'));
        $this->actingAs($user)->get(route('convert.create'))->assertOk();
    }

    #[Test]
    public function pay_now_falls_back_to_the_billing_portal_when_the_invoice_cannot_be_fetched(): void
    {
        $this->actingAs($this->customer('past_due'))->get(route('billing.pay'))->assertRedirect(route('billing'));
        $this->actingAs($this->customer('active'))->get(route('billing.pay'))->assertRedirect(route('dashboard'));
    }
}
