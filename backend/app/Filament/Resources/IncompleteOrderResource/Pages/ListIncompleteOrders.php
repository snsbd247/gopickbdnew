<?php

namespace App\Filament\Resources\IncompleteOrderResource\Pages;

use App\Filament\Resources\IncompleteOrderResource;
use App\Filament\Support\NrListPage;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;
use App\Models\IncompleteOrder;

/** UI.md §৩.চ — সাধারণ তালিকা ডিজাইন */
class ListIncompleteOrders extends ListRecords
{
    use NrListPage;

    protected static string $resource = IncompleteOrderResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Abandoned Carts', 'subtitle' => 'Visitors who entered a phone number at checkout but did not order', 'icon' => 'heroicon-o-shopping-cart', 'unit' => 'carts', 'search' => 'Search by phone, name, address...'];
    }

    public function nrButtons(): array
    {
        return [];
    }

    /** টিক দেয়া কার্টে একসাথে (nr-list-এর Bulk Action মেনু) — v1.39.1 */
    public function nrBulk(): array
    {
        return [
            ['sendSms', 'Send SMS', 'heroicon-o-envelope'],
            ['ignore', 'Ignore', 'heroicon-o-x-mark'],
            ['delete', 'Delete', 'heroicon-o-trash'],
        ];
    }

    public function nrCards(): array
    {
        $c = IncompleteOrder::selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');
        $total = (int) $c->sum();

        return [
            ['Total Carts', $total, 'pink', 'heroicon-o-shopping-cart', null],
            ['New', (int) ($c['new'] ?? 0), 'amber', 'heroicon-o-bell-alert', 'new'],
            ['Contacted', (int) ($c['contacted'] ?? 0), 'blue', 'heroicon-o-phone', 'contacted'],
            ['Converted', (int) ($c['converted'] ?? 0), 'green', 'heroicon-o-check-circle', 'converted'],
            ['Not messaged', IncompleteOrder::where('status', 'new')->smsState('none')->count(), 'mint', 'heroicon-o-chat-bubble-bottom-center', 'not_messaged'],
            ['Ignored', (int) ($c['ignored'] ?? 0), 'red', 'heroicon-o-x-circle', 'ignored'],
            ['Recovery Rate', $total ? round(($c['converted'] ?? 0) / $total * 100, 1).'%' : '—', 'purple', 'heroicon-o-arrow-trending-up', null],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        // New-এর মধ্যে যাদের এখনো SMS যায়নি/পাঠানো হয়নি
        return $card === 'not_messaged' ? $q->where('status', 'new')->smsState('none') : $q->where('status', $card);
    }

    public function nrFilters(): array
    {
        return [
            'status' => ['All Status', ['new' => 'New', 'contacted' => 'Contacted', 'converted' => 'Converted', 'ignored' => 'Ignored']],
            'sms' => ['All SMS', ['none' => 'Not sent yet', 'sent' => 'SMS sent', 'failed' => 'SMS failed']],
            'source' => ['All Sources', ['website' => 'Website', 'landing_page' => 'Landing Page']],
            'date' => ['Any time', ['today' => 'Today', '7d' => 'Last 7 days', '30d' => 'Last 30 days']],
        ];
    }

    public function nrApply(Builder $q): Builder
    {
        $q->when($this->fv('status'), fn ($q, $v) => $q->where('status', $v));
        $q->when($this->fv('source'), fn ($q, $v) => $q->where('source', $v));
        $q->when($this->fv('sms'), fn ($q, $v) => $q->smsState($v));
        $from = match ($this->fv('date')) { 'today' => now()->startOfDay(), '7d' => now()->subDays(7), '30d' => now()->subDays(30), default => null };
        $q->when($from, fn ($q) => $q->where('updated_at', '>=', $from));

        return $q;
    }

    public function nrSearchColumns(): array
    {
        return ['phone', 'name', 'address'];
    }
}
