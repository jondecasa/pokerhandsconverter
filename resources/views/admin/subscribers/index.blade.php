<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Subscribers</h2>
    </x-slot>

    <div class="py-6 sm:py-12">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4 sm:space-y-6">

            @if (session('status'))
                <div class="bg-green-50 border border-green-200 text-green-800 rounded-lg p-4">{{ session('status') }}</div>
            @endif

            <form method="GET" action="{{ route('admin.subscribers.index') }}" class="flex flex-wrap items-end gap-3">
                <div>
                    <label for="filter-package" class="block text-xs font-medium text-gray-500">Subscription</label>
                    <select id="filter-package" name="package" onchange="this.form.submit()"
                            class="mt-1 rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">All users ({{ $allCount }})</option>
                        @foreach ($packageOptions as $value => $option)
                            <option value="{{ $value }}" @selected($package === $value)>{{ $option['label'] }} ({{ $option['count'] }})</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="filter-status" class="block text-xs font-medium text-gray-500">Status</label>
                    <select id="filter-status" name="status" onchange="this.form.submit()"
                            class="mt-1 rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">All statuses</option>
                        @foreach ($statusOptions as $value => $option)
                            <option value="{{ $value }}" @selected($status === $value)>{{ $option['label'] }} ({{ $option['count'] }})</option>
                        @endforeach
                    </select>
                </div>

                <noscript><button class="rounded-lg bg-gray-800 px-3 py-2 text-sm text-white">Filter</button></noscript>

                <p class="ml-auto pb-2 text-sm text-gray-500">
                    {{ $rows->count() }} of {{ $total }}
                    @if ($package !== '' || $status !== '')
                        · <a href="{{ route('admin.subscribers.index') }}" class="text-indigo-600 hover:underline">Clear filters</a>
                    @endif
                </p>
            </form>

            @if ($package === \App\Http\Controllers\Admin\SubscriberController::UNMATCHED)
                <p class="text-xs text-gray-500">Subscriptions whose Stripe price doesn't match any current package (renamed, deleted, or reconfigured).</p>
            @endif

            @include('admin.subscribers._table')
        </div>
    </div>
</x-app-layout>
