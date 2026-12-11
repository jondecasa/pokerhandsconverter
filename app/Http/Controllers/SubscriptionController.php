<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Laravel\Cashier\Checkout;
use Laravel\Cashier\Exceptions\IncompletePayment;
use Laravel\Cashier\Subscription;
use Stripe\Exception\CardException;
use Throwable;

class SubscriptionController extends Controller
{
    public function pricing(Request $request): View
    {
        $user = $request->user();
        $name = config('pokerhandsconverter.subscription_name', 'default');

        return view('subscription.pricing', [
            'plans' => Plan::visible()->ordered()->get(),
            'currentPrice' => $user?->subscription($name)?->stripe_price,
            'subscribed' => (bool) $user?->subscribed($name),
            'trialUsed' => (bool) $user?->hasUsedTrial(),
            'paymentProblem' => (bool) $user?->subscriptionWithPaymentProblem(),
        ]);
    }

    /**
     * Send the user to Stripe Checkout for the chosen package. Works for any
     * active package (a hidden one can still be reached by its direct link).
     */
    public function checkout(Request $request, Plan $plan): RedirectResponse|Redirector|Checkout
    {
        abort_unless($plan->is_active, 404);

        $user = $request->user();
        $name = config('pokerhandsconverter.subscription_name', 'default');

        if ($user->subscribed($name)) {
            return $user->hasStripeId()
                ? redirect()->route('billing')
                : redirect()->route('dashboard');
        }

        // Stripe keeps retrying the unpaid invoice: a new subscription now could get charged on top of it.
        if ($user->subscriptionWithPaymentProblem()) {
            return redirect()->route('subscription.plans')
                ->with('status', 'Your last payment did not go through. Pay the pending invoice to get your subscription back — there is no need to subscribe again.');
        }

        // Free ($0, no Stripe price) package — grant access locally, no checkout.
        if ($plan->isFree()) {
            $user->subscriptions()->create([
                'type' => $name,
                'stripe_id' => 'free_'.Str::uuid()->toString(),
                'stripe_status' => 'active',
                'stripe_price' => $plan->priceKey(),
                'quantity' => 1,
            ]);

            return redirect()->route('subscription.success');
        }

        if (blank($plan->stripe_price_id)) {
            return back()->withErrors([
                'plan' => "The \"{$plan->name}\" package costs money but has no Stripe price set. Add one in Admin → Packages.",
            ]);
        }

        return $this->stripeCheckout($user, $plan);
    }

    /**
     * Confirmation page before moving a subscriber to a bigger package: says what is charged today and from then on.
     */
    public function upgrade(Request $request, Plan $plan): View|RedirectResponse
    {
        $subscription = $this->upgradeableSubscription($request->user(), $plan);

        if (! $subscription) {
            return redirect()->route('subscription.plans');
        }

        $isFree = str_starts_with((string) $subscription->stripe_id, 'free_');
        $dueNow = null;

        if (! $isFree && ! $subscription->onTrial()) {
            try {
                $dueNow = $subscription->alwaysInvoice()->previewInvoice($plan->stripe_price_id)?->amountDue();
            } catch (Throwable $e) {
                Log::warning('Could not preview the upgrade for user '.$request->user()->id.': '.$e->getMessage());
            }
        }

        return view('subscription.upgrade', [
            'plan' => $plan,
            'current' => $request->user()->currentPlan(),
            'subscription' => $subscription,
            'isFree' => $isFree,
            'dueNow' => $dueNow,
        ]);
    }

    public function confirmUpgrade(Request $request, Plan $plan): RedirectResponse|Redirector|Checkout
    {
        $user = $request->user();
        $subscription = $this->upgradeableSubscription($user, $plan);

        if (! $subscription) {
            return redirect()->route('subscription.plans');
        }

        // A free package has nothing to swap in Stripe: the paid one starts with a normal checkout.
        if (str_starts_with((string) $subscription->stripe_id, 'free_')) {
            return $this->stripeCheckout($user, $plan);
        }

        try {
            // On trial nothing is charged yet. Otherwise charge the difference now, and if the card is declined
            // leave the subscription as it was instead of leaving the customer past_due and locked out.
            $subscription->onTrial()
                ? $subscription->swap($plan->stripe_price_id)
                : $subscription->errorIfPaymentFails()->swapAndInvoice($plan->stripe_price_id);
        } catch (CardException|IncompletePayment $e) {
            Log::info('Upgrade declined for user '.$user->id.': '.$e->getMessage());

            return redirect()->route('subscription.upgrade', $plan)
                ->withErrors(['upgrade' => 'The payment did not go through, so nothing has changed. Update your payment method and try again.']);
        } catch (Throwable $e) {
            report($e);

            return redirect()->route('subscription.upgrade', $plan)
                ->withErrors(['upgrade' => 'We could not change your package just now. Nothing has changed; please try again in a moment.']);
        }

        return redirect()->route('convert.create')
            ->with('status', "You're now on {$plan->name}. Upload your file again.");
    }

