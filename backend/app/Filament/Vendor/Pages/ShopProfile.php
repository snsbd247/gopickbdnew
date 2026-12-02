<?php

namespace App\Filament\Vendor\Pages;

use App\Filament\Vendor\CurrentVendor;
use App\Models\Vendor;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/** ভেন্ডরের দোকানের তথ্য আর টাকা পাওয়ার হিসাব (কমিশন/অবস্থা বদলাতে পারে না) */
class ShopProfile extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-building-storefront';
    protected static ?string $title = 'Shop profile';
    protected static ?string $slug = 'profile';
    protected static ?int $navigationSort = 9;
    protected static string $view = 'filament.pages.general-settings';

    public ?array $data = [];

    public function mount(): void
    {
        $v = CurrentVendor::get();
        abort_unless($v, 403);
        $this->form->fill($v->only(['shop_name', 'phone', 'address', 'description', 'logo', 'nid', 'trade_license', 'payout_method', 'payout_account', 'payout_details']));
    }

    public function form(Form $form): Form
    {
        $v = CurrentVendor::get();

        return $form->statePath('data')->schema([
            Forms\Components\Section::make('Shop')->columns(2)->schema([
                Forms\Components\TextInput::make('shop_name')->required()->maxLength(120)
                    ->helperText('Customers see this as "Sold by". Your shop page: '.url('/products?vendor='.$v?->slug)),
                Forms\Components\TextInput::make('phone')->tel()->required()->maxLength(20),
                Forms\Components\TextInput::make('address')->maxLength(255)->columnSpanFull(),
                Forms\Components\Textarea::make('description')->label('About your shop')->rows(3)->maxLength(2000)->columnSpanFull(),
                Forms\Components\FileUpload::make('logo')->image()->directory('vendors')->maxSize(2048),
                Forms\Components\Grid::make(1)->columnSpan(1)->schema([
                    Forms\Components\TextInput::make('nid')->label('NID')->maxLength(30),
                    Forms\Components\TextInput::make('trade_license')->maxLength(60),
                ]),
            ]),
            Forms\Components\Section::make('Get paid')->description('Your withdrawals are sent here.')->columns(3)->schema([
                Forms\Components\Select::make('payout_method')->options(Vendor::PAYOUT_METHODS)->required(),
                Forms\Components\TextInput::make('payout_account')->label('Number / account no.')->required()->maxLength(60),
                Forms\Components\TextInput::make('payout_details')->label('Bank, branch, account name')->maxLength(191),
            ]),
        ]);
    }

    public function save(): void
    {
        $v = CurrentVendor::get();
        abort_unless($v, 403);
        $v->update($this->form->getState());
        Notification::make()->title('Shop profile saved')->success()->send();
    }
}
