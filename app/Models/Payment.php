<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log; // Import the Log facade
use NotifyLk\Api\SmsApi;

class Payment extends Model
{
    protected $fillable = [
        'invoice_id',
        'amount_paid',
        'payment_method',
        'reference_number',
        'payment_date',
        'notes',
        'discount_available',
        'discount',
    ];

    protected $casts = [
        'payment_date' => 'datetime',
        'reversed_at' => 'datetime',
    ];


    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function scopeActive($query)
    {
        return $query->whereNull('reversed_at');
    }

    public function reverse(string $reason, ?int $userId = null): bool
    {
        if (trim($reason) === '') {
            throw \Illuminate\Validation\ValidationException::withMessages(['reversal_reason' => 'Enter a reason for reversal.']);
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($reason, $userId) {
            $invoice = Invoice::whereKey($this->invoice_id)->lockForUpdate()->firstOrFail();
            $payment = static::whereKey($this->getKey())->lockForUpdate()->firstOrFail();
            if ($payment->reversed_at !== null) {
                throw \Illuminate\Validation\ValidationException::withMessages(['reversal_reason' => 'This payment has already been reversed.']);
            }
            // Bypass receipt notifications and balance adjustments for ordinary payment edits.
            $payment->forceFill([
                'reversed_at' => now(),
                'reversed_by' => $userId,
                'reversal_reason' => trim($reason),
            ])->saveQuietly();
            $invoice->recalculateTotals();
        });

        $this->refresh();
        $invoice = $this->invoice()->with('customer')->firstOrFail();
        $customer = $invoice->customer;
        if (! $customer?->phone) {
            return false;
        }
        $message = "Your payment is reversed.\nReversed amount: LKR ".number_format($this->amount_paid, 2)."\n"
            ."Invoice ID: {$invoice->id}\nReference ID: {$this->reference_number}\n"
            ."Payment discount reversed: LKR ".number_format($this->discount_available ? $this->discount : 0, 2)."\n"
            ."Updated balance: LKR ".number_format($invoice->credit_balance, 2)."\n"
            ."Inpha Auto Mac & Hybrid Care";
        try {
            app(SmsApi::class)->sendSMS(
                env('NOTIFYLK_USER_ID'), env('NOTIFYLK_API_KEY'), $message,
                self::formatPhoneNumber($customer->phone), 'Inpha Auto'
            );
            return true;
        } catch (\Throwable $exception) {
            Log::error('Payment reversal SMS failed', ['payment_id' => $this->id, 'error' => $exception->getMessage()]);
            return false;
        }
    }
    protected static function booted()
    {
        static::creating(function ($payment) {
            $invoice = Invoice::find($payment->invoice_id);
            if (($payment->discount_source ?? 'invoice') === 'invoice') {
                $payment->discount_source = 'invoice';
                $payment->discount_available = false;
            }

            // Calculate the effective amount to reduce from credit balance
            $effectiveAmount = $payment->amount_paid;

            if (!$payment->discount_available || empty($payment->discount)) {
                $payment->discount = 0.00;
            }

            // If a discount is available, reduce the effective amount
            if ($payment->discount_available && !empty($payment->discount)) {
                $effectiveAmount = $payment->discount + $payment->amount_paid;
            }

            // Ensure the effective amount does not go below zero
            $effectiveAmount = max(0, $effectiveAmount);

            if ($payment->discount_source === 'invoice') {
                $payment->discount = $invoice->totalDiscount();
            }

            // Reduce credit balance
            $invoice->decrement('credit_balance', $effectiveAmount);
        });

        // Adjust credit balance when a payment is updated
        static::updating(function ($payment) {
            $invoice = Invoice::find($payment->invoice_id);
            if (($payment->discount_source ?? 'invoice') === 'invoice') {
                $payment->discount_source = 'invoice';
                $payment->discount_available = false;
            }

            // Calculate the OLD effective amount (what was previously applied)
            $oldPayment = Payment::find($payment->id);
            $oldEffectiveAmount = $oldPayment->amount_paid;
            if ($oldPayment->discount_available && !empty($oldPayment->discount)) {
                $oldEffectiveAmount = $oldPayment->discount + $oldPayment->amount_paid;
            }
            $oldEffectiveAmount = max(0, $oldEffectiveAmount);

            // Calculate the NEW effective amount
            $newEffectiveAmount = $payment->amount_paid;
            if (!$payment->discount_available || empty($payment->discount)) {
                $payment->discount = 0.00;
            }
            if ($payment->discount_available && !empty($payment->discount)) {
                $newEffectiveAmount = $payment->discount + $payment->amount_paid;
            }
            $newEffectiveAmount = max(0, $newEffectiveAmount);

            if ($payment->discount_source === 'invoice') {
                $payment->discount = $invoice->totalDiscount();
            }

            // Adjust the credit balance by the difference
            $difference = $newEffectiveAmount - $oldEffectiveAmount;
            if ($difference != 0) {
                $invoice->decrement('credit_balance', $difference);
            }
        });

        // Restore credit balance if the payment is deleted
        static::deleting(function ($payment) {
            // Calculate the effective amount to restore to credit balance
            $effectiveAmount = $payment->amount_paid;

            // If a discount is available, include it in the effective amount
            if ($payment->discount_available && !empty($payment->discount)) {
                $effectiveAmount = $payment->discount + $payment->amount_paid;
            }

            // Ensure the effective amount does not go below zero
            $effectiveAmount = max(0, $effectiveAmount);

            // Restore credit balance
            $invoice = $payment->invoice;
            $invoice->increment('credit_balance', $effectiveAmount);

            // Refresh the invoice to get the updated credit_balance
            $invoice->refresh();

            // Update payment_status based on the restored credit balance
            if ($invoice->credit_balance <= 0) {
                $invoice->payment_status = 'Paid';
                $invoice->credit_balance = 0;
            } elseif ($invoice->credit_balance < $invoice->amount) {
                $invoice->payment_status = 'Partial Paid';
            } else {
                $invoice->payment_status = 'Unpaid';
            }
            $invoice->save();
        });

        static::deleted(function (Payment $payment) {
            $payment->invoice?->recalculateTotals();
        });

        static::saved(function ($payment) {
            $invoice = Invoice::find($payment->invoice_id);
            $amount = $payment->amount_paid; // Use the amount paid for the message
            $totalAmount = $invoice->amount; // Get the total amount from the invoice
            $creditBalance = $invoice->credit_balance; // Get the current credit balance (after decrement)
            $discount = $payment->discount_available ? $payment->discount : null; // Get discount if available

            // Determine the payment status and remaining balance
            if ($creditBalance > 0) {
                $invoice->payment_status = 'Partial Paid';
                $remainingBalance = $creditBalance; // Remaining balance
            } else {
                $invoice->payment_status = 'Paid';
                $invoice->credit_balance = 0; // Explicitly reset to 0 to avoid floating point residuals
                $remainingBalance = 0; // No remaining balance
            }

            $invoice->save(); // Save the updated invoice

            // Send SMS notifications on both create and update
            // Check for overpayment (credit_balance went negative)
            if ($creditBalance < 0) {
                self::sendSmsNotificationOverpayment(
                    self::formatPhoneNumber($payment->invoice->customer->phone),
                    $payment->invoice->customer->name,
                    $amount,
                    $payment->reference_number, // Payment reference ID
                    $invoice->id, // Invoice ID
                    abs($creditBalance) // Overpayment amount
                );
            } elseif ($remainingBalance > 0) {
                // Send SMS for partial payment
                self::sendSmsNotificationWithCreditBalance(
                    self::formatPhoneNumber($payment->invoice->customer->phone),
                    $payment->invoice->customer->name,
                    $payment->reference_number, // Payment reference ID
                    $invoice->vehicle->number, // Vehicle number
                    $invoice->id, // Invoice ID
                    $totalAmount, // Total amount
                    $amount, // Paid amount
                    $remainingBalance, // Remaining credit balance
                    $discount
                );
            } else {
                // Send SMS for full payment
                self::sendSmsNotificationPaymentReceived(
                    self::formatPhoneNumber($payment->invoice->customer->phone),
                    $payment->invoice->customer->name,
                    $amount,
                    $payment->reference_number, // Payment reference ID
                    $invoice->id // Invoice ID
                );
            }
        });
    }

