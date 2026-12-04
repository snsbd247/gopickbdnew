<?php

namespace App\Filament\Resources\CustomerResource\Pages;

use App\Filament\Resources\CustomerResource;
use App\Models\Customer;
use App\Services\Report\OrderCsvExporter;
use Filament\Actions;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Customers তালিকা — Orders/Products স্যাম্পলের ডিজাইনে (UI.md §৩.ঙ) */
class ListCustomers extends ListRecords
{
    protected static string $resource = CustomerResource::class;
    protected static string $view = 'filament.resources.customer-resource.pages.list-customers';

    public const JOINED_OPTIONS = ['7d' => 'Last 7 days', '30d' => 'Last 30 days', '90d' => 'Last 90 days', 'year' => 'This year'];
    public const ORDERS_OPTIONS = ['1' => '1 order', '2-4' => '2–4 orders', '5+' => '5+ orders'];
    public const SUCCESS_OPTIONS = ['safe' => 'Safe (≥80%)', 'caution' => 'Caution', 'risky' => 'Risky (<50%)', 'new' => 'New (no history)'];
    public const ACCOUNT_OPTIONS = ['registered' => 'Registered', 'guest' => 'Guest'];
    public const SORT_OPTIONS = ['latest' => 'Latest', 'spent' => 'Top spender', 'orders' => 'Most orders', 'last_order' => 'Last order'];

    #[Url]
    public ?string $joined = null;
    #[Url]
    public ?string $orders = null;
    #[Url]
    public ?string $success = null;
    #[Url]
    public ?string $account = null;
    #[Url]
    public string $sort = 'latest';
    #[Url(as: 'q')]
    public ?string $search = null;
    #[Url]
    public ?string $card = null;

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

    public function updated(string $property): void
    {
        if (in_array($property, ['joined', 'orders', 'success', 'account', 'sort'], true)) {
            $this->resetPage();
        }
    }

    public function applyFilters(): void
    {
        $this->resetPage();
    }

    public function setCard(?string $card): void
    {
        $this->card = $this->card === $card ? null : $card;
        $this->resetPage();
    }

    /** কার্ড আর ট্যাবের সংজ্ঞা */
    public static function scope(Builder $q, ?string $key): Builder
    {
        return match ($key) {
            'new' => $q->where('customers.created_at', '>=', now()->subDays(30)),
            'returning' => $q->where('total_orders', '>', 1),
            'registered' => $q->whereNotNull('user_id'),
            'risky' => $q->where('last_risk_level', 'risky'),
            'blocked' => $q->where('is_blocked', true),
            default => $q,
        };
    }

    public function table(Table $table): Table
    {
        return CustomerResource::table($table)
            ->modifyQueryUsing(fn (Builder $query) => $this->applyBar(CustomerResource::baseQuery($query)));
    }

    public function getDefaultTableSortColumn(): ?string
    {
        return null; // Sort By সিলেক্ট নিয়ন্ত্রণ করে
    }

    public function applyBar(Builder $q): Builder
    {
        static::scope($q, $this->card);
        $from = match ($this->joined) {
            '7d' => now()->subDays(7), '30d' => now()->subDays(30), '90d' => now()->subDays(90), 'year' => now()->startOfYear(), default => null,
        };
        $q->when($from, fn ($q) => $q->where('customers.created_at', '>=', $from));
        match ($this->orders) {
            '1' => $q->where('total_orders', 1),
            '2-4' => $q->whereBetween('total_orders', [2, 4]),
            '5+' => $q->where('total_orders', '>=', 5),
            default => null,
        };
        match ($this->success) {
            'safe', 'caution', 'risky' => $q->where('last_risk_level', $this->success),
            'new' => $q->where(fn ($w) => $w->whereNull('last_risk_level')->orWhere('last_risk_level', 'new')),
            default => null,
        };
        match ($this->account) {
            'registered' => $q->whereNotNull('user_id'),
            'guest' => $q->whereNull('user_id'),
            default => null,
        };
        if ($term = trim((string) $this->search)) {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
            $q->where(fn ($w) => $w->where('customers.name', 'like', $like)->orWhere('customers.phone', 'like', $like)->orWhere('customers.email', 'like', $like));
        }
        if (! $this->getTableSortColumn()) {
            $q->reorder();
            match ($this->sort) {
                'spent' => $q->orderByDesc('total_spent'),
                'orders' => $q->orderByDesc('total_orders'),
                'last_order' => $q->orderByDesc('last_order_at'),
                default => $q->orderByDesc('customers.created_at'),
            };
        }

        return $q;
    }

    public function counts(): array
    {
        return collect(['total' => null, 'new' => 'new', 'returning' => 'returning', 'registered' => 'registered', 'risky' => 'risky', 'blocked' => 'blocked'])
            ->map(fn ($key) => static::scope(Customer::query(), $key)->count())->all();
    }

    public function getTabs(): array
    {
        $c = $this->counts();
        $tab = fn (string $key, string $label, string $icon) => Tab::make($label.' ('.number_format($c[$key]).')')->icon($icon)
            ->modifyQueryUsing(fn (Builder $query) => static::scope($query, $key));

        return [
            'all' => Tab::make('All Customers ('.number_format($c['total']).')')->icon('heroicon-o-user-group'),
            'new' => $tab('new', 'New', 'heroicon-o-sparkles'),
            'returning' => $tab('returning', 'Returning', 'heroicon-o-arrow-path'),
            'risky' => $tab('risky', 'Risky', 'heroicon-o-shield-exclamation'),
            'blocked' => $tab('blocked', 'Blocked', 'heroicon-o-no-symbol'),
        ];
    }

    public static function csv(Builder $query): StreamedResponse
    {
        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Name', 'Phone', 'Email', 'Account', 'Orders', 'Delivered', 'Returned', 'Cancelled', 'Total spent', 'Risk', 'Blocked', 'Joined']);
            (clone $query)->reorder()->orderBy('customers.id')->chunkById(500, function ($rows) use ($out) {
                foreach ($rows as $c) {
                    fputcsv($out, array_map([OrderCsvExporter::class, 'safe'], [
                        $c->name, $c->phone, $c->email, $c->user_id ? 'Registered' : 'Guest', $c->total_orders, $c->delivered_orders,
                        $c->returned_orders, $c->cancelled_orders, (float) $c->total_spent, $c->last_risk_level, $c->is_blocked ? 'Yes' : 'No',
                        $c->created_at?->format('Y-m-d'),
                    ]));
                }
            }, 'customers.id', 'id');
            fclose($out);
        }, 'customers-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** কাস্টমারের ফোন থাকে — শুধু ম্যানেজার/সুপার অ্যাডমিন */
    public function exportCsvAction(): Actions\Action
    {
        return Actions\Action::make('exportCsv')
            ->visible(fn () => \App\Support\Permissions::can('customers', 'export'))
            ->action(fn () => static::csv($this->getFilteredTableQuery()));
    }
}
