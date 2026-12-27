<?php

namespace App\Filament\Resources;

use App\Filament\Resources\MemberResource\Pages;
use App\Filament\Support\ModuleAccess;
use App\Filament\Support\Ui;
use App\Models\Customer;
use App\Models\Member;
use App\Models\MemberTier;
use App\Services\Membership\Membership;
use App\Support\Permissions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** মেম্বার তালিকা আর কার্ড (মডিউল membership) */
class MemberResource extends Resource
{
    use ModuleAccess;

    public const MODULE = 'membership';

    protected static ?string $model = Member::class;
    protected static ?string $navigationIcon = 'heroicon-o-identification';
    protected static ?string $modelLabel = 'member';
    protected static ?string $slug = 'members';
    protected static bool $shouldRegisterNavigation = false;

    public static function canEdit($record): bool
    {
        return false; // নাম-ফোন Customers পেজ থেকে
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('member_since', 'desc')->columns([
            Tables\Columns\TextColumn::make('name')->weight('bold')->description(fn (Member $r) => $r->phone),
            Tables\Columns\TextColumn::make('member_no')->label('Card no.')->copyable(),
            Tables\Columns\TextColumn::make('tier.name')->label('Tier')->placeholder('No tier')->html()->formatStateUsing(fn ($state, Member $record) => Ui::pill($state.' · '.$record->tier->percent(), $record->member_tier_fixed ? 'blue' : 'green'))
                ->description(fn (Member $r) => $r->member_tier_fixed ? 'Set by hand' : null),
            Tables\Columns\TextColumn::make('total_spent')->label('Bought in all')->alignEnd()->sortable()->formatStateUsing(fn ($state) => Ui::money($state)),
            Tables\Columns\TextColumn::make('member_since')->label('Since')->date('M j, Y')->sortable(),
        ])->actions([
            Tables\Actions\Action::make('printCard')->iconButton()->icon('heroicon-o-printer')->color('gray')->tooltip('Print card')->url(fn (Member $r) => route('admin.members.card', $r->id))->openUrlInNewTab(),
            Tables\Actions\Action::make('changeTier')->iconButton()->icon('heroicon-o-star')->color('gray')->tooltip('Change tier')->visible(fn () => Permissions::can('members', 'edit'))
                ->modalHeading(fn (Member $r) => $r->name)->modalDescription(function (Member $r) {
                    $m = app(Membership::class);
                    $next = $m->next($r);

                    return 'Bought '.Ui::money($m->spent($r)).($m->periodDays() ? ' in '.$m->periodDays().' days.' : '.').($next ? ' '.Ui::money($next[1]).' more for '.$next[0]->name.'.' : '');
                })
                ->fillForm(fn (Member $r) => ['tier' => $r->member_tier_fixed ? $r->member_tier_id : null])
                ->form([Forms\Components\Select::make('tier')->options(fn () => MemberTier::orderBy('min_spent')->get()->mapWithKeys(fn ($t) => [$t->id => $t->name.' ('.$t->percent().')']))->placeholder('By buying (moves by itself)')])
                ->action(function (Member $r, array $data) {
                    abort_unless(Permissions::can('members', 'edit'), 403);
                    app(Membership::class)->fix(Customer::findOrFail($r->id), $data['tier'] ? (int) $data['tier'] : null);
                    Notification::make()->title('Saved')->success()->send();
                }),
            Tables\Actions\Action::make('leave')->iconButton()->icon('heroicon-o-x-mark')->color('danger')->tooltip('Remove from membership')->visible(fn () => Permissions::can('members', 'delete'))->requiresConfirmation()
                ->modalDescription('The card stops working. The customer and old bills stay.')
                ->action(function (Member $r) {
                    abort_unless(Permissions::can('members', 'delete'), 403);
                    app(Membership::class)->leave(Customer::findOrFail($r->id));
                    Notification::make()->title('Removed')->success()->send();
                }),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageMembers::route('/')];
    }
}
