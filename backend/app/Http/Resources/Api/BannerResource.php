<?php

namespace App\Http\Resources\Api;

use App\Models\Banner;
use App\Services\Media\SmallImage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class BannerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var Banner $b */
        $b = $this->resource;

        return [
            'id' => $b->id,
            'position' => $b->position,
            'kicker' => $b->kicker ?: null,
            'title' => $b->title,
            'subtitle' => $b->subtitle ?: null,
            'button_text' => $b->button_text ?: null,
            'badge_text' => $b->badge_text ?: null,
            'link' => $b->link,
            'image' => Storage::disk('public')->url($b->image),
            'image_sm' => app(SmallImage::class)->url($b->image, SmallImage::BANNER),
            'image_md' => app(SmallImage::class)->url($b->image, SmallImage::BANNER_MID),
            'bg_color' => $b->bg_color,
        ];
    }
}
