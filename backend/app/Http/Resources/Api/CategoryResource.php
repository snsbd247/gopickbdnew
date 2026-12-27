<?php

namespace App\Http\Resources\Api;

use App\Models\Category;
use App\Services\Media\SmallImage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class CategoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var Category $c */
        $c = $this->resource;

        return [
            'id' => $c->id,
            'slug' => $c->slug,
            'name' => $c->name,
            'image' => $c->image ? Storage::disk('public')->url($c->image) : null,
            'image_sm' => app(SmallImage::class)->url($c->image, SmallImage::TILE),
            'tile_color' => $c->tile_color,
            'parent_id' => $c->parent_id,
            'children' => self::collection($this->whenLoaded('children')),
            'seo' => [
                'title' => $c->seo_title ?: $c->name,
                'description' => $c->seo_description,
            ],
        ];
    }
}
