<?php

namespace App\Http\Resources;

use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Category
 */
class CategoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'parent_id' => $this->parent_id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'image_url' => $this->image_url,
            'position' => $this->position,
            'is_active' => $this->is_active,
            // A parent's count includes what is in its subcategories.
            'products_count' => $this->whenCounted('products', fn (int $count): int => $count
                + ($this->relationLoaded('children') ? (int) $this->children->sum('products_count') : 0)),
            'parent' => $this->whenLoaded('parent', fn (): ?array => $this->parent === null
                ? null
                : ['name' => $this->parent->name, 'slug' => $this->parent->slug]),
            'children' => CategoryResource::collection($this->whenLoaded('children')),
        ];
    }
}
