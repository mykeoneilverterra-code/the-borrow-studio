<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Dress;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Webdev3CategoryCrudTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $role, bool $active = true): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_admin' => true, 'borrow_role' => $role, 'borrow_active' => $active])->save();
        return $user;
    }

    public function test_owner_can_create_read_update_and_delete_empty_category(): void
    {
        $this->actingAs($this->admin('owner'));
        $this->get(route('admin.categories.create'))->assertOk();
        $this->post(route('admin.categories.store'), ['name' => '  Evening   Wear  '])->assertRedirect();
        $category = Category::where('slug', 'evening-wear')->firstOrFail();
        $this->assertSame('Evening Wear', $category->name);
        $this->get(route('admin.categories.show', $category))->assertOk()->assertSee('Evening Wear');
        $this->get(route('admin.categories.edit', $category))->assertOk();
        $this->put(route('admin.categories.update', $category), ['name' => 'Evening Gowns'])->assertRedirect();
        $this->assertDatabaseHas('categories', ['id' => $category->id, 'name' => 'Evening Gowns', 'slug' => 'evening-wear']);
        $this->delete(route('admin.categories.destroy', $category))->assertRedirect(route('admin.categories.index'));
        $this->assertModelMissing($category);
    }

    public function test_manager_can_manage_categories_and_invalid_input_is_rejected(): void
    {
        $this->actingAs($this->admin('manager'));
        $category = Category::create(['name' => 'Formal Wear', 'slug' => 'formal-wear']);
        foreach (['', 'Formal Wear', 'Formal-Wear', '!!!', str_repeat('x', 121)] as $name) {
            $this->from(route('admin.categories.create'))->post(route('admin.categories.store'), ['name' => $name])->assertSessionHasErrors('name');
        }
        $this->from(route('admin.categories.create'))->post(route('admin.categories.store'), ['name' => 'Formal Wear'])->assertSessionHasInput('name', 'Formal Wear');
        $this->put(route('admin.categories.update', $category), ['name' => 'Formal Wear'])->assertRedirect();
        $this->post(route('admin.categories.store'), ['name' => 'Cocktail'])->assertRedirect();
        $this->assertDatabaseHas('categories', ['name' => 'Cocktail', 'slug' => 'cocktail']);
    }

    public function test_staff_can_read_but_cannot_modify_categories(): void
    {
        $category = Category::create(['name' => 'Formal', 'slug' => 'formal']);
        $this->actingAs($this->admin('staff'));
        $this->get(route('admin.categories.index'))->assertOk()->assertDontSee('Add category');
        $this->get(route('admin.categories.show', $category))->assertOk();
        $this->get(route('admin.categories.create'))->assertForbidden();
        $this->get(route('admin.categories.edit', $category))->assertForbidden();
        $this->post(route('admin.categories.store'), ['name' => 'New'])->assertForbidden();
        $this->put(route('admin.categories.update', $category), ['name' => 'New'])->assertForbidden();
        $this->delete(route('admin.categories.destroy', $category))->assertForbidden();
        $this->assertDatabaseHas('categories', ['id' => $category->id, 'name' => 'Formal']);
    }

    public function test_guests_disabled_and_ordinary_accounts_cannot_access_categories(): void
    {
        $this->get(route('admin.categories.index'))->assertRedirect(route('admin.login'));
        $this->actingAs($this->admin('owner', false))->get(route('admin.categories.index'))->assertForbidden();
        $this->actingAs(User::factory()->create())->get(route('admin.categories.index'))->assertForbidden();
    }

    public function test_category_with_hidden_or_published_dresses_cannot_be_deleted(): void
    {
        $category = Category::create(['name' => 'Occasion', 'slug' => 'occasion']);
        $dress = Dress::factory()->create(['category_id' => $category->id, 'is_active' => false]);
        $this->actingAs($this->admin('owner'));
        $this->get(route('admin.categories.show', $category))->assertOk()->assertSee($dress->name);
        $this->from(route('admin.categories.show', $category))->delete(route('admin.categories.destroy', $category))->assertSessionHasErrors('category');
        $this->assertModelExists($category);
        $this->assertModelExists($dress);
    }

    public function test_search_and_pagination_work(): void
    {
        $this->actingAs($this->admin('manager'));
        for ($i = 1; $i <= 13; $i++) {
            Category::create(['name' => 'Sample Occasion '.$i, 'slug' => 'sample-occasion-'.$i]);
        }
        Category::create(['name' => 'Unrelated', 'slug' => 'unrelated']);
        $this->get(route('admin.categories.index', ['q' => 'Sample Occasion']))->assertOk()->assertSee('13 matching categories')->assertDontSee('Unrelated')->assertSee('Page 1 of 2');
        $this->get(route('admin.categories.index', ['q' => 'Sample Occasion', 'page' => 2]))->assertOk()->assertSee('Page 2 of 2');
    }
}
