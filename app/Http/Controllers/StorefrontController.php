<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Dress;
use Illuminate\Http\Request;

class StorefrontController extends Controller
{
    public function index(Request $request)
    {
        $categories = Category::orderBy('name')->get();
        $selected = $request->query('occasion');

        $dresses = Dress::with('category')
            ->where('is_active', true)
            ->when($selected, fn ($query) => $query->whereHas(
                'category', fn ($category) => $category->where('slug', $selected)
            ))
            ->orderBy('name')
            ->get();

        // The slideshow always uses all active dresses with local studio photos,
        // even when the customer filters the collection by occasion.
        $heroSlides = Dress::where('is_active', true)
            ->where('image_url', 'like', '/images/dresses/%')
            ->orderBy('name')
            ->get(['name', 'slug', 'size', 'color', 'image_url']);

        return view('storefront.index', compact('categories', 'selected', 'dresses', 'heroSlides'));
    }

    public function show(Dress $dress)
    {
        abort_unless($dress->is_active, 404);
        $dress->load('category');
        $related = Dress::where('is_active', true)
            ->where('category_id', $dress->category_id)
            ->whereKeyNot($dress->id)
            ->orderBy('name')
            ->limit(3)
            ->get();

        return view('storefront.show', compact('dress', 'related'));
    }
}
