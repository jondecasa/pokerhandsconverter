<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Stripe\Exception\CardException;
use Stripe\StripeClient;
use Stripe\Subscription as StripeSubscription;
use Tests\TestCase;

class UpgradeTest extends TestCase
{
    use RefreshDatabase;

    private Plan $low;

    private Plan $all;

    /** What the app asked Stripe to change, one entry per call. */
    private \ArrayObject $calls;

    protected function setUp(): void
    {
        parent::setUp();

        config(['cashier.secret' => null]);
        $this->low = Plan::factory()->create(['name' => 'Low Stakes', 'slug' => 'low', 'price' => 1.99, 'stripe_price_id' => 'price_low', 'stakes_cap' => 'NL10']);
        $this->all = Plan::factory()->create(['name' => 'All Stakes', 'slug' => 'all', 'price' => 19.99, 'stripe_price_id' => 'price_all', 'stakes_cap' => null]);
        $this->calls = new \ArrayObject;
    }

    private function subscriber(Plan $plan, array $attributes = []): User
    {
        $user = User::factory()->create(['email_verified_at' => now(), 'stripe_id' => 'cus_'.uniqid()]);
        $subscription = $user->subscriptions()->create($attributes + [
            'type' => 'default', 'stripe_id' => 'sub_'.uniqid(), 'stripe_status' => 'active',
            'stripe_price' => $plan->stripe_price_id, 'quantity' => 1,
        ]);
        $subscription->items()->create(['stripe_id' => 'si_'.uniqid(), 'stripe_product' => 'prod', 'stripe_price' => $plan->stripe_price_id, 'quantity' => 1]);

        return $user;
    }

    /** Stripe stand-in: records the update and answers with the new price, or declines the card. */
    private function fakeStripe(bool $decline = false, string $status = 'active'): void
    {
        $service = new class($this->calls, $decline, $status)
        {
            public function __construct(private \ArrayObject $calls, private bool $decline, private string $status) {}

            /** Cashier reads the current items before swapping them. */
            public function retrieve(string $id, array $params = []): StripeSubscription
            {
                return StripeSubscription::constructFrom(['id' => $id, 'status' => $this->status, 'items' => ['object' => 'list', 'data' => [
                    ['id' => 'si_old', 'quantity' => 1, 'price' => ['id' => 'price_low', 'product' => 'prod', 'recurring' => ['usage_type' => 'licensed']]],
                ]]]);
            }

            public function update(string $id, array $params): StripeSubscription
            {
                $this->calls->append($params);

                if ($this->decline) {
                    throw CardException::factory('Your card was declined.', 402);
                }

                return StripeSubscription::constructFrom(['id' => $id, 'status' => $this->status, 'items' => ['object' => 'list', 'data' => [
                    ['id' => 'si_old', 'quantity' => 1, 'price' => ['id' => $params['items'][0]['price'], 'product' => 'prod', 'recurring' => ['usage_type' => 'licensed']]],
                ]]]);
            }
        };

        $this->app->bind(StripeClient::class, fn () => new class($service) extends StripeClient
        {
            public function __construct(private object $service)
            {
                parent::__construct([]);
            }

            public function __get($name)
            {
                return $name === 'subscriptions' ? $this->service : throw new \RuntimeException("No Stripe in tests: {$name}");
            }
        });
    }

    private function nl50(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('nl50.txt', file_get_contents(base_path('samples/coinpoker-nl50-example.txt')));
    }

    #[Test]
    public function a_file_above_the_stakes_offers_the_package_that_covers_it(): void
    {
        Storage::fake('local');
        $user = $this->subscriber($this->low);

        $this->actingAs($user)->from('/convert')->followingRedirects()->post('/convert', ['file' => $this->nl50()])
            ->assertSee('data-upgrade-offer', false)
            ->assertSee('Upgrade to All Stakes')
            ->assertSee(route('subscription.upgrade', $this->all), false);
    }

