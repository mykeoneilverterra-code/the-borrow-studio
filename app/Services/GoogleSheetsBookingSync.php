<?php

namespace App\Services;

use App\Models\Rental;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class GoogleSheetsBookingSync
{
    public function configured(): bool
    {
        $url = trim((string) config('google_sheets.webhook_url', ''));
        $secret = (string) config('google_sheets.webhook_secret', '');
        $parts = parse_url($url);

        return is_array($parts)
            && ($parts['scheme'] ?? '') === 'https'
            && ($parts['host'] ?? '') === 'script.google.com'
            && ! isset($parts['user']) && ! isset($parts['pass'])
            && ! isset($parts['port']) && ! isset($parts['query']) && ! isset($parts['fragment'])
            && preg_match('~^/macros/s/[A-Za-z0-9_-]+/exec$~D', $parts['path'] ?? '') === 1
            && trim($secret) !== '' && $secret !== 'your-private-secret';
    }

    // A separate read-only request. Never sends customer details or writes a booking.
    public function probe(): array
    {
        if (! $this->configured()) {
            return ['success' => false, 'status' => 'not_configured'];
        }

        try {
            $response = Http::asJson()->acceptJson()
                ->withOptions(['allow_redirects' => ['protocols' => ['https'], 'max' => 5]])
                ->connectTimeout(5)->timeout(15)
                ->post(trim((string) config('google_sheets.webhook_url')), [
                    'action' => 'health',
                    'secret' => (string) config('google_sheets.webhook_secret'),
                ]);

            if ($response->successful() && $response->json('success') === true
                && $response->json('action') === 'health'
                && is_int($response->json('monthly_tabs'))
                && $response->json('monthly_tabs') >= 0
                && is_int($response->json('base_year'))
                && $response->json('base_year') >= 2000
                && $response->json('base_year') <= 2100) {
                return [
                    'success' => true,
                    'status' => 'connected',
                    'http_status' => $response->status(),
                    'monthly_tabs' => $response->json('monthly_tabs'),
                    'base_year' => $response->json('base_year'),
                ];
            }

            $status = $response->json('error') === 'Unauthorized'
                ? 'unauthorized' : ($response->failed() ? 'http_error' : 'unconfirmed_response');
            return ['success' => false, 'status' => $status, 'http_status' => $response->status()];
        } catch (Throwable $e) {
            Log::warning('Google Sheets health check failed.', ['exception_type' => get_class($e)]);
            return ['success' => false, 'status' => 'network_error'];
        }
    }

    public function sync(Rental $rental): bool
    {
        $url = trim((string) config('google_sheets.webhook_url', ''));
        $secret = (string) config('google_sheets.webhook_secret', '');

        if (! $this->configured()) {
            Log::warning('Google Sheets booking sync: configuration is missing or invalid.', [
                'booking_reference' => $rental->reference,
            ]);
            return false;
        }

        $rental->loadMissing('dress');
        if (! $rental->dress) {
            Log::warning('Google Sheets booking sync: dress record missing.', [
                'booking_reference' => $rental->reference,
            ]);
            return false;
        }

        $status = str_replace('_', ' ', (string) $rental->status);
        $status = ucwords($status);
        $payment = $rental->payment_status ? ucfirst((string) $rental->payment_status) : '';
        $deposit = $rental->deposit_status
            ? ucwords(str_replace('_', ' ', (string) $rental->deposit_status))
            : '';

        $payload = [
            'secret' => $secret,
            'booking_id' => $rental->reference,
            'dress_name' => $rental->dress->name.' ('.$rental->dress->size.' / '.$rental->dress->color.')',
            'pickup_date' => $rental->start_date->format('Y-m-d'),
            'return_date' => $rental->return_date->format('Y-m-d'),
            'pickup_location' => $rental->delivery_address,
            'client_name' => $rental->customer_name,
            'gcash_number' => $rental->gcash_number,
            'rental_fee' => (float) $rental->rental_total,
            'security_deposit' => (float) $rental->security_deposit,
            'status' => $status,
            'booked' => in_array($rental->status, Rental::BLOCKING_STATUSES, true) ? 'Yes' : 'No',
            'payment_status' => $payment,
            'deposit_status' => $deposit,
            'remarks' => $rental->notes ?? '',
        ];

        try {
            $response = Http::asJson()
                ->acceptJson()
                ->withOptions(['allow_redirects' => true])
                ->connectTimeout(5)
                ->timeout(25)
                ->post($url, $payload);

            if ($response->successful() && $response->json('success') === true) {
                Log::info('Google Sheets booking sync succeeded.', [
                    'booking_reference' => $rental->reference,
                    'month_tab' => $response->json('sheet'),
                    'row' => $response->json('row'),
                    'already_exists' => $response->json('already_exists') === true,
                    'updated' => $response->json('updated') === true,
                ]);
                return true;
            }

            // Do not log full payload or remote response (contains sensitive information).
            Log::warning('Google Sheets booking sync did not succeed.', [
                'booking_reference' => $rental->reference,
                'http_status' => $response->status(),
                'response_type' => $response->header('Content-Type'),
                'remote_error_category' => $response->json('error') === 'Unauthorized'
                    ? 'unauthorized' : 'remote_error',
            ]);
        } catch (Throwable $e) {
            Log::warning('Google Sheets booking sync failed during network request.', [
                'booking_reference' => $rental->reference,
                'exception_type' => get_class($e),
            ]);
        }

        return false;
    }
}
