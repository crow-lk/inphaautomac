<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crowdesk_settings', function (Blueprint $table) {
            $table->id();
            $table->string('base_url')->nullable();
            $table->text('api_token')->nullable();
            $table->string('send_endpoint')->nullable();
            $table->string('sender_id')->nullable();
            $table->string('sms_driver')->nullable();
            $table->text('purchase_token')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crowdesk_settings');
    }
};