    #[Test]
    public function no_offer_when_nothing_on_sale_covers_the_file(): void
    {
        Storage::fake('local');
        $this->all->update(['is_visible' => false]);

        $this->actingAs($this->subscriber($this->low))->from('/convert')->followingRedirects()->post('/convert', ['file' => $this->nl50()])
            ->assertSee('Upgrade your package to convert it.')
            ->assertDontSee('data-upgrade-offer', false);
    }

    #[Test]
    public function upgrading_during_the_trial_charges_nothing_and_keeps_the_trial(): void
    {
        $trialEnds = now()->addDays(5)->startOfSecond();
        $user = $this->subscriber($this->low, ['stripe_status' => 'trialing', 'trial_ends_at' => $trialEnds]);
        $this->fakeStripe(status: 'trialing');

        $this->actingAs($user)->get(route('subscription.upgrade', $this->all))->assertOk()->assertSee('Nothing is charged today.');
        $this->assertCount(0, $this->calls);

        $this->actingAs($user)->post(route('subscription.upgrade.confirm', $this->all))
            ->assertRedirect(route('convert.create'))
            ->assertSessionHas('status', "You're now on All Stakes. Upload your file again.");

        $this->assertSame($trialEnds->getTimestamp(), $this->calls[0]['trial_end']);
        $this->assertNotSame('always_invoice', $this->calls[0]['proration_behavior'] ?? null);
        $this->assertSame('All Stakes', $user->fresh()->currentPlan()->name);
    }

    #[Test]
    public function upgrading_a_paying_subscription_invoices_the_difference_and_fails_safely(): void
    {
        $user = $this->subscriber($this->low);
        $this->fakeStripe();

        // The preview cannot be fetched here, so the page still says money moves today.
        $this->actingAs($user)->get(route('subscription.upgrade', $this->all))->assertOk()->assertSee('The difference is charged today');

        $this->actingAs($user)->post(route('subscription.upgrade.confirm', $this->all))->assertRedirect(route('convert.create'));

        $this->assertSame('always_invoice', $this->calls[0]['proration_behavior']);
        $this->assertSame('error_if_incomplete', $this->calls[0]['payment_behavior']);
        $this->assertSame('price_all', $user->fresh()->subscription('default')->stripe_price);
    }

    #[Test]
    public function a_declined_card_leaves_the_subscription_as_it_was(): void
    {
        $user = $this->subscriber($this->low);
        $this->fakeStripe(decline: true);

        $this->actingAs($user)->post(route('subscription.upgrade.confirm', $this->all))
            ->assertRedirect(route('subscription.upgrade', $this->all))
            ->assertSessionHasErrors('upgrade');

        $this->assertSame('price_low', $user->fresh()->subscription('default')->stripe_price);
        $this->assertTrue($user->fresh()->subscribed());
    }

    #[Test]
    public function only_a_public_step_up_for_a_healthy_subscriber_can_be_confirmed(): void
    {
        $this->fakeStripe();
        $hidden = Plan::factory()->create(['slug' => 'secret', 'price' => 50, 'stripe_price_id' => 'price_secret', 'is_visible' => false]);

        $attempts = [
            [$this->subscriber($this->all), $this->low],                                      // downgrade
            [$this->subscriber($this->low), $this->low],                                      // same package
            [$this->subscriber($this->low), $hidden],                                         // private package
            [$this->subscriber($this->low, ['stripe_status' => 'past_due']), $this->all],     // unpaid invoice
            [User::factory()->create(['email_verified_at' => now()]), $this->all],            // no subscription
        ];

        foreach ($attempts as [$user, $plan]) {
            $this->actingAs($user)->post(route('subscription.upgrade.confirm', $plan))->assertRedirect(route('subscription.plans'));
            $this->app['cache']->flush(); // the route is rate limited
        }

        $this->assertCount(0, $this->calls);
    }

    #[Test]
    public function the_home_page_does_not_promise_a_trial_without_a_card(): void
    {
        $this->get('/')->assertOk()->assertDontSee('No card required')->assertSee('Cancel anytime.');
    }
}
