<div class="pc-card overflow-x-auto">
    <table class="min-w-full divide-y divide-gray-200 text-sm">
        <thead class="bg-gray-50 text-left text-xs uppercase text-gray-500">
            <tr>
                <th class="px-2 py-3" style="min-width: 11rem">User</th>
                <th class="px-2 py-3">Registered</th>
                <th class="px-2 py-3">Package</th>
                <th class="px-2 py-3">Came from</th>
                <th class="px-2 py-3">Files imported</th>
                <th class="px-2 py-3">Price</th>
                <th class="px-2 py-3">Status</th>
                <th class="px-2 py-3">Started</th>
                <th class="px-2 py-3">Trial ends</th>
                <th class="px-2 py-3">Ends / renews</th>
                <th class="px-2 py-3">Stripe subscription</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            @forelse ($rows as $row)
                @php($subscription = $row->subscription)
                <tr>
                    <td class="px-2 py-3">
                        <div class="font-medium text-gray-900">{{ $row->user?->name ?? 'Unknown user' }}</div>
                        <div class="break-all text-xs text-gray-400">{{ $row->user?->email ?? '—' }}</div>
                        @if ($row->user)
                            <a href="{{ route('admin.emails.create', ['to' => $row->user->email]) }}" class="text-xs text-indigo-600 hover:underline">Email this user</a>
                        @endif
                    </td>
                    <td class="px-2 py-3 whitespace-nowrap text-gray-700">{{ $row->user?->created_at?->format('Y-m-d') ?? '—' }}<div class="text-xs text-gray-400">{{ $row->user?->created_at?->format('H:i') }}</div></td>
                    <td class="px-2 py-3 text-gray-700">
                        @if ($row->package)
                            {{ $row->package->name }}
                        @elseif (! $subscription)
                            <span class="text-gray-400">—</span>
                        @else
                            <span class="text-amber-600">Unmatched</span>
                            <div class="font-mono text-xs text-gray-400">{{ $subscription->stripe_price ?? '—' }}</div>
                        @endif
                    </td>
                    @php($origin = $row->user?->signup_attribution ?? [])
                    <td class="px-2 py-3 text-gray-700">
                        @if ($origin)
                            {{ $origin['utm_source'] ?? $origin['referrer'] ?? 'direct' }}
                            @if (! empty($origin['landing']))<div class="break-all text-xs text-gray-400">{{ $origin['landing'] }}</div>@endif
                        @else
                            <span class="text-gray-400">—</span>
                        @endif
                    </td>
                    <td class="px-2 py-3 text-gray-700">{{ $row->user?->conversions_count ?? 0 }}</td>
                    <td class="px-2 py-3 whitespace-nowrap text-gray-700">
                        @if ($row->package)
                            {{ $row->package->priceLabel() }}
                            @unless ($row->package->isFree())<div class="text-xs text-gray-400">/ {{ $row->package->interval }}</div>@endunless
                        @else
                            —
                        @endif
                    </td>
                    <td class="px-2 py-3">
                        @php($badge = [
                            'trial' => 'bg-blue-100 text-blue-700',
                            'canceling' => 'bg-amber-100 text-amber-700',
                            'canceled' => 'bg-gray-100 text-gray-600',
                            'payment_failed' => 'bg-red-100 text-red-700',
                            'active' => 'bg-green-100 text-green-700',
                        ][$row->status_key] ?? 'bg-gray-100 text-gray-600')
                        <span class="inline-flex whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-medium {{ $badge }}">{{ \App\Http\Controllers\Admin\SubscriberController::STATUSES[$row->status_key] ?? 'Not subscribed' }}</span>
                        @if ($row->status_key === 'other')
                            <div class="text-xs text-gray-400">{{ $subscription->stripe_status }}</div>
                        @endif
                    </td>
                    <td class="px-2 py-3 whitespace-nowrap text-gray-700">{{ $subscription?->created_at->format('Y-m-d') ?? '—' }}</td>
                    <td class="px-2 py-3 whitespace-nowrap text-gray-700">{{ $subscription?->trial_ends_at?->format('Y-m-d') ?? '—' }}</td>
                    <td class="px-2 py-3 whitespace-nowrap text-gray-700">{{ $subscription?->ends_at?->format('Y-m-d') ?? '—' }}</td>
                    <td class="px-2 py-3 break-all font-mono text-xs text-gray-400">{{ $subscription?->stripe_id ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="11" class="px-4 py-6 text-center text-gray-500">No users match these filters.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
