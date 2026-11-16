<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Dress;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DressController extends Controller
{
    public function index()
    {
        $dresses = Dress::with('category')->latest()->paginate(10);
        return view('admin.dresses.index', compact('dresses'));
    }

    public function create()
    {
        return view('admin.dresses.form', ['dress' => new Dress(), 'categories' => Category::orderBy('name')->get()]);
    }

    public function store(Request $request)
    {
        Dress::create($this->validated($request));
        return redirect()->route('admin.dresses.index')->with('success', 'Dress created.');
    }

    public function edit(Dress $dress)
    {
        return view('admin.dresses.form', ['dress' => $dress, 'categories' => Category::orderBy('name')->get()]);
    }

    public function update(Request $request, Dress $dress)
    {
        $dress->update($this->validated($request, $dress));
        return redirect()->route('admin.dresses.index')->with('success', 'Dress updated.');
    }

    public function destroy(Dress $dress)
    {
        if ($dress->rentals()->exists()) {
            return back()->with('error', 'This dress has rental history. Deactivate it instead of deleting it.');
        }
        $dress->delete();
        return redirect()->route('admin.dresses.index')->with('success', 'Dress deleted.');
    }

    private function validated(Request $request, ?Dress $dress = null): array
    {
        return $request->validate([
            'category_id' => 'required|exists:categories,id',
            'name' => 'required|string|max:255',
            'slug' => ['required', 'alpha_dash', 'max:255', Rule::unique('dresses', 'slug')->ignore($dress?->id)],
            'size' => 'required|string|max:20',
            'color' => 'required|string|max:50',
            'description' => 'nullable|string|max:2000',
            'image_url' => ['nullable', 'string', 'max:2048', 'regex:/^\/images\/dresses\/[A-Za-z0-9._-]+\.(?:png|jpg|jpeg|webp)$/i'],
            'rental_price' => 'required|numeric|min:0|max:9999999',
            'deposit' => 'required|numeric|min:0|max:9999999',
            'is_active' => 'required|boolean',
            'is_featured' => 'required|boolean',
        ]);
    }
}
