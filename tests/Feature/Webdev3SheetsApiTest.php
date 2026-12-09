<?php

namespace Tests\Feature;

use App\Models\Dress;
use App\Models\Rental;
use App\Models\User;
use App\Services\GoogleSheetsBookingSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Webdev3SheetsApiTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://script.google.com/macros/s/demo-test-deployment/exec';
    private const SECRET = 'dummy-test-secret-only';

    protected function setUp(): void
    {
        parent::setUp();
        config(['google_sheets.webhook_url' => self::URL, 'google_sheets.webhook_secret' => self::SECRET]);
        Http::preventStrayRequests();
    }

    private function service(): GoogleSheetsBookingSync
    {
        return app(GoogleSheetsBookingSync::class);
    }

    private function response(): array
    {
        return ['success' => true, 'action' => 'health', 'monthly_tabs' => 12, 'base_year' => 2026];
    }

    private function userFor(string $role, bool $active = true): User
    {
        return User::factory()->create(['is_admin' => true, 'borrow_role' => $role, 'borrow_active' => $active]);
    }

    public function test_health_sends_only_secret_and_action_and_returns_safe_metadata(): void
    {
        Http::fake([self::URL => Http::response($this->response() + ['unexpected' => 'private-value'])]);
        $result = $this->service()->probe();
        $this->assertSame(['success' => true, 'status' => 'connected', 'http_status' => 200, 'monthly_tabs' => 12, 'base_year' => 2026], $result);
        Http::assertSent(fn (Request $request) => $request->method() === 'POST' && $request->url() === self::URL && $request->data() === ['action' => 'health', 'secret' => self::SECRET]);
        Http::assertSentCount(1);
    }

    public function test_invalid_configuration_never_sends_request(): void
    {
        Http::fake();
        foreach (['', 'http://script.google.com/macros/s/test/exec', 'https://example.test/macros/s/test/exec', self::URL.'?secret=bad'] as $url) {
            config(['google_sheets.webhook_url' => $url]);
            $this->assertSame('not_configured', $this->service()->probe()['status']);
        }
        config(['google_sheets.webhook_url' => self::URL, 'google_sheets.webhook_secret' => 'your-private-secret']);
        $this->assertSame('not_configured', $this->service()->probe()['status']);
        Http::assertNothingSent();
    }

    public function test_unauthorized_http_errors_and_non_health_responses_are_not_success(): void
    {
        Http::fake([self::URL => Http::sequence()
            ->push(['success' => false, 'error' => 'Unauthorized'], 200)
            ->push(['error' => 'private error'], 503)
            ->push(['success' => true], 200)
            ->push('<html>Login</html>', 200)]);
        foreach (['unauthorized', 'http_error', 'unconfirmed_response', 'unconfirmed_response'] as $status) {
            $result = $this->service()->probe();
            $this->assertFalse($result['success']);
            $this->assertSame($status, $result['status']);
            $this->assertArrayNotHasKey('error', $result);
        }
    }

    public function test_connection_failure_is_handled_without_throwing(): void
    {
        Http::fake([self::URL => Http::failedConnection()]);
        $this->assertSame(['success' => false, 'status' => 'network_error'], $this->service()->probe());
    }

    public function test_only_active_owner_and_manager_can_run_health_check(): void
    {
        Http::fake([self::URL => Http::response($this->response())]);
        $route = route('admin.studio.settings.sheets-check');
        $this->post($route)->assertRedirect(route('admin.login'));
        foreach ([$this->userFor('staff'), $this->userFor('owner', false)] as $user) {
            $this->actingAs($user)->post($route)->assertForbidden();
        }
        Http::assertNothingSent();
        foreach (['owner', 'manager'] as $role) {
            $this->actingAs($this->userFor($role))->followingRedirects()->post($route)
                ->assertOk()->assertSee('Connected — Google Sheets confirmed access')
                ->assertSee('Monthly booking tabs')->assertDontSee(self::SECRET)->assertDontSee(self::URL);
        }
        Http::assertSentCount(2);
    }

    public function test_command_prints_sanitized_result_and_correct_exit_status(): void
    {
        Http::fake([self::URL => Http::sequence()->push($this->response())->push(['success'=>false, 'error'=>'Unauthorized'])]);
        $this->artisan('borrow:sheets-check')->assertExitCode(0);
        $this->artisan('borrow:sheets-check')->assertExitCode(1);
    }

    public function test_existing_booking_payload_and_failure_behavior_are_preserved(): void
    {
        Http::fake([self::URL => Http::sequence()->push(['success' => true, 'sheet' => 'DECEMBER', 'row' => 2])->push(['success' => false], 503)]);
        $dress = Dress::factory()->create();
        $rental = new Rental([
            'reference'=>'TBR-DEMO', 'customer_name'=>'Demo Customer', 'delivery_address'=>'Demo Address',
            'gcash_number'=>'09000000000', 'start_date'=>'2026-12-10', 'return_date'=>'2026-12-12',
            'rental_total'=>500, 'security_deposit'=>1000, 'status'=>'pending', 'payment_status'=>'unpaid',
            'deposit_status'=>'not_collected',
        ]);
        $rental->setRelation('dress', $dress);
        $this->assertTrue($this->service()->sync($rental));
        $this->assertFalse($this->service()->sync($rental));
        Http::assertSent(fn (Request $request) => $request['booking_id'] === 'TBR-DEMO' && $request['secret'] === self::SECRET && (float) $request['rental_fee'] === 500.0 && !isset($request['action']));
        $this->assertSame('pending', $rental->status);
    }
}
