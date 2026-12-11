<?php

namespace App\Models;

use Database\Factories\PlanFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    /** @use HasFactory<PlanFactory> */
    use HasFactory;

    protected $fillable = [
        'name', 'slug', 'description',
        'price', 'currency', 'interval', 'stripe_price_id',
        'stakes_cap', 'stakes_label', 'features', 'trial_days',
        'is_visible', 'is_active', 'is_highlighted', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'features' => 'array',
            'trial_days' => 'integer',
            'is_visible' => 'boolean',
            'is_active' => 'boolean',
            'is_highlighted' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** Plans a customer may subscribe to (active), listed for the public. */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('is_visible', true)->where('is_active', true);
    }

    /** Any plan that can still be subscribed to (visible or unlisted). */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('price');
    }

    public function effectiveTrialDays(): int
    {
        return $this->trial_days ?? (int) config('pokerhandsconverter.trial_days', 0);
    }

    public function priceLabel(): string
    {
        if ((float) $this->price <= 0) {
            return __('Free');
        }

        $symbol = $this->currency === 'USD' ? '$' : '';
        $amount = rtrim(rtrim(number_format((float) $this->price, 2), '0'), '.');

        return $symbol.$amount.($symbol === '' ? ' '.$this->currency : '');
    }

    public function stakesText(): ?string
    {
        if (filled($this->stakes_label)) {
            return $this->stakes_label;
        }

        return filled($this->stakes_cap) ? __('Covers up to :stake', ['stake' => $this->stakes_cap]) : null;
    }

    /** Highest big blind this package allows ("NL50" -> 0.50); null = unlimited. */
    public function stakesCapBigBlind(): ?float
    {
        if (blank($this->stakes_cap) || ! preg_match('/(\d+(?:\.\d+)?)/', $this->stakes_cap, $m)) {
            return null;
        }

        return ((float) $m[1]) / 100;
    }

    /** Whether a cash game with this big blind is within the package's stakes. */
    public function coversBigBlind(float $bigBlind): bool
    {
        $cap = $this->stakesCapBigBlind();

        return $cap === null || $bigBlind <= $cap + 1e-9;
    }

    /**
     * The cheapest public package that costs more than the current one and covers this big blind: what to offer
     * somebody whose file is above their stakes. Null when nothing on sale would let them convert it.
     */
    public static function upgradeFor(?self $current, float $bigBlind): ?self
    {
        return static::visible()->whereNotNull('stripe_price_id')->orderBy('price')->get()
            ->first(fn (self $plan) => filled($plan->stripe_price_id)
                && (float) $plan->price > (float) ($current?->price ?? 0)
                && $plan->coversBigBlind($bigBlind));
    }

    /** @return array<int, string> */
    public function featureList(): array
    {
        return array_values(array_filter(array_map('trim', $this->features ?? [])));
    }

    /** A $0 package with no Stripe price — granted locally, no checkout. */
    public function isFree(): bool
    {
        return (float) $this->price <= 0 && blank($this->stripe_price_id);
    }

    /**
     * Value stored in the subscription's `stripe_price` column so a package can
     * be matched back to its subscription (real price id, or a "free:" marker).
     */
    public function priceKey(): string
    {
        return $this->stripe_price_id ?: 'free:'.$this->slug;
    }
}
