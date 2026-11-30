<?php

namespace App\Http\Controllers;

use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CategoryController extends Controller
{
    /**
     * Display a listing of categories.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Category::query()->with('adSlots');

        if ($request->filled('search')) {
            $query->where('songcategoryname', 'like', '%'.$request->input('search').'%');
        }

        $categories = $query->orderBy('sort_order')->orderBy('songcategoryname')->get();

        return response()->json([
            'data' => $categories,
        ]);
    }

    /**
     * Store a newly created category in storage.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'songcategoryname' => ['required', 'string', 'max:255', 'unique:categories,songcategoryname'],
            'menu_layout' => ['sometimes', 'required', 'string', Rule::in(Category::LAYOUTS)],
            'icon' => ['nullable', 'string', Rule::in(array_keys(config('category_icons')))],
        ]);

        $validated['menu_layout'] ??= Category::LAYOUT_VIDEO_LIRIK;

        $category = Category::create($validated);

        return response()->json([
            'message' => 'Category created successfully',
            'data' => $category->load('adSlots'),
        ], 201);
    }

    /**
     * Display the specified category.
     */
    public function show(Category $category): JsonResponse
    {
        return response()->json([
            'data' => $category->load('adSlots'),
        ]);
    }

    /**
     * Update the specified category in storage.
     */
    public function update(Request $request, Category $category): JsonResponse
    {
        $validated = $request->validate([
            'songcategoryname' => [
                'required',
                'string',
                'max:255',
                Rule::unique('categories', 'songcategoryname')->ignore($category->songcategoryid, 'songcategoryid'),
            ],
            'icon' => ['nullable', 'string', Rule::in(array_keys(config('category_icons')))],
        ]);

        $category->update($validated);

        return response()->json([
            'message' => 'Category updated successfully',
            'data' => $category->fresh()->load('adSlots'),
        ]);
    }

    /**
     * Remove the specified category from storage.
     */
    public function destroy(Category $category): JsonResponse
    {
        $category->delete();

        return response()->json([
            'message' => 'Category deleted successfully',
        ]);
    }
}
