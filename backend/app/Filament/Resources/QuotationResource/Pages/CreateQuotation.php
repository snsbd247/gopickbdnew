<?php

namespace App\Filament\Resources\QuotationResource\Pages;

use App\Filament\Resources\QuotationResource;
use App\Models\Lead;
use App\Services\Crm\Crm;
use App\Services\Quotation\Quotations;
use App\Support\Permissions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;
use RuntimeException;

class CreateQuotation extends CreateRecord
{
    protected static string $resource = QuotationResource::class;
    protected static ?string $title = 'New quotation';
    protected static bool $canCreateAnother = false;

    /** লিডের পাতা থেকে এলে (মডিউল crm) */
    #[Url]
    public ?int $lead = null;

    private function lead(): ?Lead
    {
        $l = $this->lead && Crm::on() && Permissions::can('crm', 'edit') ? Lead::find($this->lead) : null;

        return $l && Crm::canSee($l, auth()->user()) ? $l : null;
    }

    protected function afterFill(): void
    {
        if ($l = $this->lead()) {
            foreach (['phone', 'name', 'email', 'address'] as $k) {
                $this->data[$k] = $l->{$k};
            }
        }
    }

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return DB::transaction(function () use ($data) {
                $q = app(Quotations::class)->save(null, ['items' => QuotationResource::items($data['items'] ?? [])] + $data, auth()->user());
                ($l = $this->lead()) ? app(Crm::class)->quoted($l, $q, auth()->user()) : null;

                return $q;
            });
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->persistent()->send();
            throw new Halt;
        }
    }

    protected function getRedirectUrl(): string
    {
        return QuotationResource::getUrl();
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return $this->getRecord()->quote_no.' saved';
    }
}
