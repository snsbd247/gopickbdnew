<?php

namespace App\Filament\Resources\EmiPlanResource\Pages;

use App\Filament\Resources\EmiPlanResource;
use App\Models\Order;
use App\Services\Emi\Emi;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

class CreateEmiPlan extends CreateRecord
{
    protected static string $resource = EmiPlanResource::class;
    protected static bool $canCreateAnother = false;
    protected static ?string $title = 'New EMI';

    protected function afterFill(): void
    {
        // Sales থেকে "Make EMI"
        if (($id = (int) request()->query('order')) && ($o = Order::find($id)) && EmiPlanResource::bills($o->phone)->contains('id', $o->id)) {
            $this->data['phone'] = $o->phone;
            $this->data['order_id'] = $o->id;
        }
    }

    protected function handleRecordCreation(array $data): Model
    {
        try {
            $o = EmiPlanResource::bills($data['phone'] ?? null)->firstWhere('id', (int) $data['order_id']) ?? throw new RuntimeException('Choose the bill again.');

            return app(Emi::class)->create($o, $data, auth()->user());
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
            throw new Halt;
        }
    }

    protected function getRedirectUrl(): string
    {
        return EmiPlanResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
