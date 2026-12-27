<?php

namespace App\Filament\Resources\MemberResource\Pages;

use App\Filament\Resources\MemberResource;
use App\Filament\Support\CustomerPick;
use App\Filament\Support\NrListPage;
use App\Models\Customer;
use App\Models\Member;
use App\Models\MemberTier;
use App\Services\Membership\Membership;
use App\Support\Permissions;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Builder;
use RuntimeException;

class ManageMembers extends ManageRecords
{
    use NrListPage;

    protected static string $resource = MemberResource::class;

    private const JOIN_MANY = 2000;

    public function nrMeta(): array
    {
        return ['title' => 'Members', 'subtitle' => 'Scan the card in POS: the customer is chosen and the discount comes by itself', 'icon' => 'heroicon-o-identification', 'unit' => 'members', 'search' => 'Search name, phone or card no...'];
    }

    public function nrButtons(): array
    {
        return Permissions::can('members', 'create') ? [
            ['label' => 'Add many', 'icon' => 'heroicon-o-users', 'action' => 'joinMany'],
            ['label' => 'Add member', 'icon' => 'heroicon-o-plus', 'action' => 'join', 'solid' => true],
        ] : [];
    }

    public function joinAction(): Action
    {
        return Action::make('join')->modalHeading('Add member')->modalSubmitActionLabel('Add')->form(CustomerPick::fields())
            ->action(fn (array $data) => $this->run(function () use ($data) {
                $c = app(Membership::class)->join(CustomerPick::save($data));

                return $c->name.' is a member. Card '.$c->member_no;
            }));
    }

    public function joinManyAction(): Action
    {
        return Action::make('joinMany')->modalHeading('Add good customers as members')->modalSubmitActionLabel('Add them')->fillForm(['min' => 10000])
            ->form([Forms\Components\TextInput::make('min')->label('Everyone who has bought at least')->numeric()->minValue(1)->required()->prefix('৳')->live(debounce: 600)
                ->helperText(fn ($state) => number_format($this->manyQuery((float) $state)->count()).' customers. At most '.number_format(self::JOIN_MANY).' at a time. No SMS is sent.')])
            ->action(fn (array $data) => $this->run(function () use ($data) {
                $m = app(Membership::class);
                $n = $this->manyQuery((float) $data['min'])->orderByDesc('total_spent')->limit(self::JOIN_MANY)->get()->each(fn ($c) => $m->join($c))->count();

                return $n.' members added';
            }));
    }

    private function manyQuery(float $min): Builder
    {
        return Customer::whereNull('member_no')->where('is_blocked', false)->where('phone', 'regexp', '^01[3-9][0-9]{8}$')->where('total_spent', '>=', max(1, $min));
    }

    private function run(callable $fn): void
    {
        abort_unless(Permissions::can('members', 'create'), 403);
        try {
            Notification::make()->title($fn())->success()->send();
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
            throw new Halt;
        }
    }

    public function nrCards(): array
    {
        $by = Member::selectRaw('member_tier_id, count(*) n')->groupBy('member_tier_id')->pluck('n', 'member_tier_id');

        return [['All members', Member::count(), 'pink', 'heroicon-o-users', null],
            ...MemberTier::orderByDesc('min_spent')->limit(4)->get()->map(fn ($t, $i) => [mb_strimwidth($t->name, 0, 15, '…'), (int) ($by[$t->id] ?? 0), ['amber', 'green', 'blue', 'violet'][$i], 'heroicon-o-star', 't'.$t->id])->all()];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return str_starts_with($card, 't') ? $q->where('member_tier_id', (int) substr($card, 1)) : $q;
    }

    public function nrApply(Builder $q): Builder
    {
        return $q->with('tier');
    }

    public function nrSearchColumns(): array
    {
        return ['name', 'phone', 'member_no'];
    }
}
