<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use JsonException;
use RuntimeException;
use Throwable;

class CrowDeskClient
{
    public function registerPendingPurchase(\App\Models\SmsPackagePurchase $purchase): void
    {
        $response = $this->decodeJson($this->purchaseClient()->post('/sms-package-purchases/pending', [
            'order_id' => $purchase->order_id,
            'package_id' => $purchase->provider_package_id,
            'buyer' => $purchase->metadata['buyer'],
        ])->throw());
        if (! ($response['success'] ?? false)) {
            throw new RuntimeException('CrowDesk did not register the pending SMS purchase.');
        }
    }

    public function purchaseConfirmation(\App\Models\SmsPackagePurchase $purchase): array
    {
        $response = $this->decodeJson($this->purchaseClient()
            ->get('/sms-package-purchases/'.rawurlencode($purchase->order_id).'/status')->throw());
        if (! ($response['success'] ?? false) || ! is_array($response['data'] ?? null)) {
            throw new RuntimeException('CrowDesk purchase status is unavailable.');
        }

        return $response['data'];
    }

    public function manualPurchases(): array
    {
        $response = $this->decodeJson($this->purchaseClient()->get('/sms-package-purchases/manual')->throw());
        if (! ($response['success'] ?? false) || ! is_array($response['data'] ?? null)) {
            throw new RuntimeException('CrowDesk manual purchases are unavailable.');
        }

        return $response['data'];
    }

    private function purchaseClient(): PendingRequest
    {
        if (! $this->setting('purchase_token') || ! $this->setting('api_token')) {
            throw new RuntimeException('CrowDesk purchase credentials are missing.');
        }

        return $this->client()->withToken($this->setting('purchase_token'))
            ->withHeaders(['X-Sms-Client-Token' => $this->setting('api_token')]);
    }

    public function recordPurchase(\App\Models\SmsPackagePurchase $purchase): void
    {
        if (! $this->setting('purchase_token')) {
            throw new RuntimeException('CROWDESK_PURCHASE_TOKEN must be configured to sync SMS purchases.');
        }
        if (! $this->setting('api_token')) {
            throw new RuntimeException('CROWDESK_API_TOKEN must be configured to identify the SMS client.');
        }
        $response = $this->decodeJson($this->client()->withToken($this->setting('purchase_token'))
            ->withHeaders(['X-Sms-Client-Token' => $this->setting('api_token')])
            ->post('/sms-package-purchases', [
                'order_id' => $purchase->order_id,
                'package_id' => $purchase->provider_package_id,
                'package_name' => $purchase->package_name,
                'sms_count' => $purchase->sms_count,
                'amount' => $purchase->price,
                'currency' => $purchase->currency,
                'payment_id' => $purchase->payment_id,
                'payment_method' => $purchase->payment_method,
                'purchased_at' => $purchase->purchased_at->toIso8601String(),
                'buyer' => $purchase->metadata['buyer'] ?? [
                    'first_name' => $purchase->user?->name ?? 'Unknown',
                    'email' => $purchase->user?->email,
                ],
            ])->throw());
        if (! ($response['success'] ?? false)) {
            throw new RuntimeException('Crow business did not acknowledge the SMS purchase.');
        }
    }

    private function client(): PendingRequest
    {
        $client = Http::baseUrl(rtrim($this->setting('base_url'), '/'))
            ->acceptJson()->asJson()->timeout(15)->retry(2, 300);

        return $this->setting('api_token')
            ? $client->withToken($this->setting('api_token'))
            : $client;
    }

    public function packages(bool $fresh = false): array
    {
        if ($fresh) {
            Cache::forget('crowdesk.sms-packages');
        }

        return Cache::remember('crowdesk.sms-packages', now()->addMinute(), function () {
            try {
                $response = $this->decodeJson($this->client()->get('/sms-packages')->throw());
            } catch (Throwable $exception) {
                if (app(PayHereService::class)->mode() === 'simulate') {
                    report($exception);

                    return config('services.crowdesk.sandbox_packages', []);
                }

                throw $exception;
            }

            if (! ($response['success'] ?? false) || ! is_array($response['data'] ?? null)) {
                throw new RuntimeException('CrowDesk returned an invalid SMS package response.');
            }

            return collect($response['data'])
                ->filter(fn (array $package) => $this->isEnabled($package))
                ->values()
                ->all();
        });
    }

    public function package(int $id): array
    {
        return collect($this->packages(fresh: true))->firstWhere('id', $id)
            ?? throw new RuntimeException('The selected SMS package is no longer available.');
    }

    public function send(string $recipient, string $message): array
    {
        if ($this->setting('sms_driver') === 'log') {
            $id = 'LOG-'.Str::upper(Str::random(16));
            Log::info('SMS (log driver, not sent)', [
                'id' => $id,
                'to' => $recipient,
                'sender_id' => $this->setting('sender_id'),
                'message' => $message,
            ]);

            return ['success' => true, 'driver' => 'log', 'data' => ['id' => $id]];
        }

        // A single attempt: SendSmsJob already retries, and HTTP-level retries
        // could deliver the same SMS twice after a timeout.
        $http = $this->client()->retry(1, 0, throw: false)->post($this->setting('send_endpoint'), [
            'to' => $recipient,
            'message' => $message,
        ]);
        $response = $http->json() ?? [];

        if (! $http->successful() || ! ($response['success'] ?? false)) {
            throw new RuntimeException($response['message'] ?? "CrowDesk rejected the SMS (HTTP {$http->status()}).");
        }

        return $response;
    }

    private function setting(string $key): mixed
    {
        return app(CrowDeskConfig::class)->get($key);
    }

    private function isEnabled(array $package): bool
    {
        if (array_key_exists('enabled', $package)) {
            return filter_var($package['enabled'], FILTER_VALIDATE_BOOL);
        }

        if (array_key_exists('is_active', $package)) {
            return filter_var($package['is_active'], FILTER_VALIDATE_BOOL);
        }

        if (array_key_exists('status', $package)) {
            return in_array(strtolower((string) $package['status']), ['active', 'enabled', 'published'], true);
        }

        // The current API response has no status flag, so returned packages
        // are considered enabled.
        return true;
    }

    private function decodeJson(Response $response): array
    {
        try {
            return json_decode(
                ltrim($response->body(), "\xEF\xBB\xBF"),
                true,
                512,
                JSON_THROW_ON_ERROR,
            );
        } catch (JsonException $exception) {
            throw new RuntimeException('CrowDesk returned malformed JSON.', previous: $exception);
        }
    }
}
