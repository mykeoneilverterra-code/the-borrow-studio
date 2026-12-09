<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Dress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BorrowCollectionExperienceTest extends TestCase
{
    use RefreshDatabase;

    private Category $wedding;
    private Category $gala;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wedding = Category::create(['name' => 'Wedding Guest', 'slug' => 'wedding-guest']);
        $this->gala = Category::create(['name' => 'Evening & Gala', 'slug' => 'evening-gala']);
    }

    private function dress(string $slug, string $size, string $color, int $price, Category $category): Dress
    {
        return Dress::create([
            'name' => 'Dress '.str_replace('-', ' ', $slug),
            'slug' => $slug,
            'category_id' => $category->id,
            'size' => $size, 'color' => $color,
            'image_url' => '/images/dresses/bella-sm-beige-01.png',
            'rental_price' => $price, 'deposit' => 1000,
            'is_active' => true, 'is_featured' => true,
        ]);
    }

    public function test_public_collection_shows_only_active_dresses_and_actual_prices(): void
    {
        $available = $this->dress('catalog-available', 'S-M', 'Beige', 700, $this->wedding);
        $inactive = $this->dress('catalog-hidden', 'L', 'Blue', 500, $this->gala);
        $inactive->update(['is_active' => false]);

        $this->get(route('collection.index'))
            ->assertOk()
            ->assertSee('REFINE YOUR SEARCH')
            ->assertSee($available->name)
            ->assertSee('₱700')
            ->assertDontSee($inactive->name);
    }

    public function test_collection_has_compact_photo_guide_and_original_image_frame(): void
    {
        $dress = $this->dress('catalog-photo', 'S-M', 'Beige', 500, $this->wedding);

        $this->get(route('collection.index'))
            ->assertOk()
            ->assertSee('About our dress photos')
            ->assertSee('ec-dress-photo--original')
            ->assertSee('ec-dress-backdrop')
            ->assertSee($dress->image_url);
    }

    public function test_size_color_and_occasion_filters_are_combined(): void
    {
        $one = $this->dress('catalog-beige-sm', 'S-M', 'Beige', 500, $this->wedding);
        $two = $this->dress('catalog-blue-sm', 'S-M', 'Blue', 500, $this->wedding);
        $three = $this->dress('catalog-beige-l', 'L', 'Beige', 500, $this->gala);

        $response = $this->get(route('collection.index', [
            'size' => ['S-M'], 'color' => 'Beige', 'occasion' => 'wedding-guest',
        ]));
        $response->assertOk()->assertSee($one->name)
            ->assertDontSee($two->name)->assertDontSee($three->name);
    }

    public function test_sort_orders_the_results_without_changing_rental_prices(): void
    {
        $this->dress('catalog-expensive', 'L', 'Black', 900, $this->gala);
        $this->dress('catalog-affordable', 'S-M', 'Cream', 500, $this->wedding);

        $this->get(route('collection.index', ['sort' => 'price_asc']))
            ->assertOk()
            ->assertSeeInOrder(['Dress catalog affordable', 'Dress catalog expensive']);
    }

    public function test_collection_preserves_public_booking_detail_route(): void
    {
        $dress = $this->dress('catalog-detail', 'S-M', 'Beige', 500, $this->wedding);
        $this->get(route('collection.index'))
            ->assertOk()
            ->assertSee(route('dresses.show', $dress->slug));
    }
}
