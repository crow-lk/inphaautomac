<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

class PayHereService
{
    public function mode(): string
    {
        return config('services.payhere.mode', 'link');
    }

    public function ensureConfigured(): void
    {
        if (! in_array($this->mode(), ['simulate', 'link'], true)) {
            throw ValidationException::withMessages(['payment' => 'Choose a supported SMS package payment mode.']);
        }
    }

    public function packageLink(array $package): string
    {
        $link = $package['payment_link'] ?? null;
        if (! is_string($link) || ! $this->validPaymentLink($link)) {
            throw ValidationException::withMessages(['payment' => 'This SMS package has no valid PayHere payment link. Contact CrowDesk.']);
        }

        return $link;
    }

    public function validPaymentLink(string $url): bool
    {
        $parts = parse_url($url);

        return is_array($parts)
            && ($parts['scheme'] ?? null) === 'https'
            && in_array(strtolower($parts['host'] ?? ''), ['payhere.lk', 'www.payhere.lk'], true)
            && preg_match('#^/pay/[A-Za-z0-9_-]+/?$#', $parts['path'] ?? '') === 1
            && ! isset($parts['user'])
            && ! isset($parts['pass']);
    }

    public function enabled(): bool
    {
        return true;
    }
}
