<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Dress;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Webdev3ManyToManyTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): User
    {
        return User::factory()->create(['is_admin' => true, 'borrow_role' => 'owner', 'borrow_active' => true]);
    }

    private function occasion(string $slug): Category
    {
        return Category::create(['name' => ucfirst($slug), 'slug' => $slug]);
    }

    private function payload(Dress $dress): array
    {
        return array_merge($dress->only(['name', 'slug', 'category_id', 'size', 'color', 'description', 'rental_price', 'deposit']), [
            'is_active' => (int) $dress->is_active,
            'is_featured' => (int) $dress->is_featured,
            'occasion_selection' => '1',
        ]);
    }

    public function test_primary_category_is_synced_for_factory_dresses(): void
    {
        $dress = Dress::factory()->create();
        $this->assertDatabaseHas('category_dress', ['dress_id' => $dress->id, 'category_id' => $dress->category_id]);
        $this->assertTrue($dress->category->occasionDresses()->where('dresses.id', $dress->id)->exists());
    }

    public function test_owner_can_create_dress_with_multiple_occasions(): void
    {
        $dress = Dress::factory()->make();
        $extra = $this->occasion('extra');
        $this->actingAs($this->owner())->post(route('admin.dresses.store'), $this->payload($dress) + ['additional_category_ids' => [$extra->id]])->assertRedirect();
        $created = Dress::where('slug', $dress->slug)->firstOrFail();
        $this->assertEqualsCanonicalizing([$dress->category_id, $extra->id], $created->categories()->pluck('categories.id')->all());
    }

    public function test_update_can_add_and_remove_occasions_without_removing_primary(): void
    {
        $dress = Dress::factory()->create();
        $extra = $this->occasion('extra');
        $this->actingAs($this->owner());
        $this->put(route('admin.dresses.update', $dress), $this->payload($dress) + ['additional_category_ids' => [$extra->id, $dress->category_id]])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(2, $dress->categories()->count());
        $this->put(route('admin.dresses.update', $dress), $this->payload($dress))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertEquals([$dress->category_id], $dress->categories()->pluck('categories.id')->all());
    }

    public function test_public_filters_include_additional_categories_but_hide_inactive_dresses(): void
    {
        $extra = $this->occasion('extra');
        $visible = Dress::factory()->create(['is_active' => true]);
        $hidden = Dress::factory()->create(['is_active' => false]);
        $visible->categories()->attach($extra->id);
        $hidden->categories()->attach($extra->id);
        foreach (['home', 'collection.index'] as $route) {
            $this->get(route($route, ['occasion' => $extra->slug]))->assertOk()->assertViewHas('dresses', fn ($dresses) => $dresses->pluck('id')->all() === [$visible->id]);
        }
    }

    public function test_additional_category_cannot_be_deleted_while_assigned(): void
    {
        $extra = $this->occasion('extra');
        $dress = Dress::factory()->create(['is_active' => false]);
        $dress->categories()->attach($extra->id);
        $this->actingAs($this->owner());
        $this->get(route('admin.categories.show', $extra))->assertOk()->assertSee($dress->name);
        $this->from(route('admin.categories.show', $extra))->delete(route('admin.categories.destroy', $extra))->assertSessionHasErrors('category');
        $this->assertModelExists($extra);
    }

    public function test_invalid_additional_category_is_rejected(): void
    {
        $dress = Dress::factory()->create();
        $this->actingAs($this->owner())->put(route('admin.dresses.update', $dress), $this->payload($dress) + ['additional_category_ids' => [99999999]])->assertSessionHasErrors('additional_category_ids.0');
        $this->assertSame(1, $dress->categories()->count());
    }
}
