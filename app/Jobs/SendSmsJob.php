<?php

namespace App\Jobs;

use App\Models\SmsMessage;
use App\Services\CrowDeskClient;
use App\Services\SmsService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SendSmsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [30, 120, 300];

    public function __construct(public SmsMessage $sms) {}

    public function handle(CrowDeskClient $crowDesk): void
    {
        $sms = $this->sms->fresh();
        if (! $sms || $sms->status === 'sent') {
            return;
        }

        $sms->update(['status' => 'processing']);
        $response = $crowDesk->send($sms->recipient, $sms->message);
        $sms->update([
            'status' => 'sent',
            'provider_message_id' => $response['data']['id'] ?? $response['message_id'] ?? null,
            'provider_response' => $response,
            'sent_at' => now(),
        ]);
    }

    public function failed(Throwable $exception): void
    {
        app(SmsService::class)->release($this->sms, $exception->getMessage());
    }
}
