<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Dress;
use Illuminate\Http\RedirectResponse;
use App\Http\Requests\SaveDressRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DressController extends Controller
{
    public function index()
    {
        Gate::authorize('viewAny', Dress::class);
        $dresses = Dress::with(['category', 'categories'])->latest()->paginate(10);
        return view('admin.dresses.index', compact('dresses'));
    }

    public function create()
    {
        Gate::authorize('create', Dress::class);
        return view('admin.dresses.form', [
            'dress' => new Dress(),
            'categories' => Category::orderBy('name')->get(),
            'originalPhoto' => null,
        ]);
    }

    public function store(SaveDressRequest $request): RedirectResponse
    {
        Gate::authorize('create', Dress::class);
        $data = $request->validated();
        $occasionIds = $data['additional_category_ids'] ?? [];
        unset($data['photo'], $data['restore_original'], $data['additional_category_ids'], $data['occasion_selection']);

        $newPath = $request->hasFile('photo') ? $this->storePhoto($request->file('photo')) : null;
        $data['image_url'] = $newPath;

        try {
            DB::transaction(function () use ($data, $occasionIds): void {
                $dress = Dress::create($data);
                $dress->categories()->sync(array_unique(array_merge([$dress->category_id], $occasionIds)));
            });
        } catch (\Throwable $e) {
            $this->removeFailedUpload($newPath);
            throw $e;
        }

        return redirect()->route('admin.dresses.index')->with('success', 'Dress created. Photo saved with the dress.');
    }

    public function edit(Dress $dress)
    {
        Gate::authorize('update', $dress);
        $dress->load('categories');
        return view('admin.dresses.form', [
            'dress' => $dress,
            'categories' => Category::orderBy('name')->get(),
            'originalPhoto' => $this->originalPhotoFor($dress),
        ]);
    }

    public function update(SaveDressRequest $request, Dress $dress): RedirectResponse
    {
        Gate::authorize('update', $dress);
        $data = $request->validated();
        $restoreOriginal = (bool) ($data['restore_original'] ?? false);
        $occasionIds = $data['additional_category_ids'] ?? [];
        $replaceOccasions = isset($data['occasion_selection']) || array_key_exists('additional_category_ids', $data);
        unset($data['photo'], $data['restore_original'], $data['additional_category_ids'], $data['occasion_selection']);

        if ($restoreOriginal && $request->hasFile('photo')) {
            throw ValidationException::withMessages([
                'photo' => 'Choose either a replacement photo or restore the original, not both.',
            ]);
        }

        $newPath = null;
        $photoChanged = false;

        if ($restoreOriginal) {
            $original = $this->originalPhotoFor($dress);
            if (!$original) {
                throw ValidationException::withMessages([
                    'restore_original' => 'No original studio photo is available for this dress.',
                ]);
            }
            $data['image_url'] = $original;
            $photoChanged = $dress->image_url !== $original;
        } elseif ($request->hasFile('photo')) {
            $newPath = $this->storePhoto($request->file('photo'));
            $data['image_url'] = $newPath;
            $photoChanged = true;
        }

        try {
            DB::transaction(function () use ($dress, $data, $photoChanged, $occasionIds, $replaceOccasions): void {
                $dress->update($data);
                if ($replaceOccasions) {
                    $dress->categories()->sync(array_unique(array_merge([$dress->category_id], $occasionIds)));
                }

                // A new real-garment photo invalidates any previous AI styling approval.
                // The candidate remains saved for the owner to review again.
                if ($photoChanged) {
                    $dress->modelPhoto()->update(['approved_at' => null, 'approved_by' => null]);
                }
            });
        } catch (\Throwable $e) {
            $this->removeFailedUpload($newPath);
            throw $e;
        }

        return redirect()->route('admin.dresses.edit', $dress)
            ->with('success', $photoChanged ? 'Dress and photo updated. The customer website now uses the new original photo.' : 'Dress updated. Existing photo kept.');
    }

    public function destroy(Dress $dress)
    {
        Gate::authorize('delete', $dress);
        if ($dress->rentals()->exists() || DB::table('borrow_dress_units')->where('dress_id', $dress->id)->exists()) {
            return back()->with('error', 'This dress has rental history or physical units. Deactivate it instead of deleting it.');
        }
        $dress->delete();
        return redirect()->route('admin.dresses.index')->with('success', 'Dress deleted.');
    }

    /** Preserve the 19 bundled original poster files; never overwrite or delete them. */
    private function originalPhotoFor(Dress $dress): ?string
    {
        $path = config('studio_original_dress_photos.'.$dress->slug);
        if (!is_string($path) || !str_starts_with($path, '/images/dresses/')) {
            return null;
        }
        return is_file(public_path(ltrim($path, '/'))) ? $path : null;
    }

    /** Store new uploads under randomized names and persist the path in dresses.image_url. */
    private function storePhoto(UploadedFile $photo): string
    {
        $directory = public_path('images/dresses/uploads');
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw ValidationException::withMessages(['photo' => 'Could not create the dress photo upload folder.']);
        }

        $extension = match ($photo->getMimeType()) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/jpeg' => 'jpg',
            default => throw ValidationException::withMessages(['photo' => 'Please choose a JPEG, PNG, or WebP photo.']),
        };

        $filename = Str::uuid().'.'.$extension;
        $photo->move($directory, $filename);

        return '/images/dresses/uploads/'.$filename;
    }

    private function removeFailedUpload(?string $path): void
    {
        if ($path && str_starts_with($path, '/images/dresses/uploads/')) {
            @unlink(public_path(ltrim($path, '/')));
        }
    }

}
