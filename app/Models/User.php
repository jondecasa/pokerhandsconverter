<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Cashier\Billable;
use Laravel\Cashier\Subscription;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use Billable, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'coinpoker_id',
        'google_id',
        'preferences',
        'signup_attribution',
        'password',
        'email_verified_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'export_guide_sent_at' => 'datetime',
            'is_admin' => 'boolean',
            'preferences' => 'array',
            'signup_attribution' => 'array',
        ];
    }

    public function isAdmin(): bool
    {
        return (bool) $this->is_admin;
    }

    /** Read a stored preference, defaulting when it has never been set. */
    public function pref(string $key, mixed $default = null): mixed
    {
        return data_get($this->preferences, $key, $default);
    }

    /** Store an empty CoinPoker ID as null. */
    protected function coinpokerId(): Attribute
    {
        return Attribute::set(fn (?string $value) => trim((string) $value) ?: null);
    }

    /** Screen name to substitute for "Hero" in converted files. */
    public function heroName(): string
    {
        return $this->coinpoker_id ?: 'Hero';
    }

    /** The package behind the user's active subscription, if it maps to one. */
    public function currentPlan(): ?Plan
    {
        $price = $this->subscription(config('pokerhandsconverter.subscription_name', 'default'))?->stripe_price;

        if (blank($price)) {
            return null;
        }

        return str_starts_with($price, 'free:')
            ? Plan::where('slug', substr($price, 5))->first()
            : Plan::where('stripe_price_id', $price)->first();
    }

    /**
     * The current subscription when Stripe could not charge it: past_due while Stripe retries, unpaid once the
     * retries ran out, incomplete while the first payment waits (3D Secure). Access is off until the open invoice
     * is paid, and a second subscription must not be started meanwhile, or both could end up charged.
     */
    public function subscriptionWithPaymentProblem(): ?Subscription
    {
        $subscription = $this->subscription(config('pokerhandsconverter.subscription_name', 'default'));

        return $subscription && in_array($subscription->stripe_status, self::PAYMENT_PROBLEM_STATUSES, true)
            ? $subscription
            : null;
    }

    /** Stripe subscription statuses that mean an invoice is waiting to be paid. */
    public const PAYMENT_PROBLEM_STATUSES = ['past_due', 'unpaid', 'incomplete'];

    /**
     * Cashier's check, minus one loophole: Cashier treats any subscription with a future ends_at as a valid grace
     * period, even when its invoice was never paid. A customer whose payment failed and who then cancels (which
     * schedules the end for the close of the unpaid period) would otherwise get the converter free until that date.
     */
    public function subscribed(string $type = 'default', ?string $price = null): bool
    {
        $subscription = $this->subscription($type);

        if ($subscription && in_array($subscription->stripe_status, self::PAYMENT_PROBLEM_STATUSES, true)) {
            return false;
        }

        return ! is_null($subscription) && $subscription->valid() && (! $price || $subscription->hasPrice($price));
    }

    /**
     * @return HasMany<Conversion, $this>
     */
    public function conversions(): HasMany
    {
        return $this->hasMany(Conversion::class);
    }

    /**
     * Whether this account has ever been granted a trial before — on any
     * subscription, past or present, including a cancelled one. Free ($0)
     * packages never set a trial, so subscribing to one doesn't count.
     */
    public function hasUsedTrial(): bool
    {
        return $this->subscriptions()->whereNotNull('trial_ends_at')->exists();
    }
}
