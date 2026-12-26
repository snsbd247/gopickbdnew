@php
    use App\Filament\Resources\OrderResource;
    use App\Models\SocialConversation as Conv;
    use App\Models\SocialMessage as Msg;
    use App\Services\Social\SocialInbox;
    $rows = $this->conversations();
    $hasMore = $rows->count() > $limit;
    $rows = $rows->take($limit);
    $conv = $this->active();
    $edit = $this->canEdit();
    $when = fn ($d) => ! $d ? '' : ($d->isToday() ? $d->format('g:i A') : ($d->isYesterday() ? 'Yesterday' : $d->format('M j')));
    $states = ['queued' => 'Sending…', 'sending' => 'Sending…', 'sent' => 'Sent', 'delivered' => 'Delivered', 'read' => 'Seen', 'failed' => 'Not sent'];
@endphp
<x-filament-panels::page class="nr-si-page">
    <div class="nr-si {{ $conv ? 'has-open' : '' }}" wire:poll.10s>
        {{-- তালিকা --}}
        <section class="nr-si-list" aria-label="Conversations">
            <div class="nr-si-filter">
                <input type="search" class="nr-select" wire:model.live.debounce.400ms="search" placeholder="Search name, number, message" aria-label="Search conversations">
                <div class="nr-si-tabs" role="group" aria-label="Show">
                    @foreach ($this::TABS as $k => $l)<button type="button" wire:click="$set('tab', '{{ $k }}')" class="nr-chip {{ $tab === $k ? 'is-active' : '' }}" aria-pressed="{{ $tab === $k ? 'true' : 'false' }}">{{ $l }}</button>@endforeach
                </div>
                <select class="nr-select" wire:model.live="channel" aria-label="Channel">
                    <option value="">All channels</option>
                    @foreach (Conv::CHANNELS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
                </select>
            </div>
            <div class="nr-si-rows">
                @forelse ($rows as $r)
                    <button type="button" wire:key="cv-{{ $r->id }}" wire:click="open({{ $r->id }})" class="nr-si-row {{ $conv?->id === $r->id ? 'is-on' : '' }} {{ $r->unread ? 'is-new' : '' }}">
                        <span class="nr-si-dot is-{{ $r->channel }}" aria-hidden="true">{{ ['messenger' => 'M', 'instagram' => 'I', 'whatsapp' => 'W'][$r->channel] }}</span>
                        <span class="mid">
                            <b>{{ $r->title() }}</b>
                            <span class="txt">{{ $r->last_message }}</span>
                            <small>{{ Conv::CHANNELS[$r->channel] }}@if ($r->assignee) · {{ $r->assignee->name }}@endif</small>
                        </span>
                        <span class="end"><time>{{ $when($r->last_message_at) }}</time>@if ($r->unread)<span class="cnt">{{ min(99, $r->unread) }}<span class="sr-only"> unread</span></span>@endif</span>
                    </button>
                @empty
                    <p class="nr-empty">{{ trim($search) !== '' ? 'Nothing found.' : ['unread' => 'No unread messages.', 'mine' => 'Nothing is assigned to you.', 'done' => 'No finished conversations yet.'][$tab] ?? 'No messages yet. New messages from Facebook, Instagram and WhatsApp show here by themselves.' }}</p>
                @endforelse
                @if ($hasMore)<button type="button" class="nr-chip nr-si-more" wire:click="more">Show more</button>@endif
            </div>
        </section>

        @if ($conv)
            @php
                $msgs = $this->thread($conv);
                $win = $this->window($conv);
                $orders = $this->orders($conv);
                $day = null;
            @endphp
            {{-- কথোপকথন --}}
            <section class="nr-si-chat" aria-label="Conversation with {{ $conv->title() }}">
                <header>
                    <button type="button" class="nr-chip nr-si-back" wire:click="back" aria-label="Back to the list">‹</button>
                    <span class="nr-si-dot is-{{ $conv->channel }}" aria-hidden="true">{{ ['messenger' => 'M', 'instagram' => 'I', 'whatsapp' => 'W'][$conv->channel] }}</span>
                    <span class="who"><b>{{ $conv->title() }}</b><small>{{ Conv::CHANNELS[$conv->channel] }}{{ $conv->status === Conv::DONE ? ' · Done' : '' }}</small></span>
                    @if ($edit)<x-filament::button size="sm" color="gray" wire:click="toggleDone" :icon="$conv->status === Conv::DONE ? 'heroicon-o-arrow-uturn-left' : 'heroicon-o-check'">{{ $conv->status === Conv::DONE ? 'Open again' : 'Done' }}</x-filament::button>@endif
                </header>
                <div class="nr-si-thread" wire:key="th-{{ $conv->id }}-{{ $msgs->last()?->id }}" x-data x-init="$el.scrollTop = $el.scrollHeight" tabindex="0" role="log" aria-label="Messages">
                    @foreach ($msgs as $m)
                        @if ($day !== $m->sent_at->toDateString())
                            @php $day = $m->sent_at->toDateString(); @endphp
                            <div class="nr-si-day">{{ $m->sent_at->isToday() ? 'Today' : $m->sent_at->format('M j, Y') }}</div>
                        @endif
                        @if ($m->direction === Msg::SYSTEM)
                            <div class="nr-si-day">{{ $m->body }}{{ $m->user ? ' · '.$m->user->name : '' }} · {{ $m->sent_at->format('g:i A') }}</div>
                        @else
                            <article class="nr-si-msg is-{{ $m->direction }} {{ $m->status === 'failed' ? 'is-failed' : '' }}" wire:key="m-{{ $m->id }}">
                                @if ($m->direction === Msg::NOTE)<b class="tag">Internal note</b>@endif
                                @foreach ($m->attachments ?? [] as $i => $f)
                                    @php
                                        $src = isset($f['path']) ? route('admin.inbox.file', [$m->id, $i]) : null;
                                        $mime = (string) ($f['mime'] ?? '');
                                    @endphp
                                    @if ($src && str_starts_with($mime, 'image/'))
                                        <a href="{{ $src }}" target="_blank" rel="noopener"><img src="{{ $src }}" alt="Photo from the conversation" loading="lazy"></a>
                                    @elseif ($src && (str_starts_with($mime, 'audio/') || $mime === 'video/mp4'))
                                        <audio controls preload="none" src="{{ $src }}"></audio>
                                    @elseif ($src)
                                        <a class="file" href="{{ $src }}" target="_blank" rel="noopener">{{ ($f['title'] ?? '') ?: 'Open file' }}</a>
                                    @elseif (! empty($f['gone']))
                                        <span class="file muted">File removed (older than {{ SocialInbox::MEDIA_DAYS }} days)</span>
                                    @elseif (! empty($f['url']))
                                        <a class="file" href="{{ $f['url'] }}" target="_blank" rel="noopener noreferrer">{{ ($f['title'] ?? '') ?: (['image' => 'Photo', 'video' => 'Video', 'audio' => 'Voice message', 'story_mention' => 'Mentioned you in a story'][$f['type'] ?? ''] ?? 'Open link') }}</a>
                                    @else
                                        <span class="file muted">{{ ucfirst($f['type'] ?? 'File') }} — see it in the {{ Conv::CHANNELS[$conv->channel] }} app</span>
                                    @endif
                                @endforeach
                                @if ($m->body !== '' && $m->body !== null)<div class="body">{!! nl2br(e($m->body)) !!}</div>@endif
                                <footer>
                                    <time>{{ $m->sent_at->format('g:i A') }}</time>
                                    @if ($m->direction !== Msg::IN)<span>{{ $m->user?->name ?? 'From the app' }}</span>@endif
                                    @if ($m->direction === Msg::OUT)<span>{{ $states[$m->status] ?? $m->status }}</span>@endif
                                </footer>
                                @if ($m->status === 'failed')
                                    <p class="err">{{ $m->error }} @if ($edit && $win !== 'closed')<button type="button" wire:click="retry({{ $m->id }})" wire:loading.attr="disabled">Send again</button>@endif</p>
                                @endif
                            </article>
                        @endif
                    @endforeach
                </div>
                @if ($edit)
                    <form class="nr-si-reply" wire:submit="send(false)">
                        @if ($win === 'closed')
                            <p class="hint">Meta allows replies only within 24 hours of the customer's last message. Call them, or wait until they write again. You can still add an internal note.</p>
                        @elseif ($win === 'human')
                            <p class="hint">More than 24 hours old: this goes as a human agent reply (allowed for 7 days). No offers or ads.</p>
                        @endif
                        @php $canned = $this->canned($conv); @endphp
                        @if ($canned->isNotEmpty() && $win !== 'closed')
                            <select class="nr-select" aria-label="Use a saved reply" x-data x-on:change="if ($el.value) { $wire.set('reply', ($wire.reply ? $wire.reply + '\n' : '') + $el.value, false); $el.value = '' }">
                                <option value="">Saved replies…</option>
                                @foreach ($canned as $r)<option value="{{ $r['body'] }}">{{ $r['title'] }}</option>@endforeach
                            </select>
                        @endif
                        <label for="nr-si-text" class="sr-only">Message</label>
                        <textarea id="nr-si-text" wire:model="reply" rows="3" maxlength="5000" placeholder="{{ $win === 'closed' ? 'Write an internal note…' : 'Write a reply…' }}"
                            @if ($win !== 'closed') x-data x-on:keydown.enter="if ($event.ctrlKey || $event.metaKey) { $event.preventDefault(); $wire.send(false) }" @endif></textarea>
                        @error('reply')<p class="err">{{ $message }}</p>@enderror
                        <div class="row">
                            @if ($win !== 'closed' && $this->canSuggest())<x-filament::button color="gray" type="button" icon="heroicon-o-sparkles" class="nr-sug" wire:click="suggest" wire:target="suggest" wire:loading.attr="disabled">Suggest reply</x-filament::button>@endif
                            <x-filament::button color="gray" type="button" wire:click="send(true)">Internal note</x-filament::button>
                            @if ($win !== 'closed')<x-filament::button type="submit" icon="heroicon-o-paper-airplane">Send</x-filament::button>@endif
                        </div>
                    </form>
                @endif
            </section>

            {{-- কাস্টমার --}}
            <aside class="nr-si-side" aria-label="Customer">
                <dl>
                    <dt>Mobile</dt><dd>@if ($conv->phone)<a href="tel:{{ $conv->phone }}">{{ $conv->phone }}</a>@else Not known yet @endif</dd>
                    <dt>Customer</dt>
                    <dd>
                        @if ($conv->customer)
                            {{ $conv->customer->name }}<span class="nr-sub-line muted">{{ $conv->customer->total_orders }} orders · {{ $conv->customer->delivered_orders }} delivered · {{ $conv->customer->returned_orders }} returned</span>
                            @if ($conv->customer->is_blocked){{ \App\Filament\Support\Ui::pill('Blocked', 'red') }}@endif
                        @else {{ $conv->phone ? 'New customer' : '—' }} @endif
                    </dd>
                    <dt>Staff</dt><dd>{{ $conv->assignee?->name ?? 'Nobody' }}</dd>
                </dl>
                <div class="btns">
                    @if (\App\Support\SalesChannels::online() && OrderResource::canCreate())
                        <x-filament::button tag="a" size="sm" icon="heroicon-o-shopping-cart" :href="OrderResource::getUrl('create', ['inbox' => $conv->id])">Create order</x-filament::button>
                    @endif
                    {{ $this->phoneAction }} {{ $this->assignAction }} {{ $this->deleteAction }}
                </div>
                @if ($orders->isNotEmpty())
                    <h3>Last orders</h3>
                    <ul>
                        @foreach ($orders as $o)
                            <li><a href="{{ OrderResource::getUrl('view', ['record' => $o]) }}">#{{ $o->order_no }}</a> <span class="nr-pill st-{{ $o->status }}">{{ \App\Models\Order::STATUSES[$o->status] ?? $o->status }}</span><small>৳{{ number_format((float) $o->total) }} · {{ $o->created_at->format('M j') }}</small></li>
                        @endforeach
                    </ul>
                @endif
            </aside>
        @else
            <section class="nr-si-chat nr-si-none"><p>Choose a conversation from the list.</p></section>
        @endif
    </div>
</x-filament-panels::page>