    public static function formatPhoneNumber($phone)
    {
        // Format phone number to include country code
        if (substr($phone, 0, 1) === '0') {
            return '94' . substr($phone, 1);
        }

        // If the phone already starts with the country code, return it as-is
        return $phone;
    }

    public static function sendSmsNotificationWithCreditBalance($phone, $name, $paymentId, $vehicleNo, $invoiceId, $totalAmount, $paidAmount, $creditBalance, $discount)
    {
        $api_instance = new SmsApi();
        $user_id = env('NOTIFYLK_USER_ID');  // Use environment variable for user ID
        $api_key = env('NOTIFYLK_API_KEY');  // Use environment variable for API key

        $message = "Vehicle No: $vehicleNo\n" .
                   "Invoice ID: $invoiceId\n" .
                   "Reference ID: $paymentId\n" .
                   "Total Amount: LKR " . number_format($totalAmount, 2) . "\n" .
                   "Paid Amount: LKR " . number_format($paidAmount, 2) . "\n" .
                   "Discount: LKR " . number_format($discount ?? 0, 2) . "\n" .
                   "Credit Balance: LKR " . number_format($creditBalance, 2) . "\n" .
                   "Please complete the credit balance within 14 working days.\n" .
                   "Thank you for choosing Inpha Auto Mac & Hybrid Care.";

        $to = $phone;  // Formatted phone number
        $sender_id = "Inpha Auto";

        try {
            $api_instance->sendSMS(
                $user_id,
                $api_key,
                $message,
                $to,
                $sender_id
            );
        } catch (\Exception $e) {
            // Log the error message
            Log::error('Exception when calling SmsApi->sendSMS: ' . $e->getMessage());
        }
    }

