<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Dress;
use App\Models\DressModelPhoto;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Illuminate\Validation\ValidationException;

class ModelPhotoController extends Controller
{
    public function index(): View
    {
        $dresses = Dress::with('modelPhoto')->orderBy('name')->get();
        $approved = $dresses->filter(fn ($dress) => $dress->modelPhoto?->isPubliclyApproved())->count();
        return view('admin.studio.model-photos', compact('dresses', 'approved'));
    }

    public function upload(Request $request, Dress $dress): RedirectResponse
    {
        $this->ensureOwner($request);
        $request->validate([
            'image' => ['required', 'image', 'mimes:jpeg,jpg,png,webp', 'max:6144', 'dimensions:min_width=600,min_height=750'],
        ]);

        $dir = public_path('images/model-looks');
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw ValidationException::withMessages(['image' => 'Could not create model photo storage.']);
        }
        $image = $request->file('image');
        $extension = match ($image->getMimeType()) {
            'image/png' => 'png', 'image/webp' => 'webp', default => 'jpg',
        };
        $filename = $dress->id.'-'.Str::uuid().'.'.$extension;
        $image->move($dir, $filename);
        $path = 'images/model-looks/'.$filename;
        $old = $dress->modelPhoto?->image_path;

        try {
            DressModelPhoto::updateOrCreate(['dress_id' => $dress->id], [
                'image_path' => $path,
                'approved_at' => null,
                'approved_by' => null,
            ]);
        } catch (\Throwable $e) {
            @unlink(public_path($path));
            throw $e;
        }

        // No old candidate is deleted: it may be needed for recovery.
        // A new upload ALWAYS revokes prior approval until visually checked.
        return back()->with('success', 'Model candidate uploaded. Review it against the original, then approve. Previous approval, if any, was reset.');
    }

    /** Move a bundled, still-unapproved draft into the owner review queue. */
    public function stageDraft(Request $request, Dress $dress): RedirectResponse
    {
        $this->ensureOwner($request);
        $path = 'images/model-looks/'.$dress->slug.'.webp';
        if (!is_file(public_path($path))) {
            throw ValidationException::withMessages(['image' => 'No draft model image is available for this dress.']);
        }
        DressModelPhoto::updateOrCreate(['dress_id' => $dress->id], [
            'image_path' => $path,
            'approved_at' => null,
            'approved_by' => null,
        ]);
        return back()->with('success', 'Sample staged for visual review. It is not approved for public use.');
    }

    public function decision(Request $request, Dress $dress): RedirectResponse
    {
        $this->ensureOwner($request);
        // Confirm garment review for approvals only; withdrawing must never require a checkbox.
        $approving = $request->input('approve') === '1';
        $data = $request->validate([
            'approve' => ['required', 'in:0,1'],
            'checked' => $approving ? ['required', 'accepted'] : ['nullable'],
        ]);
        $photo = $dress->modelPhoto;
        if (!$photo || !str_starts_with($photo->image_path, 'images/model-looks/')
            || str_contains($photo->image_path, '..') || !is_file(public_path($photo->image_path))) {
            throw ValidationException::withMessages(['image' => 'Please upload a valid model photo first.']);
        }
        $approve = $data['approve'] === '1';
        $photo->update([
            'approved_at' => $approve ? now() : null,
            'approved_by' => $approve ? $request->user('web')->id : null,
        ]);
        return back()->with('success', $approve ? 'Approved model styling preview for '.$dress->name.'.' : 'Model photo removed from public display for '.$dress->name.'.');
    }

    private function ensureOwner(Request $request): void
    {
        abort_unless($request->user('web')?->borrow_role === 'owner', 403);
    }
}
