<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Ledgers\CustomerLedger;
use App\Filament\Support\Ui;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Services\Due\DueBook as Book;
use App\Services\Report\DashboardData;
use App\Services\Settings\SettingsRepository;
use App\Support\Permissions;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use RuntimeException;

/**
 * Due book (মডিউল due_book, plan.md §১৪.জ): যাদের কাছে টাকা পাওনা — এক তালিকায় বাকি, বয়স, পরের কিস্তি,
 * শেষ আদায়, শেষ রিমাইন্ডার; সারি থেকে আদায়, কিস্তি, SMS। সেটিং: নিজে থেকে রিমাইন্ডার।
 */
class DueBook extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $navigationIcon = 'heroicon-o-book-open';
    protected static ?string $title = 'Due book';
    protected static ?string $slug = 'due-book';
    protected static string $view = 'filament.pages.due-book';
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return Book::on() && Permissions::canOpen(static::class);
    }

    /** এক পেজে একই কাস্টমারের হিসাব একবার (Filament প্রতিটা ঘর কয়েকবার হিসাব করে) */
    private array $rowMemo = [];

    private function row(string $what, Customer $c, callable $get): mixed
    {
        $k = $what.':'.$c->id;
        if (! array_key_exists($k, $this->rowMemo)) {
            $this->rowMemo[$k] = $get();
        }

        return $this->rowMemo[$k];
    }

    private static function canEdit(): bool
    {
        return Permissions::can('due_book', 'edit');
    }

    private static function money(float $v): string
    {
        return '৳ '.DashboardData::bdt($v);
    }

    public function totals(): array
    {
        return Book::totals();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Book::customers())
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('d.due'))
            ->searchPlaceholder('Search name or phone...')
            ->emptyStateHeading('No dues')
            ->emptyStateDescription('Shop (POS) bills sold on due appear here until they are paid.')
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('Customer')->searchable(['customers.name', 'customers.phone'])
                    ->description(fn (Customer $r) => $r->phone)->extraAttributes(['class' => 'nr-col-cust']),
                Tables\Columns\TextColumn::make('bills')->label('Bills')->alignCenter(),
                Tables\Columns\TextColumn::make('due')->label('Due')->sortable(query: fn (Builder $query, string $direction) => $query->orderBy('d.due', $direction))
                    ->formatStateUsing(fn ($state) => self::money((float) $state))->weight('bold')->extraAttributes(['class' => 'nr-col-amt']),
                Tables\Columns\TextColumn::make('oldest')->label('Oldest due')->html()->sortable(query: fn (Builder $query, string $direction) => $query->orderBy('d.oldest', $direction))
                    ->formatStateUsing(function ($state) {
                        $days = (int) now()->diffInDays(\Carbon\Carbon::parse($state), true);

                        return new HtmlString(Ui::pill($days.' '.($days === 1 ? 'day' : 'days'), $days > 60 ? 'red' : ($days > 30 ? 'amber' : 'green'))->toHtml()
                            .'<span class="nr-sub-line muted">'.e(\Carbon\Carbon::parse($state)->format('M j, Y')).'</span>');
                    }),
                Tables\Columns\TextColumn::make('next')->label('Next instalment')->html()
                    ->state(function (Customer $r) {
                        $n = $this->row('next', $r, fn () => Book::nextInstalment($r));
                        if (! $n) {
                            return new HtmlString('<span class="nr-dash-empty">—</span>');
                        }
                        [$label, $tone] = match ($n['state']) {
                            'overdue' => ['Overdue', 'red'], 'due_today' => ['Today', 'amber'], default => ['Upcoming', 'blue'],
                        };

                        return new HtmlString(Ui::pill($label, $tone)->toHtml().'<span class="nr-sub-line">'.e($n['date']->format('M j, Y')).' · '.e(self::money($n['left'])).'</span>');
                    }),
                Tables\Columns\TextColumn::make('last_paid')->label('Last paid')->visibleFrom('xl')
                    ->formatStateUsing(fn ($state) => $state ? \Carbon\Carbon::parse($state)->format('M j, Y') : '—')->placeholder('—'),
                Tables\Columns\TextColumn::make('reminded')->label('Last reminder')->visibleFrom('xl')->html()
                    ->state(function (Customer $r) {
                        $l = $this->row('reminder', $r, fn () => app(Book::class)->lastReminder($r));

                        return new HtmlString($l ? e($l->created_at->format('M j, Y')).($l->status === 'failed' ? ' '.Ui::pill('Failed', 'red')->toHtml() : '') : '<span class="nr-dash-empty">—</span>');
                    }),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('age')->label('Oldest due')
                    ->options(['30' => 'Up to 30 days', '60' => '31–60 days', 'old' => 'Over 60 days'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        '30' => $query->where('d.oldest', '>=', now()->subDays(30)),
                        '60' => $query->where('d.oldest', '<', now()->subDays(30))->where('d.oldest', '>=', now()->subDays(60)),
                        'old' => $query->where('d.oldest', '<', now()->subDays(60)),
                        default => $query,
                    }),
                Tables\Filters\Filter::make('overdue')->label('Instalment overdue')->toggle()
                    ->query(fn (Builder $query) => $query->whereIn('customers.id', Book::overdueInstalments()->pluck('order.customer_id')->unique()->all() ?: [0])),
            ])
            ->actions([
                Tables\Actions\Action::make('collect')->label('Collect')->icon('heroicon-o-banknotes')->color('success')->button()->size('sm')
                    ->visible(fn () => self::canEdit())
                    ->modalHeading(fn (Customer $r) => 'Collect due — '.$r->name)
                    ->modalDescription(fn (Customer $r) => 'Total due '.self::money((float) $r->due).'. The money goes to the oldest bill first.')
                    ->form(fn (Customer $r) => [
                        Forms\Components\TextInput::make('amount')->numeric()->minValue(0.01)->maxValue(round((float) $r->due, 2))->prefix('৳')->required()->default(round((float) $r->due, 2)),
                        Forms\Components\Select::make('method')->options(collect(OrderPayment::METHODS)->except('wallet')->all())->default('cash')->required(),
                        Forms\Components\TextInput::make('reference')->maxLength(100)->placeholder('TrxID / card last 4'),
                    ])
                    ->action(function (Customer $r, array $data) {
                        try {
                            $got = app(Book::class)->collect($r, (float) $data['amount'], $data['method'], $data['reference'] ?? null, auth()->user());
                            Notification::make()->title(self::money($got).' collected from '.$r->name)->success()->send();
                        } catch (RuntimeException $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
                Tables\Actions\Action::make('remind')->label('SMS reminder')->iconButton()->icon('heroicon-o-chat-bubble-left-ellipsis')->color('gray')->tooltip('Send SMS reminder')
                    ->visible(fn () => self::canEdit() && Book::canSend())
                    ->requiresConfirmation()
                    ->modalHeading(fn (Customer $r) => 'Send reminder to '.$r->name.'?')
                    ->modalDescription(fn (Customer $r) => new HtmlString('<span class="nr-bn">'.e(app(Book::class)->message($r)).'</span>'))
                    ->modalSubmitActionLabel('Send SMS')
                    ->action(function (Customer $r) {
                        try {
                            app(Book::class)->remind($r, auth()->user());
                            Notification::make()->title('Reminder is being sent')->success()->send();
                        } catch (RuntimeException $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
                Tables\Actions\Action::make('instalments')->label('Instalments')->iconButton()->icon('heroicon-o-calendar-days')->color('gray')->tooltip('Instalments')
                    ->modalHeading(fn (Customer $r) => 'Instalments — '.$r->name)
                    ->modalDescription(fn (Customer $r) => new HtmlString(view('filament.partials.due-instalments', ['bills' => Book::billsOf($r)])->render()))
                    ->modalSubmitAction(fn ($action) => self::canEdit() ? $action->label('Save plan') : false)
                    ->form(fn (Customer $r) => self::canEdit() ? [
                        Forms\Components\Select::make('order_id')->label('Bill')->required()
                            ->options(Book::billsOf($r)->mapWithKeys(fn (Order $o) => [$o->id => '#'.$o->order_no.' — due '.self::money($o->posDue())])->all())
                            ->default(Book::billsOf($r)->first()?->id)->selectablePlaceholder(false),
                        Forms\Components\Select::make('count')->label('Number of instalments')->required()->default(3)
                            ->options([0 => 'Remove instalments'] + collect(range(2, 12))->mapWithKeys(fn ($n) => [$n => $n.' instalments'])->all()),
                        Forms\Components\DatePicker::make('first')->label('First date')->required()->native(false)->minDate(today())->default(today()->addMonthNoOverflow())
                            ->displayFormat('d M Y'),
                        Forms\Components\Select::make('every')->label('Every')->required()->default(30)
                            ->options([7 => 'Week', 15 => '15 days', 30 => 'Month']),
                    ] : [])
                    ->action(function (Customer $r, array $data) {
                        $o = Order::where('customer_id', $r->id)->find($data['order_id'] ?? 0);
                        try {
                            if (! $o) {
                                throw new RuntimeException('Bill not found.');
                            }
                            $rows = app(Book::class)->makePlan($o, (int) $data['count'], (string) $data['first'], (int) $data['every'], auth()->user());
                            Notification::make()->title($rows->isEmpty() ? 'Instalments removed' : $rows->count().' instalments saved for #'.$o->order_no)->success()->send();
                        } catch (RuntimeException $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
                Tables\Actions\Action::make('ledger')->label('Ledger')->iconButton()->icon('heroicon-o-document-text')->color('gray')->tooltip('Customer ledger')
                    ->visible(fn () => CustomerLedger::canAccess())
                    ->url(fn (Customer $r) => CustomerLedger::getUrl(['party' => $r->id, 'from' => now()->subYears(20)->startOfYear()->toDateString()])),
            ]);
    }

    protected function getHeaderActions(): array
    {
        $s = app(SettingsRepository::class);

        return [
            Actions\Action::make('settings')->label('Reminder settings')->icon('heroicon-o-cog-6-tooth')->color('gray')
                ->visible(fn () => self::canEdit())
                ->modalHeading('SMS reminders')
                ->modalDescription('Automatic reminders go once a day at 10:30 AM from the main site: on an instalment date (and after it), and when the oldest due is older than the days below.')
                ->fillForm(fn () => [
                    'auto' => $s->get('due.auto_remind') === '1',
                    'overdue_days' => $s->get('due.overdue_days') ?: 30,
                    'remind_every' => $s->get('due.remind_every') ?: 7,
                    'message' => $s->get('due.reminder_message') ?: Book::DEFAULT_MESSAGE,
                ])
                ->form([
                    Forms\Components\Toggle::make('auto')->label('Send reminders automatically'),
                    Forms\Components\TextInput::make('overdue_days')->label('Remind when the oldest due is older than (days)')->numeric()->minValue(1)->maxValue(365)->required(),
                    Forms\Components\TextInput::make('remind_every')->label('Do not remind the same customer again within (days)')->numeric()->minValue(1)->maxValue(90)->required(),
                    Forms\Components\Textarea::make('message')->label('SMS text')->rows(3)->required()->maxLength(480)
                        ->helperText('You can use {name}, {shop}, {due}, {next} (next instalment date and amount), {phone}.'),
                ])
                ->action(function (array $data) use ($s) {
                    $s->set('due.auto_remind', ! empty($data['auto']) ? '1' : null);
                    $s->set('due.overdue_days', (string) (int) $data['overdue_days']);
                    $s->set('due.remind_every', (string) (int) $data['remind_every']);
                    $msg = trim((string) $data['message']);
                    $s->set('due.reminder_message', $msg === Book::DEFAULT_MESSAGE ? null : $msg);
                    Notification::make()->title('Saved')->success()->send();
                }),
        ];
    }
}
