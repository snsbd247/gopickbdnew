<?php

namespace App\Filament\Pages;

use App\Models\CannedReply;
use App\Models\Order;
use App\Models\SocialConversation as Conv;
use App\Models\SocialMessage as Msg;
use App\Services\Social\SocialInbox;
use App\Support\Brand;
use App\Support\Permissions;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use RuntimeException;

/** Social inbox (মডিউল social_inbox, v1.48.0): বাঁয়ে তালিকা, মাঝে কথোপকথন, ডানে কাস্টমার */
class SocialInboxPage extends Page
{
    use \App\Filament\Support\SuggestsReply;

    protected static ?string $navigationIcon = 'heroicon-o-chat-bubble-left-right';
    protected static ?string $title = 'Social inbox';
    protected static ?string $slug = 'inbox';
    protected static string $view = 'filament.pages.social-inbox';
    protected static bool $shouldRegisterNavigation = false;

    public const TABS = ['open' => 'Open', 'unread' => 'Unread', 'mine' => 'Mine', 'done' => 'Done'];

    #[Url]
    public string $tab = 'open';

    #[Url]
    public string $channel = '';

    /** খোলা কথোপকথন */
    #[Url]
    public ?int $c = null;

    public string $search = '';

    public int $limit = 40;

    public string $reply = '';

    private ?Conv $active = null;

    public static function canAccess(): bool
    {
        return SocialInbox::on() && Permissions::canOpen(static::class);
    }

    public function canEdit(): bool
    {
        return Permissions::can('social_inbox', 'edit');
    }

    public function active(): ?Conv
    {
        return $this->active ??= $this->c ? Conv::with(['customer', 'assignee:id,name'])->find($this->c) : null;
    }

