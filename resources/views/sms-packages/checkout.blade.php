<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>SMS package checkout</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-gray-100 flex items-center justify-center p-6">
<main class="w-full max-w-lg rounded-xl bg-white p-8 shadow">
    <div class="mb-6 rounded-lg bg-amber-50 p-4 text-amber-900">
        {{ $mode === 'simulate' ? 'Local PayHere simulation is enabled. No real payment will be made.' : 'PayHere '.ucfirst($mode).' checkout' }}
    </div>
    <h1 class="text-2xl font-bold">{{ $purchase->package_name }}</h1>
    <p class="mt-2 text-gray-600">{{ number_format($purchase->sms_count) }} SMS credits</p>
    <p class="mt-1 text-xl font-semibold">{{ $purchase->currency }} {{ number_format($purchase->price, 2) }}</p>

    @if ($mode === 'simulate')
        <form method="POST" action="{{ route('sms-packages.simulate', $purchase) }}" class="mt-8">
            @csrf
            <button class="w-full rounded-lg bg-amber-500 px-5 py-3 font-semibold text-white hover:bg-amber-600">Simulate successful payment</button>
        </form>
    @endif
</main>
</body>
</html>
