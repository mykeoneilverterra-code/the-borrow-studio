<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Dress;
use App\Models\DressModelPhoto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class BorrowDressPhotoUploadTest extends TestCase
{
    use RefreshDatabase;

    private function makeAdmin(string $role = 'owner'): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_admin' => true, 'borrow_role' => $role, 'borrow_active' => true])->save();
        return $user;
    }

    private function makeDress(): Dress
    {
        $category = Category::create(['name' => 'Wedding Guest', 'slug' => 'wedding-guest']);
        return Dress::create([
            'category_id' => $category->id,
            'name' => 'Bella — Beige (S-M)', 'slug' => 'bella-s-m-beige',
            'size' => 'S-M', 'color' => 'Beige',
            'image_url' => '/images/dresses/bella-sm-beige-01.png',
            'rental_price' => 500, 'deposit' => 1000,
            'is_active' => true, 'is_featured' => true,
        ]);
    }

    /** Uses the real bundled PNG fixture; works on PHP installations without GD. */
    private function validPhoto(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            'new-dress-photo.png',
            file_get_contents(public_path('images/dresses/bella-sm-beige-01.png'))
        );
    }

    private function payload(Dress $dress): array
    {
        return [
            'category_id' => $dress->category_id,
            'name' => $dress->name, 'slug' => $dress->slug,
            'size' => $dress->size, 'color' => $dress->color,
            'description' => 'A beautiful rental dress.',
            'rental_price' => '500', 'deposit' => '1000',
            'is_active' => '1', 'is_featured' => '1',
        ];
    }

    public function test_owner_can_upload_photo_without_manual_path_and_customer_sees_it(): void
    {
        $dress = $this->makeDress();
        $this->actingAs($this->makeAdmin());

        $this->get(route('admin.dresses.edit', $dress))
            ->assertOk()->assertSee('CHOOSE REPLACEMENT PHOTO')
            ->assertSee('enctype="multipart/form-data"', false);

        $this->put(route('admin.dresses.update', $dress), $this->payload($dress) + [
            'photo' => $this->validPhoto(),
        ])->assertRedirect(route('admin.dresses.edit', $dress));

        $path = $dress->fresh()->image_url;
        $this->assertMatchesRegularExpression('#^/images/dresses/uploads/[a-f0-9-]+\.png$#', $path);
        $this->assertFileExists(public_path(ltrim($path, '/')));
        $this->assertFileExists(public_path('images/dresses/bella-sm-beige-01.png'));
        $this->get(route('collection.index'))->assertOk()->assertSee($path);
        $this->get(route('dresses.show', $dress->slug))->assertOk()->assertSee($path);

        // No irreversible file deletion: the upload may be needed for recovery.
        @unlink(public_path(ltrim($path, '/')));
    }

    public function test_saving_without_new_photo_keeps_the_current_image(): void
    {
        $dress = $this->makeDress();
        $this->actingAs($this->makeAdmin('manager'));
        $this->put(route('admin.dresses.update', $dress), $this->payload($dress))
            ->assertRedirect();
        $this->assertSame('/images/dresses/bella-sm-beige-01.png', $dress->fresh()->image_url);
    }

    public function test_owner_can_restore_bundled_original_after_a_replacement(): void
    {
        $dress = $this->makeDress();
        $dress->update(['image_url' => '/images/dresses/uploads/old-sample.png']);
        $this->actingAs($this->makeAdmin());

        $this->get(route('admin.dresses.edit', $dress))->assertOk()
            ->assertSee('Restore the original studio poster');
        $this->put(route('admin.dresses.update', $dress), $this->payload($dress) + [
            'restore_original' => '1',
        ])->assertRedirect();
        $this->assertSame('/images/dresses/bella-sm-beige-01.png', $dress->fresh()->image_url);
    }

    public function test_new_main_photo_clears_prior_model_preview_approval(): void
    {
        $dress = $this->makeDress();
        DressModelPhoto::create([
            'dress_id' => $dress->id,
            'image_path' => 'images/model-looks/bella-s-m-beige.webp',
            'approved_at' => now(),
        ]);
        $this->actingAs($this->makeAdmin());
        $this->put(route('admin.dresses.update', $dress), $this->payload($dress) + [
            'restore_original' => '1',
        ])->assertRedirect();
        // Restoring an already-current original does not change the main photo.
        $this->assertNotNull($dress->modelPhoto()->first()->approved_at);

        $dress->update(['image_url' => '/images/dresses/uploads/old-sample.png']);
        $this->put(route('admin.dresses.update', $dress), $this->payload($dress) + [
            'restore_original' => '1',
        ])->assertRedirect();
        $this->assertNull($dress->modelPhoto()->first()->approved_at);
    }

    public function test_staff_cannot_change_dress_photos_and_non_images_are_rejected(): void
    {
        $dress = $this->makeDress();
        $payload = $this->payload($dress) + [
            'photo' => UploadedFile::fake()->createWithContent('bad.png', 'not a real image'),
        ];
        $this->actingAs($this->makeAdmin('staff'))->put(route('admin.dresses.update', $dress), $payload)
            ->assertForbidden();
        $this->actingAs($this->makeAdmin('owner'))->put(route('admin.dresses.update', $dress), $payload)
            ->assertSessionHasErrors('photo');
        $this->assertSame('/images/dresses/bella-sm-beige-01.png', $dress->fresh()->image_url);
    }

    public function test_new_dress_can_be_created_with_photo_and_no_manual_path(): void
    {
        $existing = $this->makeDress();
        $this->actingAs($this->makeAdmin());
        $this->post(route('admin.dresses.store'), [
            'category_id' => $existing->category_id,
            'name' => 'New Dress — Ivory (M)',
            'slug' => 'new-dress-ivory-m',
            'size' => 'M', 'color' => 'Ivory',
            'rental_price' => 500, 'deposit' => 1000,
            'is_active' => 1, 'is_featured' => 0,
            'photo' => $this->validPhoto(),
        ])->assertRedirect(route('admin.dresses.index'));

        $created = Dress::where('slug', 'new-dress-ivory-m')->firstOrFail();
        $this->assertStringStartsWith('/images/dresses/uploads/', $created->image_url);
        @unlink(public_path(ltrim($created->image_url, '/')));
    }
}
