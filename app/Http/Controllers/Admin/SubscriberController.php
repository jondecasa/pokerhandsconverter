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

    /** Package filter value (and row status) for registered users who never subscribed. */
    public const NOT_SUBSCRIBED = 'none';

    /** Package filter value for users who have (or had) a subscription to any package. */
    public const SUBSCRIBED_ANY = 'any';

    public function index(Request $request): View
    {
        $plans = Plan::ordered()->get();
        $plansByPriceKey = $plans->keyBy(fn (Plan $plan) => $plan->priceKey());

        $all = $this->rows($plansByPriceKey);

        $package = (string) $request->query('package', '');
        $status = (string) $request->query('status', '');
        $package = in_array($package, [self::UNMATCHED, self::NOT_SUBSCRIBED, self::SUBSCRIBED_ANY], true) || $plans->contains('slug', $package) ? $package : '';
        $status = array_key_exists($status, self::STATUSES) ? $status : '';

        // Each dropdown counts what the other filter leaves, so the numbers always match the rows you would get.
        $byPackage = $this->filterByPackage($all, $package);
        $byStatus = $this->filterByStatus($all, $status);

        $packageOptions = collect([
            self::SUBSCRIBED_ANY => ['label' => 'Subscribed to any', 'count' => $this->filterByPackage($byStatus, self::SUBSCRIBED_ANY)->count()],
            self::NOT_SUBSCRIBED => ['label' => 'Non subscribed', 'count' => $this->filterByPackage($byStatus, self::NOT_SUBSCRIBED)->count()],
        ])->merge($plans->mapWithKeys(fn (Plan $plan) => [
            $plan->slug => ['label' => $plan->name, 'count' => $this->filterByPackage($byStatus, $plan->slug)->count()],
        ]));
        $unmatched = $this->filterByPackage($byStatus, self::UNMATCHED)->count();
        if ($unmatched > 0 || $package === self::UNMATCHED) {
            $packageOptions[self::UNMATCHED] = ['label' => 'Other (no matching package)', 'count' => $unmatched];
        }

        $statusOptions = collect(self::STATUSES)->map(fn (string $label, string $key) => [
            'label' => $label,
            'count' => $this->filterByStatus($byPackage, $key)->count(),
        ]);

        return view('admin.subscribers.index', [
            'rows' => $this->filterByStatus($byPackage, $status)->values(),
            'allCount' => $byStatus->count(),
            'packageOptions' => $packageOptions,
            'statusOptions' => $statusOptions,
            'package' => $package,
            'status' => $status,
            'total' => $all->count(),
        ]);
    }

    /**
     * One row per subscription, plus one for every registered user who has none, newest user first.
     *
     * @param  Collection<string, Plan>  $plansByPriceKey
     * @return Collection<int, object{user: User|null, subscription: Subscription|null, package: Plan|null, status_key: string}>
     */
    private function rows(Collection $plansByPriceKey): Collection
    {
        $users = User::query()
            ->withCount(['conversions' => fn ($conversions) => $conversions->where('status', 'done')])
            ->get()
            ->keyBy('id');

        $subscriptions = Subscription::query()
            ->where('type', config('pokerhandsconverter.subscription_name', 'default'))
            ->latest()
            ->get()
            ->toBase();

        $subscribed = $subscriptions->map(fn (Subscription $subscription) => (object) [
            'user' => $users->get($subscription->user_id),
            'subscription' => $subscription,
            'package' => $plansByPriceKey->get($subscription->stripe_price),
            'status_key' => self::statusKey($subscription),
        ]);

        $others = $users->except($subscriptions->pluck('user_id')->all())->values()->toBase()->map(fn (User $user) => (object) [
            'user' => $user,
            'subscription' => null,
            'package' => null,
            'status_key' => self::NOT_SUBSCRIBED,
        ]);

        // A subscription whose user was deleted has no sign-up date: it goes by its own.
        return $subscribed->concat($others)
            ->sortByDesc(fn (object $row) => [
                ($row->user?->created_at ?? $row->subscription?->created_at)?->getTimestamp() ?? 0,
                $row->user?->id ?? 0,
                $row->subscription?->created_at?->getTimestamp() ?? 0,
            ])
            ->values();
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

    /** @param  Collection<int, object>  $rows */
    private function filterByPackage(Collection $rows, string $package): Collection
    {
        return match ($package) {
            '' => $rows,
            self::SUBSCRIBED_ANY => $rows->filter(fn (object $row) => $row->subscription !== null),
            self::NOT_SUBSCRIBED => $rows->filter(fn (object $row) => $row->subscription === null),
            self::UNMATCHED => $rows->filter(fn (object $row) => $row->subscription !== null && $row->package === null),
            default => $rows->filter(fn (object $row) => $row->package?->slug === $package),
        };
    }

    /** @param  Collection<int, object>  $rows */
    private function filterByStatus(Collection $rows, string $status): Collection
    {
        return $status === '' ? $rows : $rows->filter(fn (object $row) => $row->status_key === $status);
    }
}
