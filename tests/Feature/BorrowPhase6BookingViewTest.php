<?php

namespace Tests\Feature;

use Tests\TestCase;

class BorrowPhase6BookingViewTest extends TestCase
{
    public function test_booking_page_retains_existing_form_and_loads_phase_six_experience(): void
    {
        $view = file_get_contents(resource_path('views/storefront/show.blade.php'));
        $partial = file_get_contents(resource_path('views/storefront/partials/phase6-booking-experience.blade.php'));

        $this->assertStringContainsString("@include('storefront.partials.phase6-booking-experience')", $view);
        $this->assertStringContainsString("name=\"start_date\"", $view);
        $this->assertStringContainsString("name=\"return_date\"", $view);
        $this->assertStringContainsString("route('booking.store')", $view);
        $this->assertStringContainsString('id="tbs6-summary"', $partial);
        $this->assertStringContainsString('id="tbs6-review"', $partial);
        $this->assertStringContainsString("config('borrow_terms.extra_day_fee'", $partial);
        $this->assertStringContainsString('deposit must also be received', $partial);
    }

    public function test_phase_six_assets_preserve_server_authority(): void
    {
        $js = file_get_contents(public_path('js/borrow-phase6-booking.js'));
        $css = file_get_contents(public_path('css/borrow-phase6-booking.css'));

        $this->assertStringContainsString('form.requestSubmit(submit)', $js);
        $this->assertStringContainsString('quoteForDays', $js);
        $this->assertStringContainsString('.tbs6-summary', $css);
        $this->assertStringNotContainsString('payment_status', $js);
    }
}
