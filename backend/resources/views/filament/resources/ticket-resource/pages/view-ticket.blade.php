@php
    use App\Models\Ticket;
    use App\Models\TicketMessage;
    use App\Filament\Resources\TicketResource;
    $t = $this->record->loadMissing(['messages.user:id,name', 'order:id,order_no,status,total', 'assignee:id,name', 'customer:id,total_orders']);
    $late = TicketResource::isLate($t);
@endphp
<x-filament-panels::page class="nr-tk">
    <div class="nr-tk-grid">
        <section class="nr-tk-thread" aria-label="Conversation">
            @foreach ($t->messages as $m)
                @if ($m->author === TicketMessage::SYSTEM)
                    <div class="nr-tk-sys">{{ $m->body }} · {{ $m->user?->name }} · {{ $m->created_at->format('M j, g:i A') }}</div>
                @else
                    <article class="nr-tk-msg is-{{ $m->author }}">
                        <header>
                            <b>{{ $m->author === TicketMessage::CUSTOMER ? $t->name : ($m->user?->name ?? 'Staff') }}</b>
                            @if ($m->author === TicketMessage::NOTE)<span class="nr-pill st-pending">Internal note</span>@endif
                            @if ($m->sms_sent)<span class="nr-pill st-confirmed">SMS sent</span>@endif
                            <time>{{ $m->created_at->format('M j, Y g:i A') }}</time>
                        </header>
                        <div class="body">{!! nl2br(e($m->body)) !!}</div>
                    </article>
                @endif
            @endforeach

            @if ($this->canEdit())
                <form class="nr-tk-reply" wire:submit="send('reply')">
                    <label for="nr-tk-reply" class="sr-only">Reply</label>
                    <textarea id="nr-tk-reply" wire:model="reply" rows="4" maxlength="5000" placeholder="Write a reply to the customer, or an internal note..."></textarea>
                    @error('reply')<p class="err">{{ $message }}</p>@enderror
                    <div class="row">
                        <label class="sms"><input type="checkbox" wire:model="sms"> Also tell the customer by SMS</label>
                        <span class="btns">
                            @if ($this->canSuggest())<x-filament::button color="gray" type="button" icon="heroicon-o-sparkles" wire:click="suggest" wire:target="suggest" wire:loading.attr="disabled">Suggest reply</x-filament::button>@endif
                            <x-filament::button color="gray" wire:click="send('note')" type="button">Internal note</x-filament::button>
                            <x-filament::button color="success" wire:click="send('solve')" type="button">Reply &amp; solve</x-filament::button>
                            <x-filament::button type="submit">Reply</x-filament::button>
                        </span>
                    </div>
                    @if ($t->status === Ticket::CLOSED)<p class="hint">This ticket is closed. Change the status to reply.</p>@endif
                </form>
            @endif
        </section>

        <aside class="nr-tk-side">
            <dl>
                <dt>Status</dt><dd>{{ TicketResource::statusHtml($t) }} @if ($late)<span class="nr-pill st-cancelled">Late</span>@endif</dd>
                <dt>Topic</dt><dd>{{ Ticket::CATEGORIES[$t->category] ?? $t->category }} · {{ Ticket::PRIORITIES[$t->priority] ?? $t->priority }} priority</dd>
                <dt>Customer</dt><dd>{{ $t->name }}<br><a href="tel:{{ $t->phone }}">{{ $t->phone }}</a>@if ($t->customer) · {{ $t->customer->total_orders }} orders @endif</dd>
                @if ($t->order)
                    <dt>Order</dt><dd><a href="{{ \App\Filament\Resources\OrderResource::getUrl('view', ['record' => $t->order]) }}">#{{ $t->order->order_no }}</a> <span class="nr-pill st-{{ $t->order->status }}">{{ \App\Models\Order::STATUSES[$t->order->status] ?? $t->order->status }}</span></dd>
                @endif
                <dt>Staff</dt><dd>{{ $t->assignee?->name ?? 'Unassigned' }}</dd>
                <dt>Opened</dt><dd>{{ $t->created_at->format('M j, Y g:i A') }} · {{ ['website' => 'Customer (website)', 'phone' => 'Staff (phone)', 'admin' => 'Staff'][$t->source] ?? $t->source }}</dd>
                <dt>First reply</dt><dd>{{ $t->first_response_at ? \App\Services\Helpdesk\Helpdesk::hours($t->created_at->diffInMinutes($t->first_response_at) / 60).' after opening' : 'Not yet' }}</dd>
                @if ($t->solved_at)<dt>Solved</dt><dd>{{ \App\Services\Helpdesk\Helpdesk::hours($t->created_at->diffInMinutes($t->solved_at) / 60) }} after opening</dd>@endif
            </dl>
        </aside>
    </div>
</x-filament-panels::page>
