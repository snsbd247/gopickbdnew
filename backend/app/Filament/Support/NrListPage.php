<?php

namespace App\Filament\Support;

use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;

/**
 * সব তালিকা পেজের একই চেহারা (UI.md §৩.চ): হেডার + রঙিন কার্ড + (ট্যাব) + ফিল্টার সারি + টেবিল।
 * পেজ শুধু nrMeta / nrCards / nrScope / nrFilters / nrApply দেয়; view: filament.pages.nr-list
 */
trait NrListPage
{
    #[Url]
    public array $f = [];

    #[Url(as: 'q')]
    public ?string $search = null;

    #[Url]
    public ?string $card = null;

    /** @return array{title:string, subtitle:string, icon:string, unit:string, search:string} */
    abstract public function nrMeta(): array;

    /** @return array<int, array{0:string,1:int|string,2:string,3:string,4:?string}> [লেবেল, মান, রং, আইকন, card-key] */
    abstract public function nrCards(): array;

    /** কার্ড ক্লিক → কোয়েরি */
    public function nrScope(Builder $q, string $card): Builder
    {
        return $q;
    }

    /** @return array<string, array{0:string, 1:array<string,string>}> key => [প্লেসহোল্ডার, অপশন] */
    public function nrFilters(): array
    {
        return [];
    }

    /** ফিল্টারের মান → কোয়েরি */
    public function nrApply(Builder $q): Builder
    {
        return $q;
    }

    /** @return array<int, string> সার্চের কলাম (JSON হলে name->en) */
    public function nrSearchColumns(): array
    {
        return [];
    }

    /** @return array<int, array{label:string, icon:string, url?:string, action?:string, solid?:bool}> */
    public function nrButtons(): array
    {
        if (! method_exists(static::class, 'getResource')) {
            return [];
        }
        $r = static::getResource();
        if (! $r::canCreate()) {
            return [];
        }

        return $r::hasPage('create')
            ? [['label' => 'Add '.ucfirst($r::getModelLabel()), 'icon' => 'heroicon-o-plus', 'url' => $r::getUrl('create'), 'solid' => true]]
            : [['label' => 'Add '.ucfirst($r::getModelLabel()), 'icon' => 'heroicon-o-plus', 'action' => 'create', 'solid' => true]];
    }

    /** মডাল-ফর্মের পেজে (ManageRecords) "Add" বাটন — হেডার অ্যাকশন লুকানো, তাই মেথড থেকে */
    public function createAction(): \Filament\Actions\CreateAction
    {
        return \Filament\Actions\CreateAction::make();
    }

    /** রিসোর্সের টেবিল (রিসোর্স-ছাড়া পেজ নিজের টেবিল দেয়) */
    public function nrBaseTable(Table $table): Table
    {
        return static::getResource()::table($table);
    }

    public function getView(): string
    {
        return 'filament.pages.nr-list';
    }

    public function getHeading(): string
    {
        return '';
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    protected function getHeaderActions(): array
    {
        return [];
    }

    public function updatedF(): void
    {
        $this->resetPage();
    }

    public function nrSetCard(?string $key): void
    {
        $this->card = $key === null || $this->card === $key ? null : $key;
        $this->resetPage();
    }

    public function nrSearch(): void
    {
        $this->resetPage();
    }

    protected function fv(string $key): ?string
    {
        $v = $this->f[$key] ?? null;

        return $v === '' || $v === null ? null : (string) $v;
    }

    public function table(Table $table): Table
    {
        return $this->nrBaseTable($table)
            ->paginated([10, 25, 50, 100])->defaultPaginationPageOption(10)
            ->modifyQueryUsing(fn (Builder $query) => $this->nrQuery($query));
    }

    public function nrQuery(Builder $q): Builder
    {
        if ($this->card) {
            $this->nrScope($q, $this->card);
        }
        $this->nrApply($q);
        if (($term = trim((string) $this->search)) !== '' && $this->nrSearchColumns()) {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
            $this->nrSearchQuery($q, $like);
        }

        return $q;
    }

    public function nrSearchQuery(Builder $q, string $like): void
    {
        $table = $q->getModel()->getTable();
        $q->where(function ($w) use ($like, $table) {
            foreach ($this->nrSearchColumns() as $c) {
                $w->orWhere(str_contains($c, '.') ? $c : $table.'.'.$c, 'like', $like);
            }
        });
    }
}
