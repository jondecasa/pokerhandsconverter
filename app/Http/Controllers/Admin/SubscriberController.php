<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Laravel\Cashier\Subscription;

class SubscriberController extends Controller
{
    /** Status filter options, in the order the dropdown lists them. */
    public const STATUSES = [
        'active' => 'Active',
        'trial' => 'Trial',
        'payment_failed' => 'Payment failed',
        'canceling' => 'Canceling',
        'canceled' => 'Canceled',
        'other' => 'Other',
    ];

    /** Package filter value for subscriptions whose Stripe price matches no current package. */
    public const UNMATCHED = 'unmatched';

    public function index(Request $request): View
    {
        $plans = Plan::ordered()->get();
        $plansByPriceKey = $plans->keyBy(fn (Plan $plan) => $plan->priceKey());

        $all = Subscription::query()
            ->where('type', config('pokerhandsconverter.subscription_name', 'default'))
            ->with(['user' => fn ($query) => $query->withCount(['conversions' => fn ($conversions) => $conversions->where('status', 'done')])])
            ->latest()
            ->get()
            ->each(function (Subscription $subscription) use ($plansByPriceKey) {
                $subscription->package = $plansByPriceKey->get($subscription->stripe_price);
                $subscription->status_key = self::statusKey($subscription);
            })
            ->toBase();

        $package = (string) $request->query('package', '');
        $status = (string) $request->query('status', '');
        $package = $package === self::UNMATCHED || $plans->contains('slug', $package) ? $package : '';
        $status = array_key_exists($status, self::STATUSES) ? $status : '';

        // Each dropdown counts what the other filter leaves, so the numbers always match the rows you would get.
        $byPackage = $this->filterByPackage($all, $package);
        $byStatus = $this->filterByStatus($all, $status);

        $packageOptions = $plans->mapWithKeys(fn (Plan $plan) => [
            $plan->slug => ['label' => $plan->name, 'count' => $this->filterByPackage($byStatus, $plan->slug)->count()],
        ]);
        $unmatched = $this->filterByPackage($byStatus, self::UNMATCHED)->count();
        if ($unmatched > 0 || $package === self::UNMATCHED) {
            $packageOptions[self::UNMATCHED] = ['label' => 'Other (no matching package)', 'count' => $unmatched];
        }

        $statusOptions = collect(self::STATUSES)->map(fn (string $label, string $key) => [
            'label' => $label,
            'count' => $this->filterByStatus($byPackage, $key)->count(),
        ]);

        return view('admin.subscribers.index', [
            'subscriptions' => $this->filterByStatus($byPackage, $status)->values(),
            'packageOptions' => $packageOptions,
            'statusOptions' => $statusOptions,
            'package' => $package,
            'status' => $status,
            'total' => $all->count(),
        ]);
    }

    /**
     * Same order as the badge in the table. An unpaid invoice wins over a scheduled cancellation (that customer has
     * no access, so "canceling" would mislead); a trial wins over the raw Stripe status.
     */
    public static function statusKey(Subscription $subscription): string
    {
        return match (true) {
            $subscription->onTrial() => 'trial',
            ! $subscription->ended() && in_array($subscription->stripe_status, User::PAYMENT_PROBLEM_STATUSES, true) => 'payment_failed',
            $subscription->onGracePeriod() => 'canceling',
            $subscription->ended() => 'canceled',
            $subscription->active() => 'active',
            default => 'other',
        };
    }

    /** @param  Collection<int, Subscription>  $subscriptions */
    private function filterByPackage(Collection $subscriptions, string $package): Collection
    {
        return match ($package) {
            '' => $subscriptions,
            self::UNMATCHED => $subscriptions->filter(fn (Subscription $s) => $s->package === null),
            default => $subscriptions->filter(fn (Subscription $s) => $s->package?->slug === $package),
        };
    }

    /** @param  Collection<int, Subscription>  $subscriptions */
    private function filterByStatus(Collection $subscriptions, string $status): Collection
    {
        return $status === '' ? $subscriptions : $subscriptions->filter(fn (Subscription $s) => $s->status_key === $status);
    }
}
