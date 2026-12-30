<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_messages', function (Blueprint $table) {
            $table->id();
            $table->string('recipient');
            $table->text('message');
            $table->unsignedInteger('segment_count');
            $table->string('status')->default('pending')->index();
            $table->string('provider_message_id')->nullable();
            $table->text('failure_reason')->nullable();
            $table->json('allocations')->nullable();
            $table->json('provider_response')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_messages');
    }
};
