<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Dress;
use App\Models\Rental;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BookingReservationTest extends TestCase
{
    use RefreshDatabase;
    private Dress $dress;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('paymongo.test_mode', true);
        config()->set('paymongo.secret_key', 'sk_test_fake_secret_do_not_use');
        config()->set('paymongo.webhook_secret', 'test_webhook_secret');
        config()->set('google_sheets.webhook_url', 'https://script.google.com/macros/s/fake/exec');
        config()->set('google_sheets.webhook_secret', 'fake');
        Http::preventStrayRequests();
        Http::fake([
            'https://api.paymongo.com/*' => Http::response([
                'data' => [
                    'id' => 'cs_test_checkout_123',
                    'attributes' => [
                        'checkout_url' => 'https://checkout.paymongo.com/cs_test_checkout_123',
                        'livemode' => false,
                    ],
                ],
            ], 200),
            'https://script.google.com/*' => Http::response(['success' => true, 'sheet' => 'JANUARY', 'row' => 2], 200),
        ]);
        $category = Category::create(['name' => 'Test Formal', 'slug' => 'test-formal']);
        $this->dress = Dress::create([
            'category_id' => $category->id,
            'name' => 'Celeste Black', 'slug' => 'test-celeste-black',
            'size' => 'L', 'color' => 'Black', 'rental_price' => 500,
            'deposit' => 1000, 'is_active' => true, 'is_featured' => false,
        ]);
    }

    private function booking(array $changes = []): array
    {
        return array_merge([
            'dress_id' => $this->dress->id,
            'customer_name' => 'Test Customer',
            'delivery_address' => 'Sample Test Address',
            'phone' => '09123456789',
            'gcash_number' => '09123456789',
            'accept_terms' => '1',
            'start_date' => '2030-01-05', 'return_date' => '2030-01-07',
        ], $changes);
    }

    private function paidEvent(string $reference, int $amount = 50000): array
    {
        return ['data' => [
            'id' => 'evt_test_123', 'type' => 'event',
            'attributes' => [
                'type' => 'checkout_session.payment.paid',
                'livemode' => false,
                'data' => [
                    'id' => 'cs_test_checkout_123',
                    'attributes' => [
                        'reference_number' => $reference,
                        'payments' => [[
                            'id' => 'pay_test_123',
                            'attributes' => ['status' => 'paid', 'amount' => $amount, 'currency' => 'PHP'],
                        ]],
                    ],
                ],
            ],
        ]];
    }

    private function signedPost(array $event)
    {
        $raw = json_encode($event, JSON_UNESCAPED_SLASHES);
        $timestamp = (string) time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$raw, 'test_webhook_secret');
        return $this->call('POST', route('webhooks.paymongo'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_PAYMONGO_SIGNATURE' => 't='.$timestamp.',te='.$signature.',li=',
        ], $raw);
    }

    public function test_unpaid_booking_is_only_a_temporary_hold(): void
    {
        $this->post(route('booking.store'), $this->booking())
            ->assertRedirect('https://checkout.paymongo.com/cs_test_checkout_123');
        $rental = Rental::sole();
        $this->assertSame('pending_payment', $rental->status);
        $this->assertSame('unpaid', $rental->payment_status);
        $this->assertNull($rental->rental_paid_at);
        $this->assertSame('cs_test_checkout_123', $rental->paymongo_checkout_id);
    }

    public function test_date_overlap_is_blocked_while_payment_is_pending(): void
    {
        $this->post(route('booking.store'), $this->booking());
        $this->post(route('booking.store'), $this->booking([
            'start_date' => '2030-01-07', 'return_date' => '2030-01-10',
        ]))->assertSessionHasErrors('start_date');
        $this->assertSame(1, Rental::count());
    }

    public function test_verified_paid_webhook_reserves_once(): void
    {
        $this->post(route('booking.store'), $this->booking());
        $ref = Rental::sole()->reference;
        $event = $this->paidEvent($ref);
        $this->signedPost($event)->assertOk();
        $this->signedPost($event)->assertOk();
        $rental = Rental::sole();
        $this->assertSame('reserved', $rental->status);
        $this->assertSame('paid', $rental->payment_status);
        $this->assertSame('not_collected', $rental->deposit_status);
        $this->assertNotNull($rental->rental_paid_at);
    }

    public function test_wrong_amount_does_not_confirm_reservation(): void
    {
        $this->post(route('booking.store'), $this->booking());
        $this->signedPost($this->paidEvent(Rental::sole()->reference, 1000))->assertStatus(409);
        $this->assertSame('pending_payment', Rental::sole()->status);
    }

    public function test_three_days_cost_500_and_two_extra_days_cost_400_more(): void
    {
        $this->post(route('booking.store'), $this->booking([
            'start_date' => '2030-01-05', 'return_date' => '2030-01-09',
        ]))->assertRedirect();
        $rental = Rental::sole();
        $this->assertSame('900.00', $rental->rental_total);
        $this->assertSame('1000.00', $rental->security_deposit);
        $this->assertSame('pending_payment', $rental->status);
        $this->signedPost($this->paidEvent($rental->reference, 50000))->assertStatus(409);
        $this->assertSame('pending_payment', $rental->fresh()->status);
    }

    public function test_customer_must_accept_terms(): void
    {
        $this->post(route('booking.store'), $this->booking(['accept_terms' => '']))
            ->assertSessionHasErrors('accept_terms');
        $this->assertSame(0, Rental::count());
    }

    public function test_unsigned_webhook_is_rejected(): void
    {
        $this->post(route('booking.store'), $this->booking());
        $this->postJson(route('webhooks.paymongo'), $this->paidEvent(Rental::sole()->reference))
            ->assertUnauthorized();
        $this->assertSame('pending_payment', Rental::sole()->status);
    }
}
