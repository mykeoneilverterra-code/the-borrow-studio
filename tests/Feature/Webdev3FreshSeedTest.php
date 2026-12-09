<?php

namespace Tests\Feature;

use App\Models\Dress;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Webdev3FreshSeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_fresh_seed_uses_policy_prices_and_preserves_primary_occasions(): void
    {
        $this->seed(DatabaseSeeder::class);
        $dresses = Dress::with('categories')->get();
        $this->assertCount(19, $dresses);
        foreach ($dresses as $dress) {
            $this->assertEquals(config('borrow_terms.rental_fee'), $dress->rental_price);
            $this->assertEquals(config('borrow_terms.security_deposit'), $dress->deposit);
            $this->assertTrue($dress->categories->contains('id', $dress->category_id));
        }
        $dress = $dresses->first();
        $dress->update(['rental_price' => 650]);
        $this->seed(DatabaseSeeder::class);
        $this->assertEquals(650, $dress->fresh()->rental_price);
        $this->assertSame(19, Dress::count());
    }
}
