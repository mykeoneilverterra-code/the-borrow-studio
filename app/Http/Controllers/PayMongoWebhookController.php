<?php

namespace App\Http\Controllers;

use App\Models\Dress;
use App\Models\Rental;
use App\Services\GoogleSheetsBookingSync;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PayMongoWebhookController extends Controller
{
    public function __invoke(Request $request, GoogleSheetsBookingSync $sheets)
    {
        $secret = (string) config('paymongo.webhook_secret');
        $header = (string) $request->header('Paymongo-Signature', '');
        $pieces = [];
        foreach (explode(',', $header) as $part) {
            $kv = explode('=', trim($part), 2);
            if (count($kv) === 2) $pieces[$kv[0]] = $kv[1];
        }
        $timestamp = $pieces['t'] ?? null;
        $sent = $pieces['te'] ?? null;
        if (!$secret || config('paymongo.test_mode') !== true ||
            !ctype_digit((string) $timestamp) || !is_string($sent) ||
            abs(time() - (int) $timestamp) > 300 ||
            !hash_equals(hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $secret), $sent)) {
            return response()->json(['error' => 'Invalid webhook signature'], 401);
        }

        $event = $request->json()->all();
        if (data_get($event, 'data.attributes.type') !== 'checkout_session.payment.paid') {
            return response()->json(['received' => true]);
        }
        if (data_get($event, 'data.attributes.livemode') !== false) {
            return response()->json(['error' => 'Live event rejected'], 400);
        }

        $resource = data_get($event, 'data.attributes.data', []);
        $sessionId = data_get($resource, 'id');
        $reference = data_get($resource, 'attributes.reference_number');
        $payments = data_get($resource, 'attributes.payments', []);
        $paid = collect(is_array($payments) ? $payments : [])->first(function ($payment) {
            return data_get($payment, 'attributes.status', data_get($payment, 'status')) === 'paid';
        });
        $amount = data_get($paid, 'attributes.amount', data_get($paid, 'amount'));
        $currency = data_get($paid, 'attributes.currency', data_get($paid, 'currency'));
        $paymentId = data_get($paid, 'id');

        if (!is_string($sessionId) || !is_string($reference) || !$paid ||
            !is_numeric($amount) || $currency !== 'PHP' || !is_string($paymentId)) {
            return response()->json(['error' => 'Paid payment information missing'], 422);
        }

        $result = DB::transaction(function () use ($sessionId, $reference, $paymentId, $amount, $event) {
            $parent = Rental::query()->where('reference', $reference)->first();
            if (!$parent || $parent->paymongo_checkout_id !== $sessionId) return 'mismatch';

            // Lock dress before rental, matching reservation creation lock order.
            Dress::query()->whereKey($parent->dress_id)->lockForUpdate()->firstOrFail();
            $rental = Rental::query()->whereKey($parent->id)->lockForUpdate()->firstOrFail();
            if ($rental->paymongo_checkout_id !== $sessionId) return 'mismatch';
            if ((int) $amount !== (int) round(((float) $rental->rental_total) * 100)) return 'amount_mismatch';

            if ($rental->rental_paid_at) {
                return $rental->paymongo_payment_id === $paymentId ? 'already_paid' : 'mismatch';
            }
            if (!in_array($rental->status, ['pending_payment', 'payment_review'], true)) {
                return 'manual_review';
            }
            // The hold has protected these dates. Never confirm if an
            // administrator inserted an overlapping booking separately.
            $collision = Rental::query()->where('dress_id', $rental->dress_id)
                ->where('id', '!=', $rental->id)
                ->whereIn('status', Rental::BLOCKING_STATUSES)
                ->whereDate('start_date', '<=', $rental->return_date->format('Y-m-d'))
                ->whereDate('return_date', '>=', $rental->start_date->format('Y-m-d'))
                ->exists();
            if ($collision) return 'manual_review';

            $rental->update([
                'status' => 'reserved',
                'payment_status' => 'paid',
                'deposit_status' => 'not_collected',
                'rental_paid_at' => now(),
                'paymongo_payment_id' => $paymentId,
                'paymongo_event_id' => data_get($event, 'data.id'),
            ]);
            return 'paid';
        }, 3);

        if (in_array($result, ['paid', 'already_paid'], true)) {
            $rental = Rental::with('dress')->where('reference', $reference)->first();
            if ($rental) $sheets->sync($rental); // MySQL still succeeds if Sheets is down.
            return response()->json(['received' => true]);
        }
        Log::warning('PayMongo payment requires manual reconciliation.', [
            'reference' => $reference, 'reason' => $result,
        ]);
        return response()->json(['error' => 'Payment needs review'], 409);
    }
}
