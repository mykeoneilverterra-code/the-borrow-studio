<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Dress;
use App\Models\DressModelPhoto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BorrowModelPhotoReviewTest extends TestCase
{
    use RefreshDatabase;

    protected function makeDress(): Dress
    {
        $category = Category::create(['name' => 'Evening & Gala', 'slug' => 'evening-gala']);
        return Dress::create([
            'name' => 'Bella — Beige (S-M)', 'slug' => 'bella-s-m-beige',
            'category_id' => $category->id, 'size' => 'S-M', 'color' => 'Beige',
            'image_url' => '/images/dresses/bella-sm-beige-01.png',
            'rental_price' => 500, 'deposit' => 1000,
            'is_active' => true, 'is_featured' => true,
        ]);
    }

    protected function makeAdmin(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_admin' => true, 'borrow_role' => $role, 'borrow_active' => true])->save();
        return $user;
    }

    public function test_unapproved_and_missing_model_photos_never_replace_original_public_image(): void
    {
        $dress = $this->makeDress();
        DressModelPhoto::create(['dress_id' => $dress->id, 'image_path' => 'images/model-looks/nonexistent.jpg']);
        $this->get(route('collection.index'))->assertOk()->assertSee('/images/dresses/bella-sm-beige-01.png');
    }

    public function test_non_owner_cannot_upload_or_approve_photos(): void
    {
        $dress = $this->makeDress();
        $this->actingAs($this->makeAdmin('staff'))
            ->post(route('admin.studio.model-photos.upload', $dress), [])->assertForbidden();
        $this->post(route('admin.studio.model-photos.decision', $dress), ['approve' => '1', 'checked' => '1'])->assertForbidden();
    }

    public function test_owner_can_review_board_and_cannot_approve_without_confirmation(): void
    {
        $dress = $this->makeDress();
        $this->actingAs($this->makeAdmin('owner'))->get(route('admin.studio.model-photos'))
            ->assertOk()->assertSee('ORIGINAL GARMENT')->assertSee($dress->name);
        $this->post(route('admin.studio.model-photos.decision', $dress), ['approve' => '1'])
            ->assertSessionHasErrors();
    }


    public function test_owner_may_stage_bella_draft_then_approve_or_withdraw_public_preview(): void
    {
        $dress = $this->makeDress();
        $this->actingAs($this->makeAdmin('owner'));

        $this->post(route('admin.studio.model-photos.stage-draft', $dress))->assertRedirect();
        $this->assertNull($dress->fresh()->modelPhoto?->approved_at);
        $this->get(route('collection.index'))->assertOk()
            ->assertSee('/images/dresses/bella-sm-beige-01.png')
            ->assertDontSee('AI MODEL PREVIEW');

        $this->post(route('admin.studio.model-photos.decision', $dress), [
            'approve' => '1', 'checked' => '1',
        ])->assertRedirect();
        $this->get(route('collection.index'))->assertOk()
            ->assertSee('images/model-looks/bella-s-m-beige.webp')
            ->assertSee('AI MODEL PREVIEW');

        $this->post(route('admin.studio.model-photos.decision', $dress), [
            'approve' => '0',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->get(route('collection.index'))->assertOk()
            ->assertSee('/images/dresses/bella-sm-beige-01.png')
            ->assertDontSee('AI MODEL PREVIEW');
    }

    public function test_model_photo_requires_real_approved_file_to_be_public(): void
    {
        $dress = $this->makeDress();
        $photo = DressModelPhoto::create([
            'dress_id' => $dress->id,
            'image_path' => 'images/model-looks/missing-photo.webp',
            'approved_at' => now(),
        ]);
        $this->assertFalse($photo->isPubliclyApproved());
        $this->get(route('collection.index'))->assertOk()
            ->assertSee('/images/dresses/bella-sm-beige-01.png');
    }
}
