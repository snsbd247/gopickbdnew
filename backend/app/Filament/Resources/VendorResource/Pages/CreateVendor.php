<?php

namespace App\Filament\Resources\VendorResource\Pages;

use App\Filament\Resources\VendorResource;
use App\Services\Marketplace\VendorService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/** অ্যাডমিন নিজে ভেন্ডর বানায় — লগইনসহ (ভেন্ডর /vendor-এ ঢোকে) */
class CreateVendor extends CreateRecord
{
    protected static string $resource = VendorResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            $v = app(VendorService::class)->register($data + ['name' => $data['shop_name']], ($data['status'] ?? 'approved') === 'approved', auth()->user());
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
            throw new Halt;
        }
        $v->update(collect($data)->only(['description', 'logo', 'payout_details', 'commission_type', 'commission_value', 'admin_note'])->all());
        if (($data['status'] ?? 'approved') !== $v->status) {
            app(VendorService::class)->setStatus($v, $data['status'], null, auth()->user());
        }

        return $v->fresh();
    }
}
