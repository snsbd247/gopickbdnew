<?php

namespace App\Filament\Resources\RefillResource\Pages;

use App\Filament\Resources\RefillResource;
use App\Filament\Support\CustomerPick;
use App\Filament\Support\NrListPage;
use App\Models\Refill;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Database\Eloquent\Builder;

class ManageRefills extends ManageRecords
{
    use NrListPage;

    protected static string $resource = RefillResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Regular patients', 'subtitle' => 'Medicines taken every day, and when they finish', 'icon' => 'heroicon-o-arrow-path-rounded-square', 'unit' => 'medicines', 'search' => 'Search patient, phone or medicine...'];
    }

    public function createAction(): CreateAction
    {
        return CreateAction::make()->modalHeading('Add a regular medicine')->using(function (array $data) {
            $c = CustomerPick::save($data);

            // একই রোগী আর ওষুধ আবার দিলে আগেরটা বদলায়
            return Refill::updateOrCreate(['customer_id' => $c->id, 'product_id' => (int) $data['product_id']], ['per_day' => $data['per_day'], 'runs_out_on' => $data['runs_out_on'] ?? null, 'remind' => (bool) $data['remind'], 'created_by' => auth()->id()]);
        });
    }

    public function nrCards(): array
    {
        return [
            ['Patients', Refill::distinct()->count('customer_id'), 'pink', 'heroicon-o-users', null],
            ['Finish in 7 days', $this->nrScope(Refill::query(), 'soon')->count(), 'amber', 'heroicon-o-clock', 'soon'],
            ['Finished', $this->nrScope(Refill::query(), 'over')->count(), 'red', 'heroicon-o-exclamation-circle', 'over'],
            ['Agreed to SMS', Refill::where('remind', true)->count(), 'green', 'heroicon-o-chat-bubble-left-right', 'sms'],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return match ($card) {
            'soon' => $q->whereBetween('runs_out_on', [today()->toDateString(), today()->addDays(7)->toDateString()]),
            'over' => $q->where('runs_out_on', '<', today()->toDateString()),
            default => $q->where('remind', true),
        };
    }

    public function nrApply(Builder $q): Builder
    {
        return $q->with('customer', 'product');
    }

    public function nrSearchColumns(): array
    {
        return ['customer_id'];
    }

    public function nrSearchQuery(Builder $q, string $like): void
    {
        $q->where(fn ($w) => $w->whereHas('customer', fn ($c) => $c->where('name', 'like', $like)->orWhere('phone', 'like', $like))->orWhereHas('product', fn ($p) => \App\Support\ProductSearch::apply($p, stripslashes(trim($like, '%')))));
    }
}
