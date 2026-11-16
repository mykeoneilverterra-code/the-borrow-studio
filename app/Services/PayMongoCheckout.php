<?php

namespace App\Services;

use App\Models\Rental;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class PayMongoCheckout
{
    private function key(): string
    {
        $key = (string) config('paymongo.secret_key');
        if (config('paymongo.test_mode') !== true || !str_starts_with($key, 'sk_test_')) {
            throw new RuntimeException('PayMongo test mode is not configured. Never use a live key here.');
        }
        return $key;
    }

    private function request()
    {
        return Http::withBasicAuth($this->key(), '')
            ->asJson()->acceptJson()->connectTimeout(5)->timeout(25);
    }

    /**
     * v1 intentionally used for a consistent create/retrieve/expire lifecycle.
     * PayMongo also offers v2, but this starter does not mix endpoint versions.
     */
    public function create(Rental $rental, string $successUrl, string $cancelUrl): array
    {
        $rental->loadMissing('dress');
        $amount = (int) round(((float) $rental->rental_total) * 100);
        if ($amount <= 0) throw new RuntimeException('Invalid rental amount.');

        $response = $this->request()->post(config('paymongo.base_url').'/v1/checkout_sessions', [
            'data' => ['attributes' => [
                'line_items' => [[
                    'name' => 'Dress reservation — '.$rental->dress->name,
                    'amount' => $amount,
                    'currency' => 'PHP',
                    'quantity' => 1,
                ]],
                'payment_method_types' => config('paymongo.methods'),
                'success_url' => $successUrl,
                'cancel_url' => $cancelUrl,
                'reference_number' => $rental->reference,
                'description' => 'Rental fee (3 days + extra days if selected). Refundable security deposit of PHP 1,000 due later before release.',
                'send_email_receipt' => false,
                'metadata' => ['booking_reference' => $rental->reference],
            ]],
        ]);

        if (!$response->successful()) {
            // A definitive 4xx validation rejection did not create a checkout.
            // A 5xx/timeout is ambiguous, so retain the hold for review.
            if ($response->status() >= 400 && $response->status() < 500) {
                throw new CheckoutRejected('PayMongo refused checkout setup (HTTP '.$response->status().').');
            }
            throw new RuntimeException('PayMongo checkout setup outcome is uncertain.');
        }
        $id = $response->json('data.id');
        $url = $response->json('data.attributes.checkout_url');
        $livemode = $response->json('data.attributes.livemode');
        if (!is_string($id) || !str_starts_with($id, 'cs_') ||
            !is_string($url) || !str_starts_with($url, 'https://checkout.paymongo.com/') ||
            $livemode === true) {
            throw new RuntimeException('Unexpected checkout response; review session before retrying.');
        }
        return ['id' => $id, 'url' => $url];
    }

    public function retrieve(string $id): array
    {
        $response = $this->request()->get(config('paymongo.base_url').'/v1/checkout_sessions/'.rawurlencode($id));
        if (!$response->successful()) throw new RuntimeException('Could not retrieve PayMongo checkout (HTTP '.$response->status().').');
        return (array) $response->json('data');
    }

    /** Never release a hold unless the provider confirms expiry. */
    public function expire(string $id): bool
    {
        $response = $this->request()->post(config('paymongo.base_url').'/v1/checkout_sessions/'.rawurlencode($id).'/expire', []);
        if ($response->successful()) return true;
        // Even if already expired, verify remote state before releasing.
        $session = $this->retrieve($id);
        $attributes = (array) ($session['attributes'] ?? []);
        if (($attributes['status'] ?? null) !== 'expired') return false;
        // Do not treat an expired session with a paid payment as releasable.
        foreach (($attributes['payments'] ?? []) as $payment) {
            $p = $payment['attributes'] ?? $payment;
            if (($p['status'] ?? null) === 'paid' || in_array(($p['status'] ?? null), ['pending','processing'], true)) return false;
        }
        return true;
    }
}
