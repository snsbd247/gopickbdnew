<?php

namespace App\Services\Crm;

use App\Filament\Resources\LeadResource;
use App\Filament\Support\CustomerPick;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Quotation;
use App\Models\User;
use App\Support\Modules;
use App\Support\Permissions;
use App\Support\Phone;
use App\Support\StaffBell;
use App\Sync\Node;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** সম্ভাব্য কাস্টমার: কথা, পরের ফোন, ধাপ; জিতলে কাস্টমার (মডিউল crm, plan.md §১৪.ঠ ১৫) */
class Crm
{
    public const MODULE = 'crm';

    public static function on(): bool
    {
        return Modules::enabled(self::MODULE) && ! Node::isLocal();
    }

    /** "সবার লিড" অনুমতি না থাকলে শুধু নিজের */
    public static function mine(Builder $q, ?User $u): Builder
    {
        return Permissions::allows($u, 'crm', 'all') ? $q : $q->where('owner_id', $u?->id ?? 0);
    }

    public static function canSee(Lead $l, ?User $u): bool
    {
        return Permissions::allows($u, 'crm', 'all') || ($u && (int) $l->owner_id === (int) $u->id);
    }

    /** @param  array<string, mixed>  $d */
    public function save(?Lead $l, array $d, User $by): Lead
    {
        $phone = Phone::normalize((string) ($d['phone'] ?? '')) ?: throw new RuntimeException('Enter a valid mobile number.');
        if ($same = Lead::with('owner')->where('phone', $phone)->whereIn('stage', Lead::OPEN)->when($l, fn ($q) => $q->whereKeyNot($l->id))->first()) {
            throw new RuntimeException('This number already has an open lead'.($same->owner ? ' with '.$same->owner->name : '').'.');
        }
        $data = ['phone' => $phone, 'name' => trim((string) $d['name']), 'source' => isset(Lead::SOURCES[$d['source'] ?? '']) ? $d['source'] : 'other', 'value' => round(max(0, (float) ($d['value'] ?? 0)), 2)]
            + collect($d)->only(['company', 'email', 'address', 'interest', 'next_call_at', 'note'])->all();
        // অন্যের নামে লিড দেয়া শুধু "সবার লিড" অনুমতিতে
        $owner = Permissions::allows($by, 'crm', 'all') ? ($d['owner_id'] ?? $l?->owner_id) : ($l?->owner_id ?? $by->id);
        if ($l) {
            $l->fill($data + ['owner_id' => $owner]);
            $l->isDirty('next_call_at') ? $l->reminded_on = null : null;
            $l->save();

            return $l;
        }

        return Lead::create($data + ['owner_id' => $owner ?: $by->id, 'created_by' => $by->id, 'customer_id' => Customer::where('phone', $phone)->value('id')]);
    }

    /** ফোন বা নোট; পরের ফোনের সময় সাথে */
    public function note(Lead $l, string $kind, string $body, ?string $next, User $by): void
    {
        if (trim($body) === '') {
            throw new RuntimeException('Write what was said.');
        }
        DB::transaction(function () use ($l, $kind, $body, $next, $by) {
            $l->notes()->create(['kind' => $kind === 'call' ? 'call' : 'note', 'body' => mb_substr(trim($body), 0, 1000), 'created_by' => $by->id]);
            $l->update(['next_call_at' => $next ? Carbon::parse($next) : null, 'reminded_on' => null] + ($kind === 'call' && $l->stage === 'new' ? ['stage' => 'talked'] : []));
        });
    }

    public function move(Lead $l, string $stage, User $by, ?string $why = null): void
    {
        if (! isset(Lead::STAGES[$stage]) || $l->stage === $stage) {
            return;
        }
        if ($stage === 'lost' && blank($why)) {
            throw new RuntimeException('Write why it was lost.');
        }
        DB::transaction(function () use ($l, $stage, $by, $why) {
            $open = in_array($stage, Lead::OPEN, true);
            if ($open && ! $l->isOpen() && Lead::where('phone', $l->phone)->whereIn('stage', Lead::OPEN)->exists()) {
                throw new RuntimeException('This number already has another open lead.');
            }
            $l->notes()->create(['kind' => 'stage', 'body' => mb_substr(Lead::STAGES[$l->stage][0].' → '.Lead::STAGES[$stage][0].($why ? ': '.$why : ''), 0, 1000), 'created_by' => $by->id]);
            $l->update(['stage' => $stage, 'lost_reason' => $stage === 'lost' ? mb_substr((string) $why, 0, 200) : null, 'closed_at' => $open ? null : now()] + ($open ? [] : ['next_call_at' => null]));
        });
    }

    /** জিতলে কাস্টমার তালিকায় (আগে থেকে থাকলে সেটাই) */
    public function win(Lead $l, User $by): Customer
    {
        return DB::transaction(function () use ($l, $by) {
            $c = CustomerPick::save(['phone' => $l->phone, 'name' => $l->name, 'address' => $l->address]);
            blank($c->email) && $l->email ? $c->update(['email' => $l->email]) : null;
            $l->update(['customer_id' => $c->id]);
            $this->move($l, 'won', $by);

            return $c;
        });
    }

    /** লিড থেকে কোটেশন বানানো হলে */
    public function quoted(Lead $l, Quotation $q, User $by): void
    {
        $l->update(['quotation_id' => $q->id]);
        $l->stage === 'offer' ? $l->notes()->create(['kind' => 'note', 'body' => 'Quotation '.$q->quote_no, 'created_by' => $by->id]) : $this->move($l, 'offer', $by, 'quotation '.$q->quote_no);
    }

    /** crm:remind (সকালে): আজ যাদের ফোন করার কথা, দায়িত্বে থাকা স্টাফকে */
    public function remind(): int
    {
        if (! self::on()) {
            return 0;
        }
        $n = 0;
        $rows = Lead::with('owner')->whereIn('stage', Lead::OPEN)->where('next_call_at', '<=', now()->endOfDay())->where(fn ($q) => $q->whereNull('reminded_on')->orWhereDate('reminded_on', '<', today()))->get();
        foreach ($rows->groupBy('owner_id') as $list) {
            $u = $list->first()->owner;
            if ($u && $u->is_active && Permissions::allows($u, 'crm', 'view')) {
                StaffBell::tell(collect([$u]), $list->count() === 1 ? 'Call '.$list->first()->name.' today' : $list->count().' leads to call today', $list->take(5)->pluck('name')->implode(', '), LeadResource::getUrl(panel: 'admin').'?card=today', 'heroicon-o-phone');
                $n++;
            }
            Lead::whereKey($list->modelKeys())->update(['reminded_on' => today()]);
        }

        return $n;
    }
}
