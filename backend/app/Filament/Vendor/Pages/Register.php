<?php

namespace App\Filament\Vendor\Pages;

use App\Models\Vendor;
use App\Services\Marketplace\VendorService;
use Filament\Forms;
use Filament\Pages\Auth\Register as BaseRegister;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** ভেন্ডর হওয়ার আবেদন (/vendor/register) — অ্যাডমিন অনুমোদন দিলে বিক্রি শুরু; সেটিং-এ বন্ধ করা যায় */
class Register extends BaseRegister
{
    public function mount(): void
    {
        abort_unless(app(VendorService::class)->registrationOpen(), 404);
        parent::mount();
    }

    public function getHeading(): string
    {
        return 'Sell on '.\App\Support\Brand::name();
    }

    protected function getForms(): array
    {
        return [
            'form' => $this->form($this->makeForm()->statePath('data')->schema([
                Forms\Components\TextInput::make('shop_name')->label('Shop name')->required()->maxLength(120),
                $this->getNameFormComponent()->label('Your name'),
                Forms\Components\TextInput::make('phone')->tel()->required()->maxLength(20),
                $this->getEmailFormComponent(),
                $this->getPasswordFormComponent(),
                $this->getPasswordConfirmationFormComponent(),
                Forms\Components\Grid::make(2)->schema([
                    Forms\Components\Select::make('payout_method')->label('Get paid by')->options(Vendor::PAYOUT_METHODS),
                    Forms\Components\TextInput::make('payout_account')->label('Number / account no.')->maxLength(60),
                ]),
            ])),
        ];
    }

    protected function handleRegistration(array $data): Model
    {
        try {
            return app(VendorService::class)->register($data)->user;
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['data.email' => $e->getMessage()]);
        }
    }
}
