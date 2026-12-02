<?php

namespace App\Filament\Resources\PaymentResource\Pages;

use App\Filament\Resources\PaymentResource;
use App\Filament\Support\NrListPage;
use App\Filament\Support\Ui;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Payment;

/** UI.md §৩.চ — সাধারণ তালিকা ডিজাইন (ধাপ ২) */
class ListPayments extends ListRecords
{
    use NrListPage;

    protected static string $resource = PaymentResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'bKash Payments', 'subtitle' => 'Online payments received through bKash (refunds from the order page)', 'icon' => 'heroicon-o-credit-card', 'unit' => 'payments', 'search' => 'Search by TrxID, order no, phone...'];
    }

    public function nrButtons(): array
    {
        return [];
    }

    public function nrCards(): array
    {
        $c = Payment::selectRaw('status, count(*) n, coalesce(sum(amount),0) s')->groupBy('status')->get()->keyBy('status');

        return [
            ['Collected', Ui::money($c['completed']->s ?? 0), 'green', 'heroicon-o-banknotes', 'completed'],
            ['Completed', (int) ($c['completed']->n ?? 0), 'mint', 'heroicon-o-check-circle', 'completed'],
            ['Today', Ui::money(Payment::where('status', 'completed')->where('created_at', '>=', now()->startOfDay())->sum('amount')), 'pink', 'heroicon-o-calendar-days', 'today'],
            ['Refunded', Ui::money($c['refunded']->s ?? 0), 'amber', 'heroicon-o-arrow-uturn-left', 'refunded'],
            ['Failed / Cancelled', (int) (($c['failed']->n ?? 0) + ($c['cancelled']->n ?? 0)), 'red', 'heroicon-o-x-circle', 'failed'],
            ['Pending', (int) ($c['initiated']->n ?? 0), 'blue', 'heroicon-o-clock', 'initiated'],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return match ($card) {
            'failed' => $q->whereIn('status', ['failed', 'cancelled']),
            'today' => $q->where('status', 'completed')->where('created_at', '>=', now()->startOfDay()),
            default => $q->where('status', $card),
        };
    }

    public function nrFilters(): array
    {
        return [
            'status' => ['All Status', ['completed' => 'Completed', 'refunded' => 'Refunded', 'failed' => 'Failed', 'cancelled' => 'Cancelled', 'initiated' => 'Pending']],
            'purpose' => ['All Purposes', ['full' => 'Full payment', 'advance' => 'Advance', 'delivery_charge' => 'Delivery charge']],
            'date' => ['Any time', ['today' => 'Today', 'month' => 'This month', 'last_month' => 'Last month', '30d' => 'Last 30 days', 'year' => 'This year']],
        ];
    }

    public function nrApply(Builder $q): Builder
    {
        $q->when($this->fv('status'), fn ($q, $v) => $q->where('status', $v));
        $q->when($this->fv('purpose'), fn ($q, $v) => $q->where('purpose', $v));
        $this->dateFrom($this->fv('date'), 'payments.created_at', $q);

        return $q;
    }

    public function nrSearchColumns(): array
    {
        return ['trx_id'];
    }

    public function nrSearchQuery(Builder $q, string $like): void
    {
        $like = str_replace('%#', '%', $like);
        $q->where(fn ($w) => $w->where('trx_id', 'like', $like)->orWhere('gateway_payment_id', 'like', $like)
            ->orWhereHas('order', fn ($o) => $o->where('order_no', 'like', $like)->orWhere('phone', 'like', $like)));
    }

    protected function dateFrom(?string $v, string $col, Builder $q): void
    {
        [$from, $to] = match ($v) {
            'month' => [now()->startOfMonth(), now()->endOfDay()],
            'last_month' => [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth()],
            '30d' => [now()->subDays(29)->startOfDay(), now()->endOfDay()],
            'year' => [now()->startOfYear(), now()->endOfDay()],
            'today' => [now()->startOfDay(), now()->endOfDay()],
            default => [null, null],
        };
        $q->when($from, fn ($q) => $q->whereBetween($col, [$from, $to]));
    }
}
