<?php

namespace App\Http\Controllers;

use App\Models\SmsPackagePurchase;
use App\Services\CrowDeskClient;
use App\Services\PayHereService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class SmsPackageController extends Controller
{
    public function checkout(Request $request, int $package, CrowDeskClient $crowDesk, PayHereService $payHere): View|RedirectResponse
    {
        abort_unless($payHere->enabled(), 403, 'SMS package payments are currently disabled.');

        $payHere->ensureConfigured();

        $user = $request->user();
        [$firstName, $lastName] = array_pad(explode(' ', trim((string) $user->name), 2), 2, '');
        $buyer = [
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => $user->email,
            'phone' => (string) ($user->phone ?? ''),
            'address' => '',
            'city' => '',
            'country' => 'Sri Lanka',
        ];
        $item = $crowDesk->package($package);
        $link = $payHere->mode() === 'link' ? $payHere->packageLink($item) : null;
        $purchase = SmsPackagePurchase::create([
            'user_id' => auth()->id(),
            'order_id' => 'SMS-'.Str::upper(Str::random(16)),
            'provider_package_id' => $item['id'],
            'package_name' => $item['name'],
            'sms_count' => $item['sms_count'],
            'price' => $item['price'],
            'currency' => $item['currency'],
            'validity_days' => $item['validity_days'],
            'payment_status' => $link !== null ? 'initiated' : 'pending',
            'metadata' => ['description' => $item['description'] ?? null, 'buyer' => $buyer, 'payment_mode' => $payHere->mode(), 'payment_link' => $link],
        ]);

        if ($link !== null) {
            return redirect()->away($link);
        }

        return view('sms-packages.checkout', [
            'purchase' => $purchase,
            'mode' => 'simulate',
        ]);
    }

    public function requestConfirmation(SmsPackagePurchase $purchase, CrowDeskClient $crowDesk): RedirectResponse
    {
        abort_unless($purchase->user_id === auth()->id(), 403);
        abort_unless($purchase->payment_status === 'initiated'
            && ($purchase->metadata['payment_mode'] ?? null) === 'link', 409);

        try {
            $crowDesk->registerPendingPurchase($purchase);
            $purchase->update(['payment_status' => 'pending']);
        } catch (\Throwable $exception) {
            report($exception);

            return back()->withErrors(['payment' => 'CrowDesk could not receive your confirmation request. Please try again.']);
        }

        return redirect()->route('filament.admin.pages.sms-packages')
            ->with('success', 'Payment submitted for CrowDesk verification. SMS credits activate after confirmation.');
    }

    public function cancelAttempt(SmsPackagePurchase $purchase): RedirectResponse
    {
        abort_unless($purchase->user_id === auth()->id(), 403);
        abort_unless($purchase->payment_status === 'initiated'
            && ($purchase->metadata['payment_mode'] ?? null) === 'link', 409);
        $purchase->delete();

        return redirect()->route('filament.admin.pages.sms-packages')
            ->with('success', 'Unpaid payment attempt removed.');
    }

    public function simulate(SmsPackagePurchase $purchase, PayHereService $payHere): RedirectResponse
    {
        abort_unless($payHere->mode() === 'simulate', 404);
        abort_unless($purchase->user_id === auth()->id(), 403);
        abort_unless($payHere->enabled(), 403, 'SMS package payments are currently disabled.');

        DB::transaction(function () use ($purchase) {
            $locked = SmsPackagePurchase::lockForUpdate()->findOrFail($purchase->id);
            $locked->activate('SIM-'.Str::upper(Str::random(18)), 'payhere-simulate');
        });

        app(\App\Services\SmsPurchaseDelivery::class)->deliver($purchase);

        return redirect()->route('filament.admin.pages.sms-packages')
            ->with('success', 'Local simulated payment approved and SMS package activated.');
    }

    public function returned(SmsPackagePurchase $purchase): RedirectResponse
    {
        abort_unless($purchase->user_id === auth()->id(), 403);

        if (in_array($purchase->payment_status, ['failed', 'cancelled', 'chargedback'], true)) {
            return redirect()->route('filament.admin.pages.sms-packages')
                ->with('error', 'Payment was not successful. Please try buying the package again.');
        }

        return redirect()->route('filament.admin.pages.sms-packages')
            ->with('success', $purchase->payment_status === 'paid'
                ? "Payment confirmed. {$purchase->package_name} is activated. Order: {$purchase->order_id}."
                : 'Payment submitted. Your package activates after PayHere confirms it.');
    }

    public function cancelled(SmsPackagePurchase $purchase): RedirectResponse
    {
        abort_unless($purchase->user_id === auth()->id(), 403);

        return redirect()->route('filament.admin.pages.sms-packages')
            ->with('error', 'Payment was cancelled.');
    }
}

