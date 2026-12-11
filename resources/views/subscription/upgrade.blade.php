<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Upgrade to {{ $plan->name }}</h2>
    </x-slot>

    <div class="py-6 sm:py-12">
        <div class="max-w-xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">

            @error('upgrade')
                <div class="bg-red-50 border border-red-200 text-red-800 rounded-lg p-4 text-sm">
                    {{ $message }} <a href="{{ route('billing') }}" class="font-semibold underline">Manage billing</a>
                </div>
            @enderror

            <div class="pc-card p-6">
                <dl class="space-y-3 text-sm">
                    <div class="flex justify-between gap-4">
                        <dt class="text-gray-500">Your package now</dt>
                        <dd class="text-gray-900 text-right">{{ $current->name }} · {{ $current->priceLabel() }}/{{ $current->interval }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-gray-500">New package</dt>
                        <dd class="font-semibold text-gray-900 text-right">{{ $plan->name }} · {{ $plan->priceLabel() }}/{{ $plan->interval }}</dd>
                    </div>
                    @if ($plan->stakesText())
                        <div class="flex justify-between gap-4">
                            <dt class="text-gray-500">Stakes</dt>
                            <dd class="text-gray-900 text-right">{{ $plan->stakesText() }}</dd>
                        </div>
                    @endif
                </dl>

                <p class="mt-5 border-t pt-4 text-sm text-gray-700">
                    @if ($isFree)
                        You'll enter your payment details on Stripe's secure page, where you see the total before paying.
                    @elseif ($subscription->onTrial())
                        <strong>Nothing is charged today.</strong> Your free trial carries on until
                        {{ $subscription->trial_ends_at->toFormattedDateString() }}; then it's {{ $plan->priceLabel() }}/{{ $plan->interval }}.
                    @elseif ($dueNow)
                        <strong>You pay {{ $dueNow }} today</strong> on your saved payment method: the new package minus what is
                        left of your current one. After that it's {{ $plan->priceLabel() }}/{{ $plan->interval }}.
                    @else
                        <strong>The difference is charged today</strong> to your saved payment method, after crediting what is left
                        of your current package. After that it's {{ $plan->priceLabel() }}/{{ $plan->interval }}.
                    @endif
                    @if ($subscription->onGracePeriod())
                        This also cancels your scheduled cancellation.
                    @endif
                </p>

                <form method="POST" action="{{ route('subscription.upgrade.confirm', $plan) }}" class="mt-5 flex flex-wrap items-center gap-3"
                      x-data="{ sending: false }" @submit="sending = true">
                    @csrf
                    <button :disabled="sending" class="inline-flex items-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500 disabled:opacity-50">
                        Confirm upgrade
                    </button>
                    <a href="{{ route('convert.create') }}" class="text-sm text-gray-500 hover:underline">Not now</a>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
