<?php

namespace App\Filament\Resources\LeadResource\Pages;

use App\Filament\Resources\LeadResource;
use App\Filament\Resources\QuotationResource;
use App\Filament\Support\RunsService;
use App\Models\Lead;
use App\Services\Crm\Crm;
use App\Support\Permissions;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms;
use Filament\Resources\Pages\ViewRecord;

class ViewLead extends ViewRecord
{
    use RunsService;

    protected static string $resource = LeadResource::class;
    protected static string $view = 'filament.crm.lead';

    public function getTitle(): string
    {
        return $this->record->name;
    }

    protected function getHeaderActions(): array
    {
        $can = fn () => Permissions::can('crm', 'edit');
        $open = fn () => $can() && $this->record->isOpen();
        $talk = fn (string $name, string $kind, string $label, string $icon) => Action::make($name)->label($label)->icon($icon)->color($kind === 'call' ? 'primary' : 'gray')->visible($open)
            ->fillForm(fn () => ['next' => $kind === 'note' ? $this->record->next_call_at?->format('Y-m-d H:i') : null])
            ->form([
                Forms\Components\Textarea::make('body')->label($kind === 'call' ? 'What was said?' : 'Note')->required()->rows(3)->maxLength(1000),
                Forms\Components\DateTimePicker::make('next')->label('Next call')->native(false)->seconds(false)->displayFormat('d M Y, h:i A')->helperText('Empty = no call planned.'),
            ])
            ->action(fn (array $data) => $this->go('crm', 'edit', fn () => app(Crm::class)->note($this->record, $kind, $data['body'], $data['next'] ?? null, auth()->user()), 'Saved', true));

        return [
            $talk('logCall', 'call', 'Write a call', 'heroicon-o-phone'),
            $talk('addNote', 'note', 'Add note', 'heroicon-o-pencil-square'),
            Action::make('quote')->label('Make quotation')->icon('heroicon-o-document-text')->color('gray')->visible(fn () => $open() && QuotationResource::canCreate())->url(fn () => QuotationResource::getUrl('create').'?lead='.$this->record->id),
            Action::make('won')->label('Won')->icon('heroicon-o-trophy')->color('success')->visible($open)->requiresConfirmation()->modalHeading('Did they decide to buy?')->modalDescription('They are added to Customers.')
                ->action(fn () => $this->go('crm', 'edit', fn () => app(Crm::class)->win($this->record, auth()->user()), 'Added to customers', true)),
            Action::make('lost')->label('Lost')->icon('heroicon-o-x-circle')->color('danger')->visible($open)->form([Forms\Components\TextInput::make('why')->label('Why?')->required()->maxLength(200)->placeholder('Price too high')])
                ->action(fn (array $data) => $this->go('crm', 'edit', fn () => app(Crm::class)->move($this->record, 'lost', auth()->user(), $data['why']), 'Saved', true)),
            Action::make('reopen')->label('Open again')->icon('heroicon-o-arrow-path')->color('gray')->visible(fn () => $can() && ! $this->record->isOpen())->requiresConfirmation()
                ->action(fn () => $this->go('crm', 'edit', fn () => app(Crm::class)->move($this->record, 'talked', auth()->user()), 'Open again', true)),
            ActionGroup::make([EditAction::make(), DeleteAction::make()])->button()->label('More')->color('gray'),
        ];
    }

    /** ধাপের বাটন (খোলা ধাপগুলোর মধ্যে) */
    public function stage(string $to): void
    {
        abort_unless(Permissions::can('crm', 'edit') && $this->record->isOpen() && in_array($to, Lead::OPEN, true), 403);
        app(Crm::class)->move($this->record, $to, auth()->user());
        $this->record = $this->record->fresh();
    }
}
