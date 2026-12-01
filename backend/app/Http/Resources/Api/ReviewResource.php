<?php

namespace App\Http\Resources\Api;

use App\Models\Review;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class ReviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var Review $r */
        $r = $this->resource;

        return [
            'id' => $r->id,
            'name' => $r->name,
            'avatar' => $r->avatar ? Storage::disk('public')->url($r->avatar) : null,
            'rating' => $r->rating,
            'comment' => $r->comment,
            'date' => $r->created_at?->toDateString(),
        ];
    }
}
