<?php

namespace App\Filament\Resources\TicketResource\Pages;

use App\Filament\Resources\TicketResource;
use App\Filament\Support\NrListPage;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Helpdesk\Helpdesk;
use App\Support\Permissions;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;
use RuntimeException;

class ListTickets extends ListRecords
{
    use NrListPage;

    protected static string $resource = TicketResource::class;

    public function nrMeta(): array
    {
        $t = Helpdesk::totals();

        return ['title' => 'Helpdesk', 'subtitle' => 'Customer questions and complaints · last 30 days: first reply in '.Helpdesk::hours($t['avg_first_reply_h']).' on average, solved in '.Helpdesk::hours($t['avg_solve_h']),
            'icon' => 'heroicon-o-lifebuoy', 'unit' => 'tickets', 'search' => 'Search ticket, subject, name or phone...'];
    }

    public function nrButtons(): array
    {
        return Permissions::can('helpdesk', 'create')
            ? [['label' => 'New ticket', 'icon' => 'heroicon-o-plus', 'action' => 'newTicket', 'solid' => true]]
            : [];
    }

    /** ফোনে/দোকানে বললে স্টাফ টিকিট খোলে */
    public function newTicketAction(): Action
    {
        return Action::make('newTicket')->label('New ticket')->modalWidth('2xl')
            ->form([
                Forms\Components\Grid::make(2)->schema([
                    Forms\Components\TextInput::make('phone')->label('Customer phone')->tel()->required()->maxLength(15),
                    Forms\Components\TextInput::make('name')->label('Customer name')->maxLength(120),
                    Forms\Components\Select::make('category')->options(Ticket::CATEGORIES)->default('order')->required(),
                    Forms\Components\TextInput::make('order_no')->label('Order number (optional)')->maxLength(40),
                    Forms\Components\TextInput::make('subject')->required()->maxLength(160)->columnSpanFull(),
                    Forms\Components\Textarea::make('body')->label('What did the customer say?')->required()->rows(4)->maxLength(5000)->columnSpanFull(),
                    Forms\Components\Select::make('priority')->options(Ticket::PRIORITIES)->default('normal')->required(),
                    Forms\Components\Select::make('assigned_to')->label('Assign to')->placeholder('Me')
                        ->options(fn () => User::where('type', User::TYPE_ADMIN)->visibleToStaff()->where('is_active', true)->orderBy('name')->pluck('name', 'id')),
                ]),
            ])
            ->action(function (array $data) {
                try {
                    $svc = app(Helpdesk::class);
                    $t = $svc->open($data, 'phone', null, auth()->user());
                    $svc->assign($t, (int) ($data['assigned_to'] ?? 0) ?: auth()->id(), auth()->user());
                    Notification::make()->title('Ticket '.$t->no.' opened')->success()->send();
                    $this->redirect(TicketResource::getUrl('view', ['record' => $t]));
                } catch (RuntimeException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }

    public function nrCards(): array
    {
        $t = Helpdesk::totals();

        return [
            ['Open (need reply)', $t['open'], 'amber', 'heroicon-o-inbox', 'open'],
            ['No reply in '.Helpdesk::FIRST_REPLY_HOURS.' h', $t['late'], $t['late'] ? 'red' : 'green', 'heroicon-o-clock', 'late'],
            ['Unassigned', $t['unassigned'], 'blue', 'heroicon-o-user-minus', 'unassigned'],
            ['Solved this month', $t['solved_month'], 'green', 'heroicon-o-check-circle', 'solved'],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return match ($card) {
            'late' => $q->whereIn('id', Helpdesk::lateQuery()->select('id')),
            'unassigned' => $q->whereIn('status', [Ticket::OPEN, Ticket::PENDING])->whereNull('assigned_to'),
            'solved' => $q->whereIn('status', [Ticket::SOLVED, Ticket::CLOSED]),
            'mine' => $q->where('assigned_to', auth()->id())->whereIn('status', [Ticket::OPEN, Ticket::PENDING]),
            default => $q->where('status', $card),
        };
    }

    public function nrFilters(): array
    {
        return [
            'state' => ['All statuses', ['mine' => 'Assigned to me'] + Ticket::STATUSES],
            'category' => ['All topics', Ticket::CATEGORIES],
        ];
    }

    public function nrApply(Builder $q): Builder
    {
        $q->with(['assignee:id,name', 'order:id,order_no']);
        $q->when($this->fv('state'), fn ($q, $v) => $this->nrScope($q, $v));
        $q->when($this->fv('category'), fn ($q, $v) => $q->where('category', $v));

        return $q;
    }

    public function nrSearchColumns(): array
    {
        return ['no', 'subject', 'name', 'phone'];
    }
}