    public static function sendSmsNotificationPaymentReceived($phone, $name, $amount, $paymentId, $invoiceId)
    {
        $api_instance = new SmsApi();
        $user_id = env('NOTIFYLK_USER_ID');  // Use environment variable for user ID
        $api_key = env('NOTIFYLK_API_KEY');  // Use environment variable for API key

        $message = "Your payment of LKR " . number_format($amount, 2) . " for the invoice $invoiceId at Inpha Auto Mac & Hybrid Care has been received successfully.\n" .
                   "Thank you for choosing us!\n" .
                   "Reference ID: $paymentId";

        $to = $phone;  // Formatted phone number
        $sender_id = "Inpha Auto";

        try {
            $api_instance->sendSMS(
                $user_id,
                $api_key,
                $message,
                $to,
                $sender_id
            );
        } catch (\Exception $e) {
            // Log the error message
            Log::error('Exception when calling SmsApi->sendSMS: ' . $e->getMessage());
        }
    }

    public static function sendSmsNotificationOverpayment($phone, $name, $amount, $paymentId, $invoiceId, $overpayment)
    {
        $api_instance = new SmsApi();
        $user_id = env('NOTIFYLK_USER_ID');  // Use environment variable for user ID
        $api_key = env('NOTIFYLK_API_KEY');  // Use environment variable for API key

        $message = "Your payment of LKR " . number_format($amount, 2) . " for the invoice $invoiceId at Inpha Auto Mac & Hybrid Care has been received successfully.\n" .
                   "Balance Amount: LKR " . number_format($overpayment, 2) . "\n" .
                   "Thank you for choosing us!\n" .
                   "Reference ID: $paymentId";

        $to = $phone;  // Formatted phone number
        $sender_id = "Inpha Auto";

        try {
            $api_instance->sendSMS(
                $user_id,
                $api_key,
                $message,
                $to,
                $sender_id
            );
        } catch (\Exception $e) {
            // Log the error message
            Log::error('Exception when calling SmsApi->sendSMS: ' . $e->getMessage());
        }
    }
}
