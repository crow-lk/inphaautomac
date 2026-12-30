<x-filament-panels::page>
    @foreach (['success' => 'success', 'error' => 'danger'] as $key => $color)
        @if (session($key)) <div class="rounded-xl p-4 bg-{{ $color }}-50 text-{{ $color }}-700">{{ session($key) }}</div> @endif
    @endforeach
    <x-filament::section>
        <div class="flex items-center justify-between gap-4">
            <div><div class="text-sm text-gray-500">Available balance</div><div class="text-3xl font-bold">{{ number_format($remaining) }} SMS</div></div>
            <x-filament::badge :color="$paymentMode === 'live' ? 'success' : 'warning'">Payment mode: {{ strtoupper($paymentMode) }}</x-filament::badge>
        </div>
    </x-filament::section>
    @if ($attempts->isNotEmpty())
        <x-filament::section heading="Payments you started">
            <p class="text-sm text-gray-500">Only request confirmation after you complete the PayHere payment. Remove attempts you did not pay for.</p>
            <div class="mt-3 space-y-3">
                @foreach ($attempts as $attempt)
                    <div class="flex flex-wrap items-center justify-between gap-3 border-t pt-3 dark:border-gray-700">
                        <div><strong>{{ $attempt->package_name }}</strong><div class="text-sm text-gray-500">{{ $attempt->order_id }} ? {{ $attempt->currency }} {{ number_format($attempt->price, 2) }}</div></div>
                        <div class="flex flex-wrap items-center gap-2">
                            <a href="{{ $attempt->metadata['payment_link'] }}" target="_blank" rel="noopener noreferrer" class="text-sm underline">Open payment link</a>
                            <form method="POST" action="{{ route('sms-packages.request-confirmation', $attempt) }}">@csrf <x-filament::button type="submit" size="sm">I have paid</x-filament::button></form>
                            <form method="POST" action="{{ route('sms-packages.cancel-attempt', $attempt) }}" onsubmit="return confirm('Remove this attempt only if you did not complete the PayHere payment. Continue?')">@csrf <x-filament::button type="submit" size="sm" color="gray">Remove attempt</x-filament::button></form>
                        </div>
                    </div>
                @endforeach
            </div>
        </x-filament::section>
    @endif
    @if ($catalogError)
        <div class="rounded-xl bg-danger-50 p-4 text-danger-700">{{ $catalogError }}</div>
    @else
        <div class="grid gap-6 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($packages as $package)
                <x-filament::section>
                    <h2 class="text-xl font-bold">{{ $package['name'] }}</h2>
                    <p class="mt-2 text-sm text-gray-500">{{ $package['description'] ?? '' }}</p>
                    <div class="mt-5 text-2xl font-semibold">{{ $package['currency'] }} {{ number_format($package['price'], 2) }}</div>
                    <div class="mt-1 text-sm">{{ number_format($package['sms_count']) }} SMS{{ $package['validity_days'] ? ' · '.$package['validity_days'].' days' : '' }}</div>
                    @if ($paymentMode === 'link' && (! is_string($package['payment_link'] ?? null) || ! app(\App\Services\PayHereService::class)->validPaymentLink($package['payment_link'])))
                        <p class="mt-6 text-sm text-gray-500">Payment link is not available for this package yet.</p>
                    @else
                    <form method="POST" action="{{ route('sms-packages.checkout', $package['id']) }}" class="mt-6">
                        @csrf
                        @if ($errors->any())
                            <p class="mt-2 text-danger-600">{{ $errors->first() }}</p>
                        @endif
                        <x-filament::button type="submit">Buy package</x-filament::button>
                    </form>
                    @endif
                </x-filament::section>
            @endforeach
        </div>
    @endif
    <x-filament::section heading="Purchase history">
        <div class="overflow-x-auto"><table class="w-full text-left text-sm">
            <thead><tr class="border-b"><th class="p-3">Order</th><th class="p-3">Payment ID</th><th class="p-3">Package</th><th class="p-3">Remaining</th><th class="p-3">Payment</th><th class="p-3">Expires</th><th class="p-3">Verify</th></tr></thead>
            <tbody>@forelse ($purchases as $purchase)<tr class="border-b border-gray-100 dark:border-gray-800"><td class="p-3">{{ $purchase->order_id }}</td><td class="p-3">{{ $purchase->payment_id ?? '?' }}</td><td class="p-3">{{ $purchase->package_name }}</td><td class="p-3">{{ number_format($purchase->remaining_sms) }} / {{ number_format($purchase->sms_count) }}</td><td class="p-3">{{ ucfirst($purchase->payment_status) }}</td><td class="p-3">{{ $purchase->expires_at?->format('Y-m-d') ?? 'No expiry' }}</td><td class="p-3">
                @if (($purchase->metadata['payment_mode'] ?? null) === 'link' && $purchase->payment_status === 'pending')
                    <span class="text-sm text-gray-500">Awaiting CrowDesk confirmation</span>
                @endif
            </td></tr>@empty<tr><td colspan="7" class="p-6 text-center text-gray-500">No package purchases yet.</td></tr>@endforelse</tbody>
        </table></div>
    </x-filament::section>
</x-filament-panels::page>
