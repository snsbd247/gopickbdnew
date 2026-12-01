<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    /** স্টাফ সবসময় admin টাইপ */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['type'] = User::TYPE_ADMIN;
        $data['email_verified_at'] = now();

        return $data;
    }
}
