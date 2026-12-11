<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Converting your file</h2>
    </x-slot>

    <div class="py-6 sm:py-12">
        <div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4 sm:space-y-6">

            @if ($conversion->isFailed())
                @if ($upgradePlan)
                    <div class="rounded-lg border border-amber-300 bg-amber-50 p-4 sm:p-5" data-upgrade-offer>
                        <p class="text-sm text-amber-900">{{ $conversion->error_message }}</p>
                        <div class="mt-3 flex flex-wrap items-center gap-3">
                            <a href="{{ route('subscription.upgrade', $upgradePlan) }}" class="inline-flex items-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500">
                                Upgrade to {{ $upgradePlan->name }} — {{ $upgradePlan->priceLabel() }}/{{ $upgradePlan->interval }}
                            </a>
                            <span class="text-xs text-amber-800">You'll see the exact amount before anything changes.</span>
                        </div>
                    </div>
                @else
                    <div class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800" data-conversion-failed>
                        <p class="font-semibold">We couldn't convert "{{ $conversion->original_filename }}".</p>
                        <p class="mt-1">{{ $conversion->error_message }}</p>
                    </div>
                @endif

                <div class="flex items-center gap-4">
                    <a href="{{ route('convert.create') }}" class="inline-flex items-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-500">Upload another file</a>
                    <form method="POST" action="{{ route('conversions.destroy', $conversion) }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="text-sm text-gray-500 underline hover:text-gray-700">Dismiss</button>
                    </form>
                </div>
            @else
                <div class="pc-card p-4 sm:p-6" data-conversion-pending
                     x-data="{
                         percent: {{ (int) $conversion->progress }}, lost: false,
                         poll() {
                             fetch('{{ route('conversions.status', $conversion) }}', { headers: { 'Accept': 'application/json' } })
                                 .then(r => r.ok ? r.json() : Promise.reject())
                                 .then(d => {
                                     this.lost = false; this.percent = d.progress;
                                     if (d.status !== 'processing') { window.location.reload(); }
                                 })
                                 .catch(() => { this.lost = true; });
                         }
                     }"
                     x-init="setInterval(() => poll(), 2000)">
                    <h3 class="text-lg font-semibold text-gray-900 break-words">{{ $conversion->original_filename }}</h3>
                    <p class="mt-1 text-sm text-gray-500">
                        {{ number_format($conversion->input_bytes / 1048576, 1) }} MB · Converting in the background. You can leave this page and come back from your dashboard.
                    </p>
                    <div class="mt-4 h-3 w-full overflow-hidden rounded-full bg-gray-200">
                        <div class="h-full bg-indigo-600 transition-all duration-500" :style="'width:' + Math.max(percent, 3) + '%'"></div>
                    </div>
                    <p class="mt-2 text-sm text-gray-600"><span x-text="percent"></span>%</p>
                    <p x-show="lost" x-cloak class="mt-2 text-xs text-amber-700">Lost the connection, retrying…</p>
                </div>
                <noscript><meta http-equiv="refresh" content="5"></noscript>
            @endif
        </div>
    </div>
</x-app-layout>
