<?php

namespace App\Filament\Resources\JournalEntryResource\Pages;

use App\Filament\Resources\JournalEntryResource;
use App\Models\JournalEntry;
use App\Services\Accounting\AccountingException;
use App\Services\Accounting\Ledger;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class EditJournalEntry extends EditRecord
{
    protected static string $resource = JournalEntryResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);
        abort_unless(JournalEntryResource::editable($this->record), 403, 'This entry cannot be edited.');
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var JournalEntry $e */
        $e = $this->record->load('lines');
        $data['lines'] = $e->lines->map(fn ($l) => [
            'account_id' => $l->account_id, 'debit' => (float) $l->debit ?: null, 'credit' => (float) $l->credit ?: null, 'memo' => $l->memo,
        ])->all();

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return app(Ledger::class)->update($record, $data['entry_date'], CreateJournalEntry::lines($data), $data['narration'] ?? null);
        } catch (AccountingException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
            throw new Halt;
        }
    }

    protected function getHeaderActions(): array
    {
        return [];
    }

    protected function getRedirectUrl(): string
    {
        return JournalEntryResource::getUrl();
    }
}
