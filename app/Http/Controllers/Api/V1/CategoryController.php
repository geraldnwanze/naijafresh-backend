<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use Closure;

class CategoryController extends Controller
{
    /**
     * The categories shoppers browse, each with its subcategories.
     */
    public function index()
    {
        $categories = Category::query()
            ->active()
            ->whereNull('parent_id')
            ->ordered()
            ->withCount(['products as products_count' => $this->availableOnly()])
            ->with(['children' => $this->activeChildren()])
            ->get();

        return CategoryResource::collection($categories);
    }

    /**
     * One category, with its parent or its subcategories.
     */
    public function show(Category $category)
    {
        // Hiding a category hides its subcategories too.
        abort_unless($category->is_active && ($category->parent === null || $category->parent->is_active), 404);

        return new CategoryResource($category
            ->loadCount(['products as products_count' => $this->availableOnly()])
            ->load(['children' => $this->activeChildren()]));
    }

    private function availableOnly(): Closure
    {
        return fn ($query) => $query->available();
    }

    private function activeChildren(): Closure
    {
        return fn ($query) => $query->active()->ordered()->withCount(['products as products_count' => $this->availableOnly()]);
    }
}
