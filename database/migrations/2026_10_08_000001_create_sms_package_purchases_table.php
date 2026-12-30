<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_package_purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('order_id')->unique();
            $table->unsignedBigInteger('provider_package_id');
            $table->string('package_name');
            $table->unsignedInteger('sms_count');
            $table->unsignedInteger('remaining_sms')->default(0);
            $table->decimal('price', 12, 2);
            $table->string('currency', 3)->default('LKR');
            $table->unsignedInteger('validity_days')->nullable();
            $table->string('status')->default('pending')->index();
            $table->string('payment_status')->default('pending')->index();
            $table->string('payment_id')->nullable()->unique();
            $table->string('payment_method')->nullable();
            $table->timestamp('purchased_at')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamp('low_balance_notified_at')->nullable();
            $table->timestamp('critical_balance_notified_at')->nullable();
            $table->timestamp('empty_balance_notified_at')->nullable();
            $table->timestamp('expiry_notified_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_package_purchases');
    }
};
