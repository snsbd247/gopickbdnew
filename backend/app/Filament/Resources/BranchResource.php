<?php

namespace App\Filament\Resources;

use App\Filament\Resources\BranchResource\Pages;
use App\Filament\Support\ModuleAccess;
use App\Filament\Support\Ui;
use App\Models\Branch;
use App\Models\Order;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Branches;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

/**
 * শাখা (Multi-branch মডিউল, plan.md §১৪.ছ): নাম, কোড (অর্ডার নম্বরে), ঠিকানা, স্টাফ।
 * নতুন শাখায় নিজে থেকে একটা গুদাম হয়; শাখার ক্যাশ হিসাব প্রথম নগদ লেনদেনে তৈরি হয়।
 */
class BranchResource extends Resource
{
    use ModuleAccess;

    public const MODULE = 'branches';

    protected static ?string $model = Branch::class;
    protected static ?string $navigationIcon = 'heroicon-o-building-office-2';
    protected static ?string $slug = 'branches';
    protected static bool $shouldRegisterNavigation = false;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('name')->required()->maxLength(120)->placeholder('e.g. Mirpur'),
            Forms\Components\TextInput::make('code')->required()->maxLength(6)->unique(ignoreRecord: true)->placeholder('e.g. MRP')
                ->helperText('2–6 letters, used in order numbers: SP-MRP-261213-5.')
                ->rule('regex:/^[A-Za-z0-9]{2,6}$/')
                ->disabled(fn (?Branch $record) => $record?->is_head_office || ($record && Order::withoutGlobalScope('branch')->where('branch_id', $record->id)->exists())),
            Forms\Components\TextInput::make('phone')->tel()->maxLength(30),
            Forms\Components\TextInput::make('address')->maxLength(255),
            Forms\Components\TextInput::make('invoice_note')->label('Address on receipts')->maxLength(255)->columnSpanFull()
                ->helperText('Shown on this branch\'s POS receipts and invoices instead of the main shop address. Empty = main address.'),
            Forms\Components\Select::make('staff')->label('Staff in this branch')->multiple()->searchable()->preload()->columnSpanFull()
                ->options(fn () => User::where('type', User::TYPE_ADMIN)->visibleToStaff()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                ->helperText('They see and work only in their branches. Owners and staff with "See all branches" see every branch.')
                ->afterStateHydrated(fn (Forms\Components\Select $c, ?Branch $record) => $c->state($record ? $record->users()->pluck('users.id')->all() : [])),
            Forms\Components\Toggle::make('is_active')->label('Active')->default(true)
                ->disabled(fn (?Branch $record) => (bool) $record?->is_head_office),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        $stats = function () {
            static $cache = null;

            return $cache ??= [
                'stock' => DB::table('warehouse_stocks as s')->join('warehouses as w', 'w.id', '=', 's.warehouse_id')->join('products as p', 'p.id', '=', 's.product_id')
                    ->whereNull('p.deleted_at')->where('s.qty', '>', 0)->groupBy('w.branch_id')
                    ->selectRaw('w.branch_id, sum(s.qty * coalesce(p.cost_price,0)) v')->pluck('v', 'branch_id'),
                'today' => DB::table('orders')->whereNull('deleted_at')->whereDate('created_at', today())->whereNotIn('status', [Order::CANCELLED])
                    ->groupBy('branch_id')->selectRaw('branch_id, sum(total) t')->pluck('t', 'branch_id'),
            ];
        };

        return $table
            ->defaultSort('is_head_office', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('name')->searchable()->html()
                    ->formatStateUsing(fn ($state, Branch $r) => e($state).' '.Ui::pill($r->code, 'gray')->toHtml()
                        .($r->is_head_office ? ' '.Ui::pill('Head office · online orders', 'green')->toHtml() : '')
                        .(! $r->is_active ? ' '.Ui::pill('Inactive', 'red')->toHtml() : '')
                        .'<span class="nr-sub-line muted">'.e(collect([$r->address, $r->phone])->filter()->implode(' · ')).'</span>'),
                Tables\Columns\TextColumn::make('warehouses')->label('Warehouses')
                    ->state(fn (Branch $r) => Warehouse::withoutGlobalScope('branch')->where('branch_id', $r->id)->pluck('name')->implode(', ') ?: '—')->wrap(),
                Tables\Columns\TextColumn::make('staff')->label('Staff')->alignCenter()->state(fn (Branch $r) => $r->users()->count()),
                Tables\Columns\TextColumn::make('today')->label('Sales today')->alignEnd()->state(fn (Branch $r) => Ui::money((float) ($stats()['today'][$r->id] ?? 0))),
                Tables\Columns\TextColumn::make('stock')->label('Stock value (cost)')->alignEnd()->state(fn (Branch $r) => Ui::money((float) ($stats()['stock'][$r->id] ?? 0))),
            ])
            ->actions([
                Tables\Actions\Action::make('stock')->iconButton()->icon('heroicon-o-archive-box')->color('gray')->tooltip('Warehouses')
                    ->url(fn () => WarehouseResource::getUrl()),
                Tables\Actions\EditAction::make()->iconButton()->tooltip('Edit')
                    ->using(fn (Branch $record, array $data) => self::saveWith($record, $data)),
            ], position: Tables\Enums\ActionsPosition::AfterColumns);
    }

    /** ফর্ম সেভ: শাখা + স্টাফ (branch_user); নতুন শাখায় একটা গুদাম */
    public static function saveWith(?Branch $b, array $data): Branch
    {
        $staff = array_map('intval', (array) ($data['staff'] ?? []));
        unset($data['staff']);
        return DB::transaction(function () use ($b, $data, $staff) {
            $new = ! $b;
            $b ??= new Branch;
            $b->fill($data)->save();
            $b->users()->sync($staff);
            if ($new && ! Warehouse::withoutGlobalScope('branch')->where('branch_id', $b->id)->exists()) {
                $code = $b->code;
                $n = 1;
                while (Warehouse::withoutGlobalScope('branch')->where('code', $code)->exists()) {
                    $code = $b->code.(++$n);
                }
                Warehouse::create(['branch_id' => $b->id, 'name' => $b->name.' shop', 'code' => $code, 'address' => $b->address, 'phone' => $b->phone]);
            }
            Branches::flush();

            return $b;
        });
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageBranches::route('/')];
    }
}
