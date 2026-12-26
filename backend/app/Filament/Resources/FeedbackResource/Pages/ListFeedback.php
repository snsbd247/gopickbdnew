<?php

namespace App\Filament\Resources\FeedbackResource\Pages;

use App\Filament\Resources\FeedbackResource;
use App\Filament\Support\NrListPage;
use App\Models\OrderFeedback;
use App\Services\Feedback\Feedback;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListFeedback extends ListRecords
{
    use NrListPage;

    protected static string $resource = FeedbackResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Customer feedback', 'subtitle' => 'Last 30 days on the cards. An SMS link goes '.app(Feedback::class)->hours().' hours after the order is delivered', 'icon' => 'heroicon-o-face-smile',
            'unit' => 'orders', 'search' => 'Search order, phone or comment...'];
    }

    public function nrButtons(): array
    {
        return [];
    }

    public function nrCards(): array
    {
        $q = fn () => OrderFeedback::where('sent_at', '>=', now()->subDays(30));
        $sent = $q()->count();
        $ans = $q()->whereNotNull('rating')->count();
        $avg = (float) $q()->avg('rating');

        return [
            ['Average', $ans ? number_format($avg, 1).' / 5' : '—', 'amber', 'heroicon-o-star', null],
            ['Answered', $sent ? round($ans / $sent * 100).'% ('.$ans.' of '.$sent.')' : '—', 'blue', 'heroicon-o-chat-bubble-left', 'answered'],
            ['Bad (1–2)', $q()->whereNotNull('rating')->where('rating', '<=', Feedback::BAD)->count(), 'red', 'heroicon-o-face-frown', 'bad'],
            ['Good (4–5)', $q()->where('rating', '>=', 4)->count(), 'green', 'heroicon-o-face-smile', 'good'],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return match ($card) {
            'bad' => $q->whereNotNull('rating')->where('rating', '<=', Feedback::BAD),
            'good' => $q->where('rating', '>=', 4),
            'waiting' => $q->whereNull('rating'),
            default => $q->whereNotNull('rating'),
        };
    }

    public function nrFilters(): array
    {
        return ['state' => ['All', ['answered' => 'Answered', 'bad' => 'Bad (1–2)', 'good' => 'Good (4–5)', 'waiting' => 'No answer yet']]];
    }

    public function nrApply(Builder $q): Builder
    {
        $q->with(['order' => fn ($o) => $o->withoutGlobalScope('branch')->select('id', 'order_no', 'name')]);
        if ($s = $this->fv('state')) {
            $this->nrScope($q, $s);
        }

        return $q;
    }

    public function nrSearchColumns(): array
    {
        return ['phone', 'comment'];
    }

    public function nrSearchQuery(Builder $q, string $like): void
    {
        $q->where(fn ($w) => $w->where('phone', 'like', $like)->orWhere('comment', 'like', $like)
            ->orWhereHas('order', fn ($o) => $o->withoutGlobalScope('branch')->where(fn ($x) => $x->where('order_no', 'like', $like)->orWhere('name', 'like', $like))));
    }
}
