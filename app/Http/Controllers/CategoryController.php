<?php

namespace App\Http\Controllers;

use App\Http\Resources\CategoryResource;
use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Str;

class CategoryController extends Controller
{
    public function index(): JsonResponse
    {
        $categories = Category::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return Response::success('Categories retrieved successfully.', [
            'categories' => CategoryResource::collection($categories),
        ]);
    }

    public function adminIndex(): JsonResponse
    {
        $categories = Category::query()
            ->orderBy('name')
            ->get();

        return Response::success('All categories retrieved successfully.', [
            'categories' => CategoryResource::collection($categories),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $category = Category::query()->create([
            'name' => $validated['name'],
            'slug' => $this->uniqueSlug($validated['name']),
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return Response::success('Category created successfully.', [
            'category' => new CategoryResource($category),
        ], 201);
    }

    public function update(Request $request, int $categoryId): JsonResponse
    {
        if (!$request->hasAny(['name', 'is_active'])) {
            return Response::error('Provide a category name or active status to update.', 422);
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $category = Category::query()->findOrFail($categoryId);
        if (\array_key_exists('name', $validated)) {
            $category->slug = $this->uniqueSlug($validated['name'], $category);
        }
        $category->fill($validated)->save();

        return Response::success('Category updated successfully.', [
            'category' => new CategoryResource($category->fresh()),
        ]);
    }

    private function uniqueSlug(string $name, ?Category $category = null): string
    {
        $baseSlug = Str::slug($name) ?: 'category';
        $slug = $baseSlug;
        $suffix = 2;

        while (
            Category::withTrashed()
                ->where('slug', $slug)
                ->when($category, fn($query) => $query->whereKeyNot($category->getKey()))
                ->exists()
        ) {
            $slug = $baseSlug . '-' . $suffix++;
        }

        return $slug;
    }
}
