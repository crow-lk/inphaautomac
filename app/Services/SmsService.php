<?php

namespace App\Services;

use App\Jobs\SendSmsJob;
use App\Models\SmsMessage;
use App\Models\SmsPackagePurchase;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class SmsService
{
    public function queue(string $recipient, string $message): SmsMessage
    {
        $segments = $this->segments($message);

        $sms = DB::transaction(function () use ($recipient, $message, $segments) {
            $required = $segments;
            $allocations = [];
            $packages = SmsPackagePurchase::where('status', 'active')
                ->where('payment_status', 'paid')
                ->where('remaining_sms', '>', 0)
                ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->orderByRaw('expires_at IS NULL, expires_at')->orderBy('activated_at')
                ->lockForUpdate()->get();

            if ($packages->isEmpty()) {
                throw new RuntimeException('An active SMS package is required before sending messages.');
            }

            if ($packages->sum('remaining_sms') < $required) {
                throw new RuntimeException("Insufficient SMS balance. {$required} credit(s) required.");
            }

            foreach ($packages as $package) {
                if ($required === 0) {
                    break;
                }
                $quantity = min($package->remaining_sms, $required);
                $package->decrement('remaining_sms', $quantity);
                $package->refresh();
                if ($package->remaining_sms === 0) {
                    $package->update(['status' => 'exhausted']);
                }
                $allocations[] = ['purchase_id' => $package->id, 'quantity' => $quantity];
                $required -= $quantity;
            }

            return SmsMessage::create([
                'recipient' => $this->normalizePhone($recipient),
                'message' => $message,
                'segment_count' => $segments,
                'status' => 'pending',
                'allocations' => $allocations,
            ]);
        }, 3);

        SendSmsJob::dispatch($sms)->afterCommit();

        return $sms;
    }

    public function release(SmsMessage $sms, string $reason): void
    {
        DB::transaction(function () use ($sms, $reason) {
            $locked = SmsMessage::lockForUpdate()->findOrFail($sms->id);
            if (in_array($locked->status, ['sent', 'failed'], true)) {
                return;
            }

            foreach ($locked->allocations ?? [] as $allocation) {
                SmsPackagePurchase::whereKey($allocation['purchase_id'])->update(['status' => 'active']);
                SmsPackagePurchase::whereKey($allocation['purchase_id'])->increment('remaining_sms', $allocation['quantity']);
            }
            $locked->update(['status' => 'failed', 'failure_reason' => $reason]);
        });
    }

    public function segments(string $message): int
    {
        $unicode = preg_match('/[^\x00-\x7F]/u', $message) === 1;
        $length = mb_strlen($message);
        $single = $unicode ? 70 : 160;
        $multipart = $unicode ? 67 : 153;

        return max(1, (int) ceil($length / ($length <= $single ? $single : $multipart)));
    }

    private function normalizePhone(string $phone): string
    {
        $phone = preg_replace('/\D+/', '', $phone);

        return str_starts_with($phone, '0') ? '94'.substr($phone, 1) : $phone;
    }
}