    public function conversations(): Collection
    {
        $s = trim($this->search);

        return Conv::with('assignee:id,name')
            ->when(isset(Conv::CHANNELS[$this->channel]), fn ($q) => $q->where('channel', $this->channel))
            ->when($s !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('phone', 'like', "%{$s}%")->orWhere('last_message', 'like', "%{$s}%")),
                fn ($q) => match ($this->tab) { // খুঁজলে সব ট্যাবে খোঁজে
                    'unread' => $q->where('status', Conv::OPEN)->where('unread', '>', 0),
                    'mine' => $q->where('status', Conv::OPEN)->where('assigned_to', auth()->id()),
                    'done' => $q->where('status', Conv::DONE),
                    default => $q->where('status', Conv::OPEN),
                })
            ->orderByDesc('last_message_at')->orderByDesc('id')->limit($this->limit + 1)->get();
    }

    public function thread(Conv $c): Collection
    {
        return $c->messages()->with('user:id,name')->orderByDesc('sent_at')->orderByDesc('id')->limit(150)->get()->reverse()->values();
    }

    public function orders(Conv $c): Collection
    {
        return $c->phone && \App\Filament\Resources\OrderResource::canAccess() ? Order::where('phone', $c->phone)->latest('id')->limit(5)->get(['id', 'order_no', 'status', 'total', 'created_at']) : collect();
    }

    /** তৈরি উত্তর: {name}, {shop} বসানো */
    public function canned(Conv $c): Collection
    {
        return CannedReply::orderBy('sort')->orderBy('id')->get()->map(fn ($r) => ['title' => $r->title, 'body' => strtr($r->body, ['{name}' => $c->name ?: 'dear customer', '{shop}' => Brand::name()])]);
    }

    public function window(Conv $c): string
    {
        return app(SocialInbox::class)->window($c);
    }

    public function open(int $id): void
    {
        $this->c = $id;
        $this->active = null;
        $this->reply = '';
        $this->resetErrorBag();
    }

    public function back(): void
    {
        $this->c = null;
        $this->active = null;
    }

    public function more(): void
    {
        $this->limit = min(400, $this->limit + 40);
    }

    public function updatedTab(): void
    {
        $this->limit = 40;
    }

    /** খোলা থাকলে পড়া হয়ে গেছে (যে উত্তর দিতে পারে শুধু তার দেখায়) */
    public function rendering(): void
    {
        if (($c = $this->active()) && $c->unread > 0 && $this->canEdit()) {
            $c->update(['unread' => 0]);
        }
    }

    public function send(bool $note = false): void
    {
        abort_unless($this->canEdit(), 403);
        $this->validate(['reply' => ['required', 'string', 'max:5000']], ['reply.required' => 'Write a message.']);
        $this->attempt(function (Conv $c) use ($note) {
            app(SocialInbox::class)->reply($c, $this->reply, auth()->user(), $note);
            $this->reply = '';
        });
    }

    protected function suggestContext(): ?array
    {
        if (! ($c = $this->active()) || $this->window($c) === 'closed') {
            return null;
        }

        return [Conv::CHANNELS[$c->channel] ?? 'chat', $this->thread($c)->whereIn('direction', [Msg::IN, Msg::OUT])
            ->map(fn (Msg $m) => [$m->direction === Msg::IN ? 'customer' : 'shop', (string) $m->body])->values()->all(), $c->phone];
    }

    public function retry(int $id): void
    {
        abort_unless($this->canEdit(), 403);
        $this->attempt(fn (Conv $c) => ($m = $c->messages()->find($id)) ? app(SocialInbox::class)->retry($m, auth()->user()) : null);
    }

    public function toggleDone(): void
    {
        abort_unless($this->canEdit(), 403);
        $this->attempt(fn (Conv $c) => app(SocialInbox::class)->setStatus($c, $c->status === Conv::DONE ? Conv::OPEN : Conv::DONE, auth()->user()));
    }

    public function assignAction(): Action
    {
        return Action::make('assign')->label('Assign')->icon('heroicon-o-user-plus')->color('gray')->size('sm')
            ->visible(fn () => $this->canEdit())->modalWidth('md')
            ->fillForm(fn () => ['assigned_to' => $this->active()?->assigned_to])
            ->form([Forms\Components\Select::make('assigned_to')->label('Staff')->placeholder('Nobody')->options(fn () => app(SocialInbox::class)->staff()->pluck('name', 'id'))])
            ->action(fn (array $data) => $this->attempt(fn (Conv $c) => app(SocialInbox::class)->assign($c, (int) ($data['assigned_to'] ?? 0) ?: null, auth()->user()), 'Saved'));
    }

    public function phoneAction(): Action
    {
        return Action::make('phone')->label(fn () => $this->active()?->phone ? 'Change number' : 'Add number')->icon('heroicon-o-phone')->color('gray')->size('sm')
            ->visible(fn () => $this->canEdit())->modalHeading('Mobile number')->modalDescription('With the number we find the customer and their orders.')->modalWidth('md')
            ->fillForm(fn () => ['phone' => $this->active()?->phone])
            ->form([Forms\Components\TextInput::make('phone')->label('Mobile number')->tel()->maxLength(20)])
            ->action(fn (array $data) => $this->attempt(fn (Conv $c) => app(SocialInbox::class)->savePhone($c, $data['phone'] ?? null), 'Saved'));
    }

    public function deleteAction(): Action
    {
        return Action::make('delete')->label('Delete')->icon('heroicon-o-trash')->color('danger')->size('sm')
            ->visible(fn () => Permissions::can('social_inbox', 'delete'))->requiresConfirmation()
            ->modalHeading('Delete this conversation?')->modalDescription('All messages and photos of this conversation are deleted here. They stay in the Facebook, Instagram or WhatsApp app.')
            ->action(function () {
                abort_unless(Permissions::can('social_inbox', 'delete'), 403);
                if ($c = $this->active()) {
                    app(SocialInbox::class)->delete($c);
                    $this->back();
                    Notification::make()->title('Conversation deleted')->success()->send();
                }
            });
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('saved')->label('Saved replies')->icon('heroicon-o-bookmark')->color('gray')->visible(fn () => $this->canEdit())
                ->modalDescription('Answers you send often. You can use {name} and {shop}.')->modalSubmitActionLabel('Save')
                ->fillForm(fn () => ['items' => CannedReply::orderBy('sort')->orderBy('id')->get(['title', 'body'])->toArray()])
                ->form([Forms\Components\Repeater::make('items')->hiddenLabel()->defaultItems(0)->maxItems(50)->addActionLabel('Add reply')->reorderable()->collapsible()
                    ->itemLabel(fn (array $state) => $state['title'] ?? null)
                    ->schema([
                        Forms\Components\TextInput::make('title')->required()->maxLength(60)->placeholder('Delivery time'),
                        Forms\Components\Textarea::make('body')->label('Message')->required()->rows(3)->maxLength(1500)->placeholder('Dear {name}, delivery takes 2–3 days.'),
                    ])])
                ->action(function (array $data) {
                    abort_unless($this->canEdit(), 403);
                    \DB::transaction(function () use ($data) {
                        CannedReply::query()->delete();
                        foreach (array_values($data['items'] ?? []) as $i => $r) {
                            CannedReply::create(['title' => $r['title'], 'body' => $r['body'], 'sort' => $i]);
                        }
                    });
                    Notification::make()->title('Saved')->success()->send();
                }),
        ];
    }

    private function attempt(callable $fn, ?string $ok = null): void
    {
        if (! $c = $this->active()) {
            return;
        }
        try {
            $fn($c);
            $this->active = null;
            $ok && Notification::make()->title($ok)->success()->send();
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }
}
