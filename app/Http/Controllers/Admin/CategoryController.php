<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveCategoryRequest;
use App\Models\Category;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CategoryController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Category::class);
        $q = $request->validate(['q' => ['nullable', 'string', 'max:120']])['q'] ?? '';
        $categories = Category::query()->withCount('occasionDresses as dresses_count')->search($q)
            ->orderBy('name')->paginate(12)->withQueryString();

        return view('admin.categories.index', compact('categories', 'q'));
    }

    public function create()
    {
        Gate::authorize('create', Category::class);
        return view('admin.categories.form', ['category' => new Category]);
    }

    public function store(SaveCategoryRequest $request)
    {
        $name = $request->validated('name');
        try {
            $category = Category::create(['name' => $name, 'slug' => Str::slug($name)]);
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages(['name' => 'This category name or link already exists.']);
        }

        return redirect()->route('admin.categories.show', $category)->with('success', 'Category created.');
    }

    public function show(Category $category)
    {
        Gate::authorize('view', $category);
        $category->loadCount('occasionDresses as dresses_count');
        $dresses = $category->occasionDresses()->orderBy('dresses.name')->paginate(12);
        return view('admin.categories.show', compact('category', 'dresses'));
    }

    public function edit(Category $category)
    {
        Gate::authorize('update', $category);
        return view('admin.categories.form', compact('category'));
    }

    public function update(SaveCategoryRequest $request, Category $category)
    {
        try {
            // Preserve the slug so existing public collection links still work.
            $category->update(['name' => $request->validated('name')]);
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages(['name' => 'This category name already exists.']);
        }

        return redirect()->route('admin.categories.show', $category)->with('success', 'Category updated.');
    }

    public function destroy(Category $category)
    {
        Gate::authorize('delete', $category);
        try {
            DB::transaction(function () use ($category): void {
                $locked = Category::query()->lockForUpdate()->findOrFail($category->getKey());
                if ($locked->dresses()->exists() || $locked->occasionDresses()->exists()) {
                    throw ValidationException::withMessages(['category' => 'Move all dresses to another category before deleting this one.']);
                }
                $locked->delete();
            });
        } catch (QueryException $e) {
            // The existing restrictive foreign key also protects concurrent dress assignments.
            if ($category->dresses()->exists() || $category->occasionDresses()->exists()) {
                throw ValidationException::withMessages(['category' => 'This category still contains dresses and cannot be deleted.']);
            }
            throw $e;
        }

        return redirect()->route('admin.categories.index')->with('success', 'Category deleted.');
    }
}
