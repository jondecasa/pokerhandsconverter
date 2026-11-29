{{-- Shown on every app page while Stripe cannot charge the subscription, so the customer knows how to get it back. --}}
@php($pendingSubscription = auth()->user()?->subscriptionWithPaymentProblem())

@if ($pendingSubscription)
    @php($pendingPlan = auth()->user()->currentPlan())
    <div class="border-b border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900 sm:px-6 lg:px-8" role="alert" data-payment-problem>
        <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
            <p class="min-w-0 flex-1">
                <strong>Your last payment{{ $pendingPlan ? ' for '.$pendingPlan->name : '' }} didn't go through.</strong>
                The converter is paused until the pending invoice is paid. Your conversions and settings are kept.
            </p>
            <div class="flex shrink-0 items-center gap-3">
                <a href="{{ route('billing.pay') }}"
                   class="inline-flex items-center rounded-md bg-amber-600 px-3 py-1.5 font-semibold text-white hover:bg-amber-500">Pay now</a>
                <a href="{{ route('billing') }}" class="font-medium underline hover:text-amber-700">Update payment method</a>
            </div>
        </div>
    </div>
@endif
