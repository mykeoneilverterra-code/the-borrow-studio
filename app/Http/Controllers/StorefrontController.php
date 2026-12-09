<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Dress;
use App\Services\DressAvailability;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class StorefrontController extends Controller
{
    public function index(Request $request)
    {
        $categories = Category::orderBy('name')->get();
        $selected = $request->query('occasion');

        $dresses = Dress::with(['category', 'categories'])
            ->where('is_active', true)
            ->when($selected, fn ($query) => $query->whereHas(
                'categories', fn ($category) => $category->where('categories.slug', $selected)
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

    /** The editorial Collection page. All filters use actual published inventory fields. */
    public function collection(Request $request)
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:80'],
            'size' => ['nullable', 'array', 'max:12'],
            'size.*' => ['string', 'max:30'],
            'color' => ['nullable', 'string', 'max:40'],
            'occasion' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'in:featured,name,price_asc,price_desc,newest'],
        ]);

        $sizes = Dress::where('is_active', true)->whereNotNull('size')->distinct()
            ->orderBy('size')->pluck('size');
        $colors = Dress::where('is_active', true)->whereNotNull('color')->distinct()
            ->orderBy('color')->pluck('color');
        $categories = Category::whereHas('occasionDresses', fn ($query) => $query->where('dresses.is_active', true))
            ->orderBy('name')->get();
        $chosenSizes = array_values(array_intersect($data['size'] ?? [], $sizes->all()));
        $chosenColor = in_array($data['color'] ?? null, $colors->all(), true) ? $data['color'] : null;
        $chosenOccasion = $data['occasion'] ?? null;
        $search = trim($data['q'] ?? '');
        $sort = $data['sort'] ?? 'featured';

        $query = Dress::with(['category', 'categories', 'modelPhoto'])->where('is_active', true)
            ->when($chosenSizes, fn ($q) => $q->whereIn('size', $chosenSizes))
            ->when($chosenColor, fn ($q) => $q->where('color', $chosenColor))
            ->when($chosenOccasion, fn ($q) => $q->whereHas('categories',
                fn ($c) => $c->where('categories.slug', $chosenOccasion)))
            ->when($search !== '', fn ($q) => $q->where(fn ($inner) => $inner
                ->where('name', 'like', '%'.$search.'%')
                ->orWhere('color', 'like', '%'.$search.'%')));

        match ($sort) {
            'name' => $query->orderBy('name'),
            'price_asc' => $query->orderBy('rental_price')->orderBy('name'),
            'price_desc' => $query->orderByDesc('rental_price')->orderBy('name'),
            'newest' => $query->latest('id'),
            default => $query->orderByDesc('is_featured')->orderBy('name'),
        };

        $dresses = $query->get();

        return view('storefront.collection', compact(
            'dresses', 'sizes', 'colors', 'categories', 'chosenSizes',
            'chosenColor', 'chosenOccasion', 'search', 'sort'
        ));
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
    /** Public preview only; final inventory is always checked under lock at booking. */
    public function availability(Request $request, Dress $dress, DressAvailability $inventory)
    {
        $data = $request->validate([
            'start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now('Asia/Manila')->toDateString()],
            'return_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ]);
        $start = CarbonImmutable::createFromFormat('!Y-m-d', $data['start_date'], 'Asia/Manila');
        $end = CarbonImmutable::createFromFormat('!Y-m-d', $data['return_date'], 'Asia/Manila');
        $days = (int) $start->diffInDays($end) + 1;
        if ($days < (int) config('borrow_terms.standard_days', 3)) {
            return response()->json(['message' => 'The standard rental requires at least '.config('borrow_terms.standard_days', 3).' calendar days.'], 422);
        }
        if ($days > (int) config('borrow_terms.maximum_days', 14)) {
            return response()->json(['message' => 'Selected rental exceeds the maximum rental period.'], 422);
        }

        $stock = $inventory->assess($dress, $data['start_date'], $data['return_date']);

        return response()->json([
            'available' => $stock['available'],
            'remaining_units' => $stock['remaining'],
            'message' => $stock['available']
                ? 'Available for the selected dates. Final availability is verified during checkout.'
                : 'Unavailable for these dates. Please select different dates.',
        ])->header('Cache-Control', 'no-store');
    }

}
