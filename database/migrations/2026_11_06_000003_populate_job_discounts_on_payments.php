<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('payments')->where('discount_source', 'invoice')->orderBy('id')->chunkById(200, function ($payments) {
            foreach ($payments as $payment) {
                $discount = (float) DB::table('invoices')->where('id', $payment->invoice_id)->value('discount');
                $discount += (float) DB::table('invoice_items')->where('invoice_id', $payment->invoice_id)
                    ->where(fn ($query) => $query->where('is_item', true)->orWhere('is_service', true))
                    ->sum('discount');
                DB::table('payments')->where('id', $payment->id)->update([
                    'discount' => $discount,
                    'discount_available' => false,
                ]);
            }
        });
    }

    public function down(): void
    {
        // Retain the saved discounts when rolling back.
    }
};
