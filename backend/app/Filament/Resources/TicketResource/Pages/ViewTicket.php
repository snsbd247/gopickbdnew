<?php

namespace App\Filament\Resources\TicketResource\Pages;

use App\Filament\Resources\TicketResource;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Services\Helpdesk\Helpdesk;
use App\Support\Permissions;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use RuntimeException;

/** টিকিটের কথোপকথন: উত্তর / ভেতরের নোট, Solved, কাকে দেয়া, স্ট্যাটাস */
class ViewTicket extends ViewRecord
{
    use \App\Filament\Support\SuggestsReply;

    protected static string $resource = TicketResource::class;
    protected static string $view = 'filament.resources.ticket-resource.pages.view-ticket';

    public string $reply = '';

    public bool $sms = false;

    public function getTitle(): string
    {
        return $this->record->no.' — '.$this->record->subject;
    }

    public function canEdit(): bool
    {
        return Permissions::can('helpdesk', 'edit');
    }

    protected function suggestContext(): ?array
    {
        $t = $this->record;
        $lines = $t->messages()->whereIn('author', [TicketMessage::CUSTOMER, TicketMessage::STAFF])->orderBy('id')->get()
            ->map(fn (TicketMessage $m) => [$m->author === TicketMessage::CUSTOMER ? 'customer' : 'shop', (string) $m->body]);

        return ['the support ticket "'.$t->subject.'"', $lines->values()->all(), $t->phone];
    }

    /** $mode: reply | solve | note */
    public function send(string $mode = 'reply'): void
    {
        abort_unless($this->canEdit(), 403);
        $this->validate(['reply' => ['required', 'string', 'max:5000']]);
        try {
            app(Helpdesk::class)->staffReply($this->record, $this->reply, auth()->user(), note: $mode === 'note', solve: $mode === 'solve', sms: $mode !== 'note' && $this->sms);
            $this->reply = '';
            $this->sms = false;
            $this->record->refresh();
            Notification::make()->title($mode === 'note' ? 'Note added' : ($mode === 'solve' ? 'Replied and solved' : 'Reply sent'))->success()->send();
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('assign')->label('Assign')->icon('heroicon-o-user-plus')->color('gray')
                ->visible(fn () => $this->canEdit())
                ->fillForm(fn () => ['assigned_to' => $this->record->assigned_to])
                ->form([Forms\Components\Select::make('assigned_to')->label('Staff')->placeholder('Nobody')
                    ->options(fn () => User::where('type', User::TYPE_ADMIN)->visibleToStaff()->where('is_active', true)->orderBy('name')->pluck('name', 'id'))])
                ->action(fn (array $data) => $this->run(fn () => app(Helpdesk::class)->assign($this->record, (int) ($data['assigned_to'] ?? 0) ?: null, auth()->user()), 'Saved')),
            Actions\Action::make('status')->label('Status')->icon('heroicon-o-flag')->color('gray')
                ->visible(fn () => $this->canEdit())
                ->fillForm(fn () => ['status' => $this->record->status, 'priority' => $this->record->priority])
                ->form([
                    Forms\Components\Select::make('status')->options(Ticket::STATUSES)->required(),
                    Forms\Components\Select::make('priority')->options(Ticket::PRIORITIES)->required(),
                ])
                ->action(fn (array $data) => $this->run(function () use ($data) {
                    $this->record->update(['priority' => $data['priority']]);
                    if ($data['status'] !== $this->record->status) {
                        app(Helpdesk::class)->setStatus($this->record, $data['status'], auth()->user());
                    }
                }, 'Saved')),
        ];
    }

    private function run(callable $fn, string $ok): void
    {
        try {
            $fn();
            $this->record->refresh();
            Notification::make()->title($ok)->success()->send();
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }
}
