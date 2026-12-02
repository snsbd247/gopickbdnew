<?php

namespace App\Filament\Resources\JournalEntryResource\Pages;

use App\Filament\Resources\JournalEntryResource;
use App\Services\Accounting\AccountingException;
use App\Services\Accounting\Ledger;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateJournalEntry extends CreateRecord
{
    protected static string $resource = JournalEntryResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(Ledger::class)->post($data['entry_date'], self::lines($data), [
                'type' => $data['type'], 'narration' => $data['narration'] ?? null,
            ]);
        } catch (AccountingException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
            throw new Halt;
        }
    }

    public static function lines(array $data): array
    {
        return collect($data['lines'] ?? [])->map(fn ($l) => [
            'account' => (int) ($l['account_id'] ?? 0), 'debit' => $l['debit'] ?? 0, 'credit' => $l['credit'] ?? 0, 'memo' => $l['memo'] ?? null,
        ])->values()->all();
    }

    protected function getRedirectUrl(): string
    {
        return JournalEntryResource::getUrl();
    }
}