    /** The user's live subscription, only if this package is a public, paid step up from the one they have. */
    private function upgradeableSubscription(User $user, Plan $plan): ?Subscription
    {
        $name = config('pokerhandsconverter.subscription_name', 'default');
        $current = $user->currentPlan();

        $isStepUp = $plan->is_active && $plan->is_visible && filled($plan->stripe_price_id)
            && $current && (float) $plan->price > (float) $current->price;

        return $isStepUp && $user->subscribed($name) ? $user->subscription($name) : null;
    }

    private function stripeCheckout(User $user, Plan $plan): Checkout
    {
        $name = config('pokerhandsconverter.subscription_name', 'default');

        $builder = $user->newSubscription($name, $plan->stripe_price_id);
        if ($plan->effectiveTrialDays() > 0 && ! $user->hasUsedTrial()) {
            // trialDays() would end the trial at "now + N days", the same
            // time-of-day it was started. Stripe Checkout works out the trial
            // length it displays from that timestamp at page-load time, a few
            // seconds after we compute it here — just enough drift to round
            // the shown count down to N-1 for the whole first day. Rounding
            // the end up to midnight keeps the full N days (plus a few spare
            // hours) so the displayed count matches the configured one.
            $builder->trialUntil(now()->addDays($plan->effectiveTrialDays())->endOfDay());
        }

        return $builder->checkout([
            'success_url' => route('subscription.success').'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => route('subscription.plans'),
        ]);
    }

    public function success(Request $request): RedirectResponse
    {
        return redirect()
            ->route('dashboard')
            ->with('status', 'Subscription active — you can start converting hand histories.');
    }

    /**
     * Redirect to the Stripe-hosted billing portal (update card, invoices, cancel).
     */
    public function billingPortal(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! $user->hasStripeId()) {
            return redirect()->route('dashboard')
                ->with('status', 'There is no billing to manage on a free package.');
        }

        return $user->redirectToBillingPortal(route('dashboard'));
    }

    /**
     * Send a customer whose payment failed straight to Stripe's page for the open invoice, where they can pay it
     * with another card. Paying it reactivates the subscription (the webhook updates it here). Falls back to the
     * billing portal when there is no open invoice or Stripe cannot be reached.
     */
    public function payPending(Request $request): RedirectResponse
    {
        $subscription = $request->user()->subscriptionWithPaymentProblem();

        if (! $subscription) {
            return redirect()->route('dashboard');
        }

        try {
            $invoice = $subscription->latestInvoice()?->asStripeInvoice();

            if ($invoice && $invoice->status === 'open' && filled($invoice->hosted_invoice_url)) {
                return redirect()->away($invoice->hosted_invoice_url);
            }
        } catch (Throwable $e) {
            Log::warning('Could not open the pending invoice', ['subscription' => $subscription->stripe_id, 'error' => $e->getMessage()]);
        }

        return redirect()->route('billing');
    }

    /**
     * Resume a subscription that is in its grace period after cancellation.
     */
    public function resume(Request $request): RedirectResponse
    {
        $name = config('pokerhandsconverter.subscription_name', 'default');
        $subscription = $request->user()->subscription($name);

        if ($subscription && $subscription->onGracePeriod()) {
            $subscription->resume();

            return back()->with('status', 'Subscription resumed.');
        }

        return back();
    }

    /**
     * Cancel at period end (keeps access until the grace period runs out).
     * A free (local) package is simply removed.
     */
    public function cancel(Request $request): RedirectResponse
    {
        $name = config('pokerhandsconverter.subscription_name', 'default');
        $subscription = $request->user()->subscription($name);

        if (! $subscription) {
            return back();
        }

        if (str_starts_with((string) $subscription->stripe_id, 'free_')) {
            $subscription->delete();

            return back()->with('status', 'Free package removed.');
        }

        try {
            $subscription->cancel();
        } catch (IncompletePayment) {
            // Nothing to do — an incomplete subscription is effectively inactive.
        }

        return back()->with('status', 'Subscription will end at the close of the current billing period.');
    }
}
